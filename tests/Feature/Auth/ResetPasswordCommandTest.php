<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ResetPasswordCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_can_be_reset_via_command(): void
    {
        $user = User::factory()->create(['email' => 'anna@example.org']);

        $this->artisan('raumteiler:password', ['email' => 'anna@example.org'])
            ->expectsQuestion('Neues Passwort', 'Neu-Geheim-123')
            ->expectsQuestion('Passwort wiederholen', 'Neu-Geheim-123')
            ->assertSuccessful();

        $this->assertTrue(Hash::check('Neu-Geheim-123', $user->fresh()->password));
    }

    public function test_unknown_email_fails(): void
    {
        $this->artisan('raumteiler:password', ['email' => 'nix@example.org'])->assertFailed();
    }

    public function test_mismatching_passwords_fail(): void
    {
        $user = User::factory()->create(['email' => 'anna@example.org']);

        $this->artisan('raumteiler:password', ['email' => 'anna@example.org'])
            ->expectsQuestion('Neues Passwort', 'Neu-Geheim-123')
            ->expectsQuestion('Passwort wiederholen', 'anders')
            ->assertFailed();

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }
}
