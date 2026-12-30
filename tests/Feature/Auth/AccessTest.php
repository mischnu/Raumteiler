<?php

namespace Tests\Feature\Auth;

use App\Models\Club;
use App\Models\Invitation;
use App\Models\User;
use App\Notifications\InvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_self_registration_is_disabled(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', ['name' => 'x', 'email' => 'x@example.org', 'password' => 'secret123', 'password_confirmation' => 'secret123'])
            ->assertNotFound();
        $this->assertSame(0, User::query()->count());
    }

    public function test_members_cannot_access_admin_area(): void
    {
        $member = User::factory()->create();

        foreach (['approvals.index', 'admin.rooms.index', 'admin.users.index', 'admin.settings.edit', 'admin.activity'] as $route) {
            $this->actingAs($member)->get(route($route))->assertForbidden();
        }
        $this->actingAs($member)->post(route('admin.rooms.store'), ['name' => 'X', 'color' => '#000000'])->assertForbidden();
    }

    public function test_admin_invites_member_who_accepts(): void
    {
        Notification::fake();
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();

        $club = Club::query()->create(['name' => 'TSV', 'color' => '#000000']);

        // Mitglieder brauchen einen Verein
        $this->actingAs($admin)->post(route('admin.users.invite'), ['name' => 'Neu', 'email' => 'neu@example.org', 'role' => 'member'])
            ->assertSessionHasErrors('club_id');
        $this->actingAs($admin)->post(route('admin.users.invite'), ['name' => 'Neu', 'email' => 'neu@example.org', 'role' => 'member', 'club_id' => $club->id])
            ->assertSessionHasNoErrors();

        $token = null;
        Notification::assertSentOnDemand(InvitationNotification::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });
        $this->assertNotSame($token, Invitation::query()->sole()->token_hash, 'Token darf nicht im Klartext gespeichert werden');

        auth()->logout();
        $this->get(route('invitation.show', $token))->assertOk();
        $this->post(route('invitation.accept', $token), ['name' => 'Neu Mitglied', 'password' => 'Sicher-123456', 'password_confirmation' => 'Sicher-123456'])
            ->assertRedirect(route('dashboard'));

        $user = User::query()->where('email', 'neu@example.org')->sole();
        $this->assertSame('member', $user->role);
        $this->assertSame($club->id, $user->club_id);
        $this->assertNotNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user);

        // Token ist nur einmal verwendbar
        auth()->logout();
        $this->get(route('invitation.show', $token))->assertRedirect(route('login'));
    }

    public function test_inactive_users_cannot_log_in_and_are_logged_out(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['is_active' => false])->save();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_last_admin_cannot_be_demoted(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        $other = User::factory()->create();
        $other->forceFill(['role' => 'admin'])->save();
        $club = Club::query()->create(['name' => 'TSV', 'color' => '#000000']);

        $this->actingAs($admin)->put(route('admin.users.update', $other), ['role' => 'member', 'club_id' => $club->id, 'is_active' => true])->assertSessionHasNoErrors();
        // $other ist jetzt nur noch Mitglied und darf keine Rollen mehr ändern
        $this->actingAs($other->fresh())->put(route('admin.users.update', $admin), ['role' => 'member', 'is_active' => true])->assertForbidden();
        $this->actingAs($admin)->put(route('admin.users.update', $admin), ['role' => 'member', 'club_id' => $club->id, 'is_active' => true])->assertSessionHasErrors('user');
    }

    public function test_security_headers_are_present(): void
    {
        $response = $this->get('/');

        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString("frame-ancestors 'none'", $response->headers->get('Content-Security-Policy'));
    }

    public function test_social_login_is_hidden_when_not_configured(): void
    {
        config(['services.google.client_id' => null]); // unabhängig von der lokalen .env
        $this->get(route('social.redirect', 'google'))->assertNotFound();
    }
}
