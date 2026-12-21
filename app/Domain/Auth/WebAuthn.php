<?php

namespace App\Domain\Auth;

use App\Models\Passkey;
use App\Models\User;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Passkeys (WebAuthn level 2) without a library: what a shop needs is two
 * ceremonies and both are short.
 *
 * Registration: the page asks the authenticator for a new key pair
 * (options()), the browser answers with the credential id and an
 * attestation object; the server keeps the credential id and the public
 * key (PEM). The attestation format is "none" (we do not ask who made the
 * authenticator), the algorithms ES256 (-7) and RS256 (-257).
 *
 * Sign-in: the page asks for an assertion (loginOptions()); the server
 * finds the passkey by its credential id and checks the signature over
 * authenticatorData || SHA-256(clientDataJSON) with the stored key, the
 * challenge (one use, kept in the session), the origin, the relying party
 * id hash, the "user present" flag and that the signature counter did not
 * go back. A passkey needs the page on the site's own host over HTTPS
 * (localhost for development); the relying party id is that host.
 *
 * Every public method throws InvalidArgumentException with a message that
 * is safe to show when something does not check out.
 */
final class WebAuthn
{
    private const SESSION_CHALLENGE = 'webauthn.challenge';

    private const SESSION_USER = 'webauthn.user';

    /** COSE algorithm ids the shop accepts. */
    private const ES256 = -7;

    private const RS256 = -257;

    /** The options for navigator.credentials.create() for this customer. */
    public function registrationOptions(User $user, Request $request): array
    {
        $challenge = $this->challenge($request);
        $request->session()->put(self::SESSION_USER, $user->getKey());

        return [
            'challenge' => $challenge,
            'rp' => ['name' => (string) config('shop.brand'), 'id' => $request->getHost()],
            'user' => [
                'id' => self::encode('user-'.$user->getKey()),
                'name' => $user->email,
                'displayName' => trim($user->first_name.' '.$user->last_name) ?: $user->email,
            ],
            'pubKeyCredParams' => [['type' => 'public-key', 'alg' => self::ES256], ['type' => 'public-key', 'alg' => self::RS256]],
            'timeout' => 120000,
            'attestation' => 'none',
            'authenticatorSelection' => ['residentKey' => 'preferred', 'userVerification' => 'preferred'],
            'excludeCredentials' => $user->passkeys()->pluck('credential_id')
                ->map(fn (string $id): array => ['type' => 'public-key', 'id' => $id])->all(),
        ];
    }

    /**
     * Checks the new credential and keeps it.
     *
     * @param  array{id?: mixed, clientDataJSON?: mixed, attestationObject?: mixed}  $payload
     */
    public function register(User $user, Request $request, array $payload, ?string $device): Passkey
    {
        if ((int) $request->session()->pull(self::SESSION_USER) !== (int) $user->getKey()) {
            throw new InvalidArgumentException(__('Geçiş anahtarı isteği zaman aşımına uğradı. Yeniden deneyin.'));
        }

        $this->checkClientData((string) ($payload['clientDataJSON'] ?? ''), 'webauthn.create', $request);

        $attestation = $this->cbor(self::decode((string) ($payload['attestationObject'] ?? '')));
        $authData = is_array($attestation) ? ($attestation['authData'] ?? null) : null;

        if (! is_string($authData) || strlen($authData) < 55) {
            throw new InvalidArgumentException(__('Geçiş anahtarı okunamadı.'));
        }

        $this->checkAuthData($authData, $request, requireKey: true);

        $idLength = unpack('n', substr($authData, 53, 2))[1];
        $credentialId = self::encode(substr($authData, 55, $idLength));
        $key = $this->cbor(substr($authData, 55 + $idLength), $used);

        if (! is_array($key)) {
            throw new InvalidArgumentException(__('Geçiş anahtarı okunamadı.'));
        }

        if (Passkey::query()->where('credential_id', $credentialId)->exists()) {
            throw new InvalidArgumentException(__('Bu geçiş anahtarı zaten eklenmiş.'));
        }

        return $user->passkeys()->create([
            'name' => $this->nameFor($user),
            'credential_id' => $credentialId,
            'public_key' => $this->pem($key),
            'sign_count' => unpack('N', substr($authData, 33, 4))[1],
            'device' => $device,
        ]);
    }

