<?php

namespace Tests\Feature;

use App\Mail\MailTemplates;
use App\Models\Club;
use App\Models\MailTemplate;
use App\Models\User;
use App\Notifications\InvitationNotification;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class MailTemplateTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin = User::factory()->create(['name' => 'Anna Admin']);
        $this->admin->forceFill(['role' => 'admin'])->save();
    }

    public function test_every_template_renders_with_sample_values(): void
    {
        foreach (MailTemplates::definitions() as $key => $def) {
            $mail = MailTemplates::message($key, $def['sample'], 'https://example.org/link');
            $html = (string) $mail->render();

            $this->assertNotEmpty($mail->subject, $key);
            $this->assertDoesNotMatchRegularExpression('/\{[a-z_]+\}/', $mail->subject.$html, "Unersetzter Platzhalter in {$key}");
            if ($def['button']) {
                $this->assertSame($def['button'], $mail->actionText, $key);
            }
        }
    }

    public function test_default_texts_use_informal_address(): void
    {
        foreach (MailTemplates::definitions() as $key => $def) {
            $mail = MailTemplates::message($key, $def['sample'], 'https://example.org/link');
            $text = $mail->subject.' '.strip_tags((string) $mail->render());

            $this->assertDoesNotMatchRegularExpression('/\b(Sie|Ihnen|Ihre?[mnrs]?)\b/u', $text, "Förmliche Anrede in {$key}");
        }
    }

    public function test_lines_with_only_empty_placeholders_are_dropped(): void
    {
        $def = MailTemplates::definition('request_received');
        $with = MailTemplates::message('request_received', $def['sample']);
        $without = MailTemplates::message('request_received', ['richtpreis' => ''] + $def['sample']);

        $this->assertTrue(collect($with->introLines)->contains(fn ($l) => str_contains($l, 'Richtpreis')));
        $this->assertFalse(collect($without->introLines)->contains(fn ($l) => str_contains($l, 'Richtpreis')));
    }

    public function test_guest_input_cannot_inject_formatting(): void
    {
        $def = MailTemplates::definition('request_received');
        $mail = MailTemplates::message('request_received', ['name' => '**Böse** [Link](http://evil.test)'] + $def['sample']);

        $html = (string) $mail->render();
        $this->assertStringNotContainsString('href="http://evil.test"', $html);
        $this->assertStringNotContainsString('<strong>Böse</strong>', $html);
    }

    public function test_admin_can_customize_template_and_it_is_used(): void
    {
        Notification::fake();

        $this->actingAs($this->admin)->put(route('admin.mail-templates.update', 'invitation'), [
            'subject' => 'Servus {name}!',
            'body' => "Hallo {name},\nschön, dass du dabei bist.\n{button}",
            'button' => 'Los geht\'s',
        ])->assertSessionHasNoErrors();

        $club = Club::query()->create(['name' => 'TSV', 'color' => '#000000']);
        $this->actingAs($this->admin)->post(route('admin.users.invite'), ['name' => 'Maria Mütz', 'email' => 'mm@example.org', 'role' => 'member', 'club_id' => $club->id]);

        Notification::assertSentOnDemand(InvitationNotification::class, function (InvitationNotification $n) {
            $mail = $n->toMail(new AnonymousNotifiable);

            return $mail->subject === 'Servus Maria!' && $mail->actionText === 'Los geht\'s';
        });
    }

    public function test_unknown_placeholders_are_rejected(): void
    {
        $this->actingAs($this->admin)->put(route('admin.mail-templates.update', 'invitation'), [
            'subject' => 'Hallo {vorname}',
            'body' => 'Text {gibtsnicht}',
        ])->assertSessionHasErrors(['subject', 'body']);

        $this->assertSame(0, MailTemplate::query()->count());
    }

    public function test_reset_restores_default(): void
    {
        $this->actingAs($this->admin)->put(route('admin.mail-templates.update', 'booking_confirmed'), [
            'subject' => 'Neu', 'body' => 'Text', 'button' => 'Los',
        ]);
        $this->assertTrue(MailTemplates::current('booking_confirmed')['customized']);

        $this->actingAs($this->admin)->delete(route('admin.mail-templates.destroy', 'booking_confirmed'))->assertRedirect();

        $this->assertFalse(MailTemplates::current('booking_confirmed')['customized']);
        $this->assertSame(MailTemplates::definition('booking_confirmed')['subject'], MailTemplates::current('booking_confirmed')['subject']);
    }

    public function test_preview_returns_rendered_html(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('admin.mail-templates.preview', 'request_accepted'), ['subject' => 'Hallo {name}', 'body' => 'Dein Termin: {zeitraum}'])
            ->assertOk()
            ->assertJsonPath('subject', 'Hallo Erika Mustermann')
            ->assertJson(fn ($json) => $json->where('html', fn ($html) => str_contains($html, 'Samstag, 21.11.2026'))->etc());
    }

    public function test_pages_render_and_are_admin_only(): void
    {
        $this->actingAs($this->admin)->get(route('admin.mail-templates.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.mail-templates.edit', 'invitation'))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.mail-templates.edit', 'gibtsnicht'))->assertNotFound();

        $approver = User::factory()->create();
        $approver->forceFill(['role' => 'approver'])->save();
        $this->actingAs($approver)->get(route('admin.mail-templates.index'))->assertForbidden();
        $this->actingAs($approver)->put(route('admin.mail-templates.update', 'invitation'), ['subject' => 'x', 'body' => 'y'])->assertForbidden();
    }

    public function test_password_reset_mail_uses_template(): void
    {
        Notification::fake();

        $this->post('/forgot-password', ['email' => $this->admin->email]);

        Notification::assertSentTo($this->admin, ResetPassword::class, function (ResetPassword $n) {
            $mail = $n->toMail($this->admin);

            return $mail->subject === 'Passwort zurücksetzen – '.config('app.name')
                && str_contains(implode(' ', $mail->introLines), 'Hallo Anna');
        });
    }
}
