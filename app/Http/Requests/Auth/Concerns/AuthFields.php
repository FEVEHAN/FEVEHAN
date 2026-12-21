<?php

namespace App\Http\Requests\Auth\Concerns;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * What every sign-in form does to its fields before the rules: the
 * address trimmed and lower-cased (an account is found by it whatever the
 * case), and the e-mail rule (DNS checked in production only: a test or
 * a local seed has no mail server).
 *
 * @mixin FormRequest
 */
trait AuthFields
{
    protected function normalizeEmail(string $field = 'email'): void
    {
        if (is_string($this->input($field))) {
            $this->merge([$field => Str::lower(trim((string) $this->input($field)))]);
        }
    }

    /** @return list<string> */
    protected static function emailRules(): array
    {
        return ['string', 'max:255', app()->isProduction() ? 'email:rfc,dns' : 'email:rfc'];
    }
}