    /** The options for navigator.credentials.get(): any passkey of this site. */
    public function loginOptions(Request $request): array
    {
        return [
            'challenge' => $this->challenge($request),
            'rpId' => $request->getHost(),
            'timeout' => 120000,
            'userVerification' => 'preferred',
            'allowCredentials' => [],
        ];
    }

    /**
     * Checks the assertion and returns the customer it belongs to.
     *
     * @param  array{id?: mixed, clientDataJSON?: mixed, authenticatorData?: mixed, signature?: mixed}  $payload
     */
    public function authenticate(Request $request, array $payload): User
    {
        $passkey = Passkey::query()->where('credential_id', (string) ($payload['id'] ?? ''))->first();

        if (! $passkey instanceof Passkey) {
            throw new InvalidArgumentException(__('Bu geçiş anahtarı hesaba kayıtlı değil.'));
        }

        $clientData = (string) ($payload['clientDataJSON'] ?? '');
        $this->checkClientData($clientData, 'webauthn.get', $request);

        $authData = self::decode((string) ($payload['authenticatorData'] ?? ''));
        $this->checkAuthData($authData, $request, requireKey: false);

        $signed = $authData.hash('sha256', self::decode($clientData), true);
        $valid = openssl_verify($signed, self::decode((string) ($payload['signature'] ?? '')), $passkey->public_key, OPENSSL_ALGO_SHA256) === 1;

        if (! $valid) {
            throw new InvalidArgumentException(__('Geçiş anahtarı doğrulanamadı.'));
        }

        $count = unpack('N', substr($authData, 33, 4))[1];

        if ($count !== 0 && $passkey->sign_count !== 0 && $count <= $passkey->sign_count) {
            throw new InvalidArgumentException(__('Geçiş anahtarı doğrulanamadı.'));
        }

        $passkey->forceFill(['sign_count' => $count, 'last_used_at' => now()])->save();

        return $passkey->user;
    }

    public static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function decode(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/').str_repeat('=', (4 - strlen($text) % 4) % 4), true);
    }

    private function challenge(Request $request): string
    {
        $challenge = self::encode(random_bytes(32));
        $request->session()->put(self::SESSION_CHALLENGE, $challenge);

        return $challenge;
    }

    private function checkClientData(string $encoded, string $type, Request $request): void
    {
        $data = json_decode(self::decode($encoded), true);
        $challenge = $request->session()->pull(self::SESSION_CHALLENGE);

        if (! is_array($data)
            || ($data['type'] ?? null) !== $type
            || ! is_string($challenge)
            || ! hash_equals($challenge, (string) ($data['challenge'] ?? ''))
            || ($data['origin'] ?? null) !== $request->getSchemeAndHttpHost()) {
            throw new InvalidArgumentException(__('Geçiş anahtarı isteği doğrulanamadı. Yeniden deneyin.'));
        }
    }

    private function checkAuthData(string $authData, Request $request, bool $requireKey): void
    {
        if (strlen($authData) < 37
            || ! hash_equals(substr($authData, 0, 32), hash('sha256', $request->getHost(), true))
            || (ord($authData[32]) & 0x01) === 0
            || ($requireKey && (ord($authData[32]) & 0x40) === 0)) {
            throw new InvalidArgumentException(__('Geçiş anahtarı isteği doğrulanamadı. Yeniden deneyin.'));
        }
    }

    private function nameFor(User $user): string
    {
        return __('Geçiş Anahtarı :number', ['number' => $user->passkeys()->count() + 1]);
    }

