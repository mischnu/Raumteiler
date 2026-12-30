<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Club;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class DemoModeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['app.url' => 'https://raumteiler.example.org', 'mail.from.address' => 'app@example.org']);
        $this->admin = User::factory()->create(['email' => 'admin@verein.de']);
        $this->admin->forceFill(['role' => 'admin'])->save();
    }

    private function startDemo(): void
    {
        Club::query()->forceCreate(['name' => 'Demo', 'color' => '#000000', 'is_demo' => true]);
    }

    /** @return list<string> recipients of all e-mails that really went out */
    private function sent(): array
    {
        return Mail::mailer()->getSymfonyTransport()->messages()
            ->flatMap(fn ($m) => array_map(fn ($a) => $a->getAddress(), $m->getEnvelope()->getRecipients()))->all();
    }

    private function mailTo(string|array $to, array $cc = []): void
    {
        Mail::raw('Hallo', fn (Message $m) => $m->to($to)->cc($cc)->subject('Test'));
    }

    public function test_everyone_gets_mail_without_demo_data(): void
    {
        $this->mailTo('guest@web.de');

        $this->assertSame(['guest@web.de'], $this->sent());
    }

    public function test_only_users_and_the_own_domain_get_mail_in_demo_mode(): void
    {
        $this->startDemo();
        User::factory()->create(['email' => 'gs@raumteiler.test'])->forceFill(['is_demo' => true])->save();

        foreach (['guest@web.de', 'x@notexample.org', 'x@example.org.evil.de', 'gs@raumteiler.test'] as $blocked) {
            $this->mailTo($blocked);
        }
        $this->assertSame([], $this->sent());

        foreach (['Admin@Verein.de', 'vorstand@example.org', 'info@raumteiler.example.org'] as $allowed) {
            $this->mailTo($allowed);
        }
        $this->assertSame(['Admin@Verein.de', 'vorstand@example.org', 'info@raumteiler.example.org'], $this->sent());
    }

    public function test_only_the_external_recipients_are_removed(): void
    {
        $this->startDemo();

        $this->mailTo(['guest@web.de', 'admin@verein.de'], ['other@web.de']);

        $this->assertSame(['admin@verein.de'], $this->sent());
    }

    public function test_a_mail_provider_as_sender_does_not_open_its_domain(): void
    {
        config(['mail.from.address' => 'verein@gmail.com']);
        $this->startDemo();

        $this->mailTo('someone@gmail.com');

        $this->assertSame([], $this->sent());
    }

    public function test_password_reset_works_for_real_users(): void
    {
        $this->startDemo();

        Password::sendResetLink(['email' => 'admin@verein.de']);

        $this->assertSame(['admin@verein.de'], $this->sent());
    }

    public function test_invitations_go_to_any_address(): void
    {
        $this->startDemo();
        $this->actingAs($this->admin);

        $this->post(route('admin.users.invite'), ['name' => 'Neu', 'email' => 'new@web.de', 'role' => 'admin'])->assertSessionHasNoErrors();
        $this->post(route('admin.invitations.resend', Invitation::query()->sole()))->assertSessionHasNoErrors();

        $this->assertSame(['new@web.de', 'new@web.de'], $this->sent());
    }

    public function test_pages_know_about_the_demo_mode(): void
    {
        $this->get(route('home'))->assertInertia(fn ($p) => $p->where('demoMode', false));

        Booking::query()->forceCreate(['title' => 'X', 'status' => 'confirmed', 'starts_at' => now(), 'ends_at' => now()->addHour(), 'is_demo' => true]);

        $this->get(route('home'))->assertInertia(fn ($p) => $p->where('demoMode', true));
        $this->get(route('login'))->assertInertia(fn ($p) => $p->where('demoMode', true));
    }
}
