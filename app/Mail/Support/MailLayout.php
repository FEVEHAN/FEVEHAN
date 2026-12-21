<?php

namespace App\Mail\Support;

use App\Models\Setting;

/**
 * What the panel may change in the frame of every e-mail (Ayarlar › E-posta
 * Şablonları): the colour of the one button, where the brand mark sits, a
 * note under every e-mail's footer text and a note under the body of one
 * e-mail. Nothing else of the layout moves: the 600px table, the type, the
 * legal footer and the colours of the tokens stay as the design system
 * writes them. Without settings the e-mails are the design system's.
 *
 * Stored under the setting "mail_layout":
 * button (ink|accent), align (left|center), note {tr, en},
 * notes {template: {tr, en}}.
 */
final class MailLayout
{
    public const KEY = 'mail_layout';

    /** @var array<string, mixed>|null The panel's unsaved values while it draws a preview. */
    private static ?array $preview = null;

    /** @param array<string, mixed>|null $options */
    public static function preview(?array $options): void
    {
        self::$preview = $options;
    }

    /** @return array<string, mixed> */
    public static function options(?array $override = null): array
    {
        $stored = $override ?? self::$preview ?? (array) Setting::get(self::KEY, []);

        return [
            'button' => in_array($stored['button'] ?? null, ['ink', 'accent'], true) ? $stored['button'] : 'ink',
            'align' => in_array($stored['align'] ?? null, ['left', 'center'], true) ? $stored['align'] : 'left',
            'note' => (array) ($stored['note'] ?? []),
            'notes' => (array) ($stored['notes'] ?? []),
        ];
    }

    /** The button's fill and the colour of its text. @return array{0: string, 1: string} */
    public static function buttonColors(): array
    {
        return self::options()['button'] === 'accent'
            ? [MailStyle::ACCENT, MailStyle::ON_ACCENT]
            : [MailStyle::INK, MailStyle::ON_INK];
    }

    public static function align(): string
    {
        return self::options()['align'];
    }

    /** The note under every e-mail's footer text, in the e-mail's language. */
    public static function footerNote(string $locale): ?string
    {
        $text = trim((string) (self::options()['note'][$locale] ?? ''));

        return $text === '' ? null : $text;
    }

    /** The note under the body of one e-mail. */
    public static function mailNote(?string $template, string $locale): ?string
    {
        if ($template === null) {
            return null;
        }

        $text = trim((string) (self::options()['notes'][$template][$locale] ?? ''));

        return $text === '' ? null : $text;
    }
}
