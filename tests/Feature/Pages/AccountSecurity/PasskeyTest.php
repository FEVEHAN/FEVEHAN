<?php

namespace Tests\Feature\Pages\AccountSecurity;

use App\Domain\Auth\WebAuthn;
use App\Events\PasskeyAdded;
use App\Models\Passkey;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;

/**
 * Passkeys: the server side of both ceremonies, checked against a software
 * authenticator that builds what a device sends (an ES256 key pair, the
 * "none" attestation, a signed assertion).
 */
class PasskeyTest extends AccountSecurityTestCase
{
    #[Test]
    public function a_passkey_is_not_added_without_a_recent_sign_in(): void
    {
        $this->actingAs($this->customer())
            ->withSession(['recent_login_at' => now()->subMinutes(6)->getTimestamp()])
            ->postJson(route('passkey.options'))
            ->assertStatus(423)
            ->assertJsonPath('redirect', route('password.confirm'));
    }

    #[Test]
    public function a_passkey_is_added_and_then_signs_the_customer_in(): void
    {
        Event::fake([PasskeyAdded::class]);
        $user = $this->customer();
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $credentialId = random_bytes(16);

        $options = $this->actingAs($user)->withSession(['recent_login_at' => time()])->postJson(route('passkey.options'))->assertOk()->json();
        $this->assertSame($this->host(), $options['rp']['id']);

        $this->postJson(route('passkey.store'), [
            'id' => WebAuthn::encode($credentialId),
            'clientDataJSON' => $this->clientData('webauthn.create', $options['challenge']),
            'attestationObject' => $this->attestation($key, $credentialId),
        ])->assertOk()->assertJsonPath('redirect', route('account-security').'#sec-methods');

        Event::assertDispatched(PasskeyAdded::class);
        $passkey = $user->passkeys()->sole();
        $this->assertSame(WebAuthn::encode($credentialId), $passkey->credential_id);
        $this->assertStringContainsString('BEGIN PUBLIC KEY', $passkey->public_key);

        $this->get(route('account-security'))->assertSee('<strong>Geçiş anahtarı eklendi</strong>', false)->assertSee($passkey->name);

        auth()->logout();
        $this->flushSession();

        $login = $this->postJson(route('passkey.login-options'))->assertOk()->json();
        $authData = hash('sha256', $this->host(), true)."\x05".pack('N', 1);
        $clientData = $this->clientData('webauthn.get', $login['challenge']);
        openssl_sign($authData.hash('sha256', WebAuthn::decode($clientData), true), $signature, $key, OPENSSL_ALGO_SHA256);

        $this->postJson(route('passkey.login'), [
            'id' => $passkey->credential_id,
            'clientDataJSON' => $clientData,
            'authenticatorData' => WebAuthn::encode($authData),
            'signature' => WebAuthn::encode($signature),
        ])->assertOk()->assertJsonPath('redirect', route('account'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, $passkey->fresh()->sign_count);
    }

    #[Test]
    public function a_wrong_signature_a_wrong_challenge_and_a_replayed_counter_are_refused(): void
    {
        $user = $this->customer();
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $other = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $passkey = Passkey::factory()->for($user)->create(['public_key' => openssl_pkey_get_details($key)['key'], 'sign_count' => 5]);
        $authData = hash('sha256', $this->host(), true)."\x01".pack('N', 6);

        $attempt = function (string $challengeKind, $signer, string $authData) use ($passkey): void {
            $challenge = $this->postJson(route('passkey.login-options'))->json('challenge');
            $clientData = $this->clientData('webauthn.get', $challengeKind === 'wrong' ? WebAuthn::encode(random_bytes(32)) : $challenge);
            openssl_sign($authData.hash('sha256', WebAuthn::decode($clientData), true), $signature, $signer, OPENSSL_ALGO_SHA256);

            $this->postJson(route('passkey.login'), [
                'id' => $passkey->credential_id,
                'clientDataJSON' => $clientData,
                'authenticatorData' => WebAuthn::encode($authData),
                'signature' => WebAuthn::encode($signature),
            ])->assertStatus(422);
        };

        $attempt('right', $other, $authData);
        $attempt('wrong', $key, $authData);
        $attempt('right', $key, hash('sha256', $this->host(), true)."\x01".pack('N', 5));
        $attempt('right', $key, hash('sha256', 'attacker.test', true)."\x01".pack('N', 9));

        $this->assertGuest();
    }

    #[Test]
    public function only_the_owner_removes_a_passkey(): void
    {
        $owner = $this->customer();
        $passkey = Passkey::factory()->for($owner)->create();

        $this->actingAs(User::factory()->create())->delete(route('passkey.destroy', $passkey))->assertNotFound();
        $this->assertModelExists($passkey);

        $this->actingAs($owner)->delete(route('passkey.destroy', $passkey))->assertRedirect(route('account-security').'#sec-methods');
        $this->assertModelMissing($passkey);
    }

    private function host(): string
    {
        return (string) parse_url(url('/'), PHP_URL_HOST);
    }

    private function clientData(string $type, string $challenge): string
    {
        return WebAuthn::encode((string) json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => rtrim(url('/'), '/')]));
    }

    /** The "none" attestation object of an ES256 key: {fmt, attStmt, authData}. */
    private function attestation($key, string $credentialId): string
    {
        $details = openssl_pkey_get_details($key)['ec'];
        $cose = "\xa5\x01\x02\x03\x26\x20\x01\x21\x58\x20".$details['x']."\x22\x58\x20".$details['y'];
        $authData = hash('sha256', $this->host(), true)."\x45".pack('N', 0).str_repeat("\0", 16).pack('n', strlen($credentialId)).$credentialId.$cose;

        $object = "\xa3\x63fmt\x64none\x67attStmt\xa0\x68authData\x58".chr(strlen($authData)).$authData;

        return WebAuthn::encode($object);
    }
}
