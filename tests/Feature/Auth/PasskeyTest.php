<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Spielt komplette Passkey-Zeremonien mit einem Software-Authenticator durch
 * (EC P-256, Attestation "none"), wie es ein Browser mit Touch ID o. Ä. tun würde.
 */
class PasskeyTest extends TestCase
{
    use RefreshDatabase;

    private \OpenSSLAsymmetricKey $key;

    private string $credentialId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $this->credentialId = random_bytes(32);
    }

    public function test_user_can_register_a_passkey(): void
    {
        $user = User::factory()->create();

        $this->registerPasskey($user)->assertSuccessful();

        $this->assertSame(1, $user->passkeys()->count());
        $this->assertSame('Test-Gerät', $user->passkeys()->first()->name);
    }

    public function test_user_can_log_in_with_registered_passkey(): void
    {
        $user = User::factory()->create();
        $this->registerPasskey($user)->assertSuccessful();
        auth()->logout();
        $this->flushSession();

        $options = $this->getJson('/passkeys/login/options')->assertOk()->json('options');
        $this->postJson('/passkeys/login', ['credential' => $this->assertion($options['challenge'], $user)])
            ->assertOk();

        $this->assertAuthenticatedAs($user);
    }

    public function test_deactivated_user_cannot_log_in_with_passkey(): void
    {
        $user = User::factory()->create();
        $this->registerPasskey($user)->assertSuccessful();
        $user->forceFill(['is_active' => false])->save();
        auth()->logout();
        $this->flushSession();

        $options = $this->getJson('/passkeys/login/options')->json('options');
        $this->postJson('/passkeys/login', ['credential' => $this->assertion($options['challenge'], $user)])
            ->assertUnprocessable();

        $this->assertGuest();
    }

    private function registerPasskey(User $user)
    {
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

        $options = $this->getJson('/user/passkeys/options')->assertOk()->json('options');

        return $this->postJson('/user/passkeys', [
            'name' => 'Test-Gerät',
            'credential' => $this->attestation($options['challenge']),
        ]);
    }

    // ---------------------------------------------------------------------
    // Software-Authenticator
    // ---------------------------------------------------------------------

    private function origin(): string
    {
        return rtrim(config('app.url'), '/');
    }

    private function rpIdHash(): string
    {
        return hash('sha256', parse_url(config('app.url'), PHP_URL_HOST), true);
    }

    /** @return array<string, mixed> */
    private function attestation(string $challenge): array
    {
        $details = openssl_pkey_get_details($this->key);
        $x = str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT);
        $y = str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);

        // COSE-Schlüssel {1: 2 (EC2), 3: -7 (ES256), -1: 1 (P-256), -2: x, -3: y}
        $cose = "\xA5"."\x01\x02"."\x03\x26"."\x20\x01"."\x21".$this->cborBytes($x)."\x22".$this->cborBytes($y);

        $authData = $this->rpIdHash()
            ."\x45"                      // Flags: UP | UV | AT
            .pack('N', 0)                // signCount
            .str_repeat("\0", 16)        // AAGUID
            .pack('n', strlen($this->credentialId))
            .$this->credentialId
            .$cose;

        $attestationObject = "\xA3"
            .$this->cborText('fmt').$this->cborText('none')
            .$this->cborText('attStmt')."\xA0"
            .$this->cborText('authData').$this->cborBytes($authData);

        $clientData = json_encode([
            'type' => 'webauthn.create',
            'challenge' => $challenge,
            'origin' => $this->origin(),
            'crossOrigin' => false,
        ]);

        $id = $this->b64url($this->credentialId);

        return [
            'id' => $id,
            'rawId' => $id,
            'type' => 'public-key',
            'response' => [
                'clientDataJSON' => $this->b64url($clientData),
                'attestationObject' => $this->b64url($attestationObject),
                'transports' => ['internal'],
            ],
            'clientExtensionResults' => new \stdClass,
            'authenticatorAttachment' => 'platform',
        ];
    }

    /** @return array<string, mixed> */
    private function assertion(string $challenge, User $user): array
    {
        $authData = $this->rpIdHash()."\x05".pack('N', 1); // UP | UV, signCount 1
        $clientData = json_encode([
            'type' => 'webauthn.get',
            'challenge' => $challenge,
            'origin' => $this->origin(),
            'crossOrigin' => false,
        ]);

        openssl_sign($authData.hash('sha256', $clientData, true), $signature, $this->key, OPENSSL_ALGO_SHA256);
        $id = $this->b64url($this->credentialId);

        return [
            'id' => $id,
            'rawId' => $id,
            'type' => 'public-key',
            'response' => [
                'clientDataJSON' => $this->b64url($clientData),
                'authenticatorData' => $this->b64url($authData),
                'signature' => $this->b64url($signature),
                'userHandle' => $this->b64url($user->getPasskeyUserHandle()),
            ],
            'clientExtensionResults' => new \stdClass,
            'authenticatorAttachment' => 'platform',
        ];
    }

    private function cborText(string $s): string
    {
        return chr(0x60 + strlen($s)).$s;
    }

    private function cborBytes(string $b): string
    {
        $len = strlen($b);

        return match (true) {
            $len < 24 => chr(0x40 + $len).$b,
            $len < 256 => "\x58".chr($len).$b,
            default => "\x59".pack('n', $len).$b,
        };
    }

    private function b64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
