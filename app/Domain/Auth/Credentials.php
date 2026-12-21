<?php

namespace App\Domain\Auth;

use Illuminate\Validation\Rules\Password;

/**
 * The rules every sign-in and account form shares (50-security.md;
 * styleguide › Gizlilik ve Güvenlik Kalıpları): a new password is at
 * least 8 characters with no forced symbols, and one found in leaked
 * password lists is refused (k-anonymity: the password itself never
 * leaves the server); the leak check needs the network, so it runs in
 * production. Their messages say what happened and how to fix it.
 */
final class Credentials
{
    public const PASSWORD_MIN = 8;

    public static function newPassword(): Password
    {
        $rule = Password::min(self::PASSWORD_MIN);

        return app()->isProduction() ? $rule->uncompromised() : $rule;
    }

    /**
     * Messages for a new password field named $field.
     *
     * @return array<string, string>
     */
    public static function passwordMessages(string $field = 'password'): array
    {
        return [
            $field.'.required' => __('Bir şifre yazın. En az :min karakter olmalı.', ['min' => self::PASSWORD_MIN]),
            $field.'.min' => __('Şifreniz en az :min karakter olmalı. Uzun bir cümle en güvenlisi.', ['min' => self::PASSWORD_MIN]),
            $field.'.uncompromised' => __('Bu şifre sızdırılmış şifre listelerinde var. Başka bir şifre seçin.'),
            $field.'.confirmed' => __('Şifreler aynı değil. Yeni şifreyi iki alana da aynı yazın.'),
            $field.'.*' => __('Şifreniz en az :min karakter olmalı. Uzun bir cümle en güvenlisi.', ['min' => self::PASSWORD_MIN]),
        ];
    }

    /**
     * Messages for an e-mail field.
     *
     * @return array<string, string>
     */
    public static function emailMessages(string $field = 'email'): array
    {
        return [
            $field.'.required' => __('E-posta adresinizi yazın.'),
            $field.'.*' => __('E-posta adresinizi kontrol edin. Örnek: ad@fevehan.com'),
        ];
    }
}
