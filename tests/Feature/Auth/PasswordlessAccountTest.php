<?php

namespace Tests\Feature\Auth;

use App\Models\Invitation;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

/**
 * Konten ohne Passwort: Einladung mit Passkey oder Apple/Google, danach Passwort
 * festlegen, Konto löschen und Bestätigen ohne Passwort.
 */
class PasswordlessAccountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.client_id' => 'test-client', 'services.google.client_secret' => 'secret']);
    }

    private function invite(string $email = 'neu@raumteiler.test'): string
    {
        $invitation = new Invitation(['email' => $email, 'name' => 'Nina Neu', 'role' => User::ROLE_MEMBER]);
        $token = $invitation->regenerateToken();
        $invitation->save();

        return $token;
    }

    private function fakeGoogle(string $id, ?string $email): void
    {
        $social = (new SocialiteUser)->map(['id' => $id, 'email' => $email, 'name' => 'Google Name'])->setRaw(['email_verified' => true]);
        $driver = Mockery::mock();
        $driver->shouldReceive('scopes')->andReturnSelf();
        $driver->shouldReceive('with')->andReturnSelf();
        $driver->shouldReceive('user')->andReturn($social);
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);
    }

    private function inviteCookie(string $token, string $name = 'Nina Neu'): string
    {
        return json_encode(['token' => $token, 'provider' => 'google', 'name' => $name, 'expires' => time() + 300]);
    }

    private function passwordless(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['password' => null])->save();

        return $user->fresh();
    }

    // ---------------------------------------------------------------- Einladung

    public function test_invitation_page_offers_social_providers(): void
    {
        $this->get(route('invitation.show', $this->invite()))
            ->assertInertia(fn ($p) => $p->component('auth/AcceptInvitation')->where('providers.0.id', 'google'));
    }

    public function test_invitation_with_passkey_creates_passwordless_account_ready_for_passkey_registration(): void
    {
        $token = $this->invite();

        $this->postJson(route('invitation.accept-passkey', $token), ['name' => 'Nina Neu'])->assertOk();

        $user = User::query()->where('email', 'neu@raumteiler.test')->sole();
        $this->assertFalse($user->hasPassword());
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull(Invitation::query()->sole()->accepted_at);
        // Passkey-Registrierung verlangt eine frische Bestätigung – die gilt nach der Einladung
        $this->getJson(route('passkey.registration-options'))->assertOk();
    }

    public function test_invitation_with_passkey_rejects_invalid_token(): void
    {
        $this->postJson(route('invitation.accept-passkey', 'ungueltig'), ['name' => 'Nina'])->assertUnprocessable();
        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
    }

    public function test_continue_with_google_remembers_invitation_and_name(): void
    {
        $token = $this->invite();
        $driver = Mockery::mock();
        $driver->shouldReceive('scopes')->andReturnSelf();
        $driver->shouldReceive('with')->andReturnSelf();
        $driver->shouldReceive('redirect')->andReturn(redirect('https://accounts.google.example/auth'));
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);

        $response = $this->get(route('social.redirect', ['provider' => 'google', 'invitation' => $token, 'name' => 'Nina N.']))
            ->assertRedirect('https://accounts.google.example/auth');

        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === 'raumteiler_social_invite');
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $response->assertCookie('raumteiler_social_invite');
        $data = json_decode(decrypt($cookie->getValue(), false) ? explode('|', decrypt($cookie->getValue(), false), 2)[1] : '', true);
        $this->assertSame($token, $data['token']);
        $this->assertSame('Nina N.', $data['name']);
    }

    public function test_invitation_with_google_keeps_invitation_email_and_links_account(): void
    {
        $token = $this->invite();
        $this->fakeGoogle('g-123', 'privat@gmail.example');

        $this->withCookie('raumteiler_social_invite', $this->inviteCookie($token))
            ->get(route('social.callback', 'google'))
            ->assertRedirect(route('dashboard'));

        $user = User::query()->sole();
        $this->assertSame('neu@raumteiler.test', $user->email, 'Die Einladungsadresse bleibt das Konto');
        $this->assertSame('Nina Neu', $user->name);
        $this->assertFalse($user->hasPassword());
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'google', 'provider_id' => 'g-123', 'email' => 'privat@gmail.example']);
    }

    public function test_invitation_with_google_already_linked_elsewhere_is_rejected(): void
    {
        $token = $this->invite();
        $other = User::factory()->create();
        SocialAccount::query()->create(['user_id' => $other->id, 'provider' => 'google', 'provider_id' => 'g-123']);
        $this->fakeGoogle('g-123', 'privat@gmail.example');

        $this->withCookie('raumteiler_social_invite', $this->inviteCookie($token))
            ->get(route('social.callback', 'google'))
            ->assertRedirect(route('invitation.show', $token))
            ->assertSessionHasErrors('social');

        $this->assertSame(1, User::query()->count());
        $this->assertNull(Invitation::query()->sole()->accepted_at);
    }

    // ---------------------------------------------------------------- Anmelden & Bestätigen

    public function test_social_login_counts_as_fresh_confirmation_and_honours_next(): void
    {
        $user = $this->passwordless();
        SocialAccount::query()->create(['user_id' => $user->id, 'provider' => 'google', 'provider_id' => 'g-9']);
        $this->fakeGoogle('g-9', $user->email);

        $this->withCookie('raumteiler_social_next', '/settings/security')
            ->get(route('social.callback', 'google'))
            ->assertRedirect('/settings/security');

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull(session('auth.password_confirmed_at'));
        $this->get('/settings/security')->assertOk();
    }

    public function test_confirm_page_offers_linked_providers_for_passwordless_accounts(): void
    {
        $user = $this->passwordless();
        SocialAccount::query()->create(['user_id' => $user->id, 'provider' => 'google', 'provider_id' => 'g-9']);

        $this->actingAs($user)->get('/settings/security')->assertRedirect(route('password.confirm'));
        $this->get(route('password.confirm'))->assertInertia(fn ($p) => $p
            ->component('auth/ConfirmPassword')
            ->where('hasPassword', false)
            ->where('providers.0.id', 'google')
            ->where('next', '/settings/security'));
    }

    // ---------------------------------------------------------------- Passwort festlegen

    public function test_passwordless_user_can_set_password_after_confirmation(): void
    {
        $user = $this->passwordless();
        $this->linkGoogle($user);

        // Passwort wird unter „Sicherheit & Passkeys“ verwaltet; die Seite verlangt eine Bestätigung
        $this->actingAs($user)->get(route('password.edit'))->assertRedirect(route('security.edit'));
        $this->get(route('security.edit'))->assertRedirect(route('password.confirm'));
        $this->put(route('password.update'), ['password' => 'ein-langes-passwort', 'password_confirmation' => 'ein-langes-passwort'])->assertStatus(423);

        $this->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))->assertInertia(fn ($p) => $p->where('hasPassword', false));
        $this->put(route('password.update'), ['password' => 'ein-langes-passwort', 'password_confirmation' => 'ein-langes-passwort'])
            ->assertSessionHasNoErrors();

        $this->assertTrue($user->fresh()->hasPassword());
    }

    public function test_account_without_any_login_method_opens_security_page_without_confirmation(): void
    {
        $user = $this->passwordless();

        $this->actingAs($user)->get(route('security.edit'))->assertOk();
        $this->getJson(route('passkey.registration-options'))->assertOk();
        $this->put(route('password.update'), ['password' => 'ein-langes-passwort', 'password_confirmation' => 'ein-langes-passwort'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($user->fresh()->hasPassword());
    }

    // ---------------------------------------------------------------- Letzter Anmeldeweg

    private function linkGoogle(User $user): void
    {
        SocialAccount::query()->create(['user_id' => $user->id, 'provider' => 'google', 'provider_id' => 'g-'.$user->id]);
    }

    private function addPasskey(User $user): int
    {
        return DB::table('passkeys')->insertGetId([
            'user_id' => $user->id, 'name' => 'Mac', 'credential_id' => 'cred-'.$user->id.'-'.random_int(1, 99999),
            'credential' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_last_passkey_cannot_be_removed(): void
    {
        $user = $this->passwordless();
        $id = $this->addPasskey($user);

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->from(route('security.edit'))->delete(route('passkey.destroy', $id))
            ->assertRedirect(route('security.edit'))
            ->assertSessionHasErrors('login_methods');
        $this->assertDatabaseHas('passkeys', ['id' => $id]);
    }

    public function test_passkey_can_be_removed_when_another_method_remains(): void
    {
        $user = $this->passwordless();
        $id = $this->addPasskey($user);
        $this->linkGoogle($user);

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('passkey.destroy', $id))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('passkeys', ['id' => $id]);
    }

    public function test_last_linked_account_cannot_be_unlinked(): void
    {
        $user = $this->passwordless();
        $this->linkGoogle($user);

        $this->actingAs($user)->delete(route('social.unlink', 'google'))->assertSessionHasErrors('login_methods');
        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'google']);

        $this->addPasskey($user);
        $this->delete(route('social.unlink', 'google'))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('social_accounts', ['user_id' => $user->id, 'provider' => 'google']);
    }

    public function test_links_to_unconfigured_providers_do_not_count_as_login_method(): void
    {
        $user = User::factory()->create();
        SocialAccount::query()->create(['user_id' => $user->id, 'provider' => 'microsoft', 'provider_id' => 'ms-1']);

        $this->assertSame(1, $user->loginMethodCount(), 'Nur das Passwort zählt, Microsoft ist nicht eingerichtet');
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('password.destroy'))->assertSessionHasErrors('login_methods');
        $this->assertTrue($user->fresh()->hasPassword());
    }

    // ---------------------------------------------------------------- Passwort entfernen

    public function test_password_can_be_removed_when_another_method_remains(): void
    {
        $user = User::factory()->create();
        $this->linkGoogle($user);

        // nur mit frischer Bestätigung
        $this->actingAs($user)->delete(route('password.destroy'))->assertRedirect(route('password.confirm'));
        $this->assertTrue($user->fresh()->hasPassword());

        $this->withSession(['auth.password_confirmed_at' => time()])->delete(route('password.destroy'))->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()->hasPassword());
        $this->assertDatabaseHas('activity_logs', ['action' => 'password.removed', 'user_id' => $user->id]);
    }

    public function test_only_password_cannot_be_removed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('password.destroy'))->assertSessionHasErrors('login_methods');
        $this->assertTrue($user->fresh()->hasPassword());
    }

    public function test_users_with_password_still_need_their_current_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put(route('password.update'), ['password' => 'ein-langes-passwort', 'password_confirmation' => 'ein-langes-passwort'])
            ->assertSessionHasErrors('current_password');
    }

    // ---------------------------------------------------------------- Konto löschen

    public function test_passwordless_user_confirms_then_deletes_account_by_typing_loeschen(): void
    {
        $user = $this->passwordless();
        $this->linkGoogle($user);

        // ohne frische Bestätigung: erst die Sicherheitsabfrage
        $this->actingAs($user)->get(route('profile.edit'))
            ->assertInertia(fn ($p) => $p->where('hasPassword', false)->where('deleteNeedsConfirmation', true));
        $this->get(route('profile.confirm-delete'))->assertRedirect(route('password.confirm'));
        $this->delete(route('profile.destroy'), ['password' => 'LÖSCHEN'])->assertRedirect(route('password.confirm'));
        $this->assertNotNull($user->fresh());

        // bestätigt: zurück zum Profil mit offenem Dialog
        $this->withSession(['auth.password_confirmed_at' => time()]);
        $this->get(route('profile.confirm-delete'))->assertRedirect(route('profile.edit', ['loeschen' => 1]));

        foreach (['löschen', 'LOSCHEN!', $user->email, ''] as $wrong) {
            $this->delete(route('profile.destroy'), ['password' => $wrong])->assertSessionHasErrors('password');
        }
        $this->assertNotNull($user->fresh());

        $this->delete(route('profile.destroy'), ['password' => ' LÖSCHEN '])->assertRedirect('/');
        $this->assertNull($user->fresh());
        $this->assertGuest();
    }

    public function test_umlaut_free_spellings_are_accepted(): void
    {
        foreach (['LOESCHEN', 'LOSCHEN'] as $word) {
            $user = $this->passwordless();
            $this->linkGoogle($user);
            $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
                ->delete(route('profile.destroy'), ['password' => $word])->assertRedirect('/');
            $this->assertNull($user->fresh(), "„{$word}“ sollte akzeptiert werden");
        }
    }

    public function test_users_with_password_delete_with_their_password_only(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'LÖSCHEN'])->assertSessionHasErrors('password');
        $this->assertNotNull($user->fresh());
        $this->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect('/');
        $this->assertNull($user->fresh());
    }
}
