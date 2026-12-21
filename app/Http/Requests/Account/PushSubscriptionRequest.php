<?php

namespace App\Http\Requests\Account;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * A browser's push subscription (js/push.js, PushSubscription.toJSON()).
 * The server will send requests to the endpoint, so only the known push
 * services are accepted (config/webpush.php › hosts).
 */
class PushSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'endpoint' => ['required', 'string', 'max:1000', function (string $attribute, mixed $value, Closure $fail): void {
                if (! self::isPushService((string) $value)) {
                    $fail(__('Bu tarayıcı desteklenmiyor.'));
                }
            }],
            'keys.p256dh' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{80,120}={0,2}$/'],
            'keys.auth' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{16,44}={0,2}$/'],
        ];
    }

    private static function isPushService(string $endpoint): bool
    {
        $parts = parse_url($endpoint);

        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['port']) || blank($parts['host'] ?? null)) {
            return false;
        }

        $host = Str::lower($parts['host']);

        return collect((array) config('webpush.hosts'))->contains(fn (string $known): bool => $host === $known || str_ends_with($host, '.'.$known));
    }
}