    /** The public key as PEM, from the COSE map the authenticator sent. */
    private function pem(array $key): string
    {
        $algorithm = $key[3] ?? null;

        if ($algorithm === self::ES256 && ($key[1] ?? null) === 2 && ($key[-1] ?? null) === 1) {
            $x = $key[-2] ?? '';
            $y = $key[-3] ?? '';

            if (strlen($x) !== 32 || strlen($y) !== 32) {
                throw new InvalidArgumentException(__('Geçiş anahtarı okunamadı.'));
            }

            $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').chr(4).$x.$y;
        } elseif ($algorithm === self::RS256 && ($key[1] ?? null) === 3) {
            $rsa = self::der(0x30, self::der(0x02, self::unsigned($key[-1] ?? '')).self::der(0x02, self::unsigned($key[-2] ?? '')));
            $oid = self::der(0x30, hex2bin('06092a864886f70d0101010500'));
            $der = self::der(0x30, $oid.self::der(0x03, "\0".$rsa));
        } else {
            throw new InvalidArgumentException(__('Bu cihazın geçiş anahtarı türü desteklenmiyor.'));
        }

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n").'-----END PUBLIC KEY-----';
    }

    private static function unsigned(string $bytes): string
    {
        $bytes = ltrim($bytes, "\0");

        return ($bytes !== '' && ord($bytes[0]) > 127 ? "\0" : '').$bytes;
    }

    private static function der(int $tag, string $content): string
    {
        $length = strlen($content);
        $size = $length < 128 ? chr($length) : (($length < 256 ? "\x81" : "\x82").($length < 256 ? chr($length) : pack('n', $length)));

        return chr($tag).$size.$content;
    }

    /**
     * The first CBOR item of $bytes (what WebAuthn uses: integers, byte and
     * text strings, arrays, maps, booleans, null). $used is the length read.
     */
    private function cbor(string $bytes, ?int &$used = null): mixed
    {
        $offset = 0;
        $value = $this->item($bytes, $offset);
        $used = $offset;

        return $value;
    }

    private function item(string $bytes, int &$offset): mixed
    {
        if ($offset >= strlen($bytes)) {
            throw new InvalidArgumentException(__('Geçiş anahtarı okunamadı.'));
        }

        $initial = ord($bytes[$offset++]);
        $major = $initial >> 5;
        $info = $initial & 31;

        if ($major === 7) {
            return match ($info) {
                20 => false,
                21 => true,
                default => null,
            };
        }

        $length = match (true) {
            $info < 24 => $info,
            $info === 24 => ord($bytes[$offset++] ?? "\0"),
            $info === 25 => $this->take($bytes, $offset, 2, 'n'),
            $info === 26 => $this->take($bytes, $offset, 4, 'N'),
            $info === 27 => $this->take($bytes, $offset, 8, 'J'),
            default => throw new InvalidArgumentException(__('Geçiş anahtarı okunamadı.')),
        };

        return match ($major) {
            0 => $length,
            1 => -1 - $length,
            2, 3 => $this->slice($bytes, $offset, $length),
            4 => array_map(fn (): mixed => $this->item($bytes, $offset), $length > 1000 ? [] : array_fill(0, $length, null)),
            5 => $this->map($bytes, $offset, $length),
            default => throw new InvalidArgumentException(__('Geçiş anahtarı okunamadı.')),
        };
    }

    private function take(string $bytes, int &$offset, int $size, string $format): int
    {
        $chunk = substr($bytes, $offset, $size);

        if (strlen($chunk) !== $size) {
            throw new InvalidArgumentException(__('Geçiş anahtarı okunamadı.'));
        }

        $offset += $size;

        return (int) unpack($format, $chunk)[1];
    }

    private function slice(string $bytes, int &$offset, int $length): string
    {
        if ($offset + $length > strlen($bytes)) {
            throw new InvalidArgumentException(__('Geçiş anahtarı okunamadı.'));
        }

        $chunk = substr($bytes, $offset, $length);
        $offset += $length;

        return $chunk;
    }

    /** @return array<int|string, mixed> */
    private function map(string $bytes, int &$offset, int $length): array
    {
        if ($length > 100) {
            throw new InvalidArgumentException(__('Geçiş anahtarı okunamadı.'));
        }

        $map = [];

        for ($i = 0; $i < $length; $i++) {
            $key = $this->item($bytes, $offset);
            $map[is_int($key) ? $key : (string) $key] = $this->item($bytes, $offset);
        }

        return $map;
    }
}
