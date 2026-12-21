<?php

namespace App\Mail\Support;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Small writing rules of the e-mails: translated sentences with inline
 * markup, day ranges, masked addresses, sizes. Everything runs in the
 * mail's locale (the Mailable renders inside withLocale()).
 */
final class MailText
{
    /**
     * A translated sentence with numbered tags, as lang/en.json keeps them
     * (design-system/src/i18n.py): "<0>Son Ödeme:</0> 21 Aralık 2026".
     * The text is escaped as a whole; then for each number:
     *  - a string opening tag wraps <n>…</n> (its closing tag follows) or
     *    stands for <n/> (a void element such as <br>);
     *  - an Htmlable is a whole element kept as written (a phone link,
     *    a code): it replaces <n></n>, which has no words in the key.
     *
     * @param  array<int, string|Htmlable>  $tags
     */
    public static function tagged(string $text, array $tags = []): HtmlString
    {
        $html = e($text, false);

        foreach ($tags as $index => $tag) {
            if ($tag instanceof Htmlable) {
                $html = str_replace(
                    ['&lt;'.$index.'&gt;&lt;/'.$index.'&gt;', '&lt;'.$index.'/&gt;'],
                    $tag->toHtml(),
                    $html,
                );

                continue;
            }

            $name = preg_match('/^<\s*([a-z][a-z0-9-]*)/i', $tag, $match) ? strtolower($match[1]) : null;
            $html = str_replace(
                ['&lt;'.$index.'/&gt;', '&lt;'.$index.'&gt;', '&lt;/'.$index.'&gt;'],
                [$tag, $tag, $name !== null && ! in_array($name, ['br', 'img', 'hr', 'wbr'], true) ? '</'.$name.'>' : ''],
                $html,
            );
        }

        return new HtmlString($html);
    }

    /**
     * An estimated delivery window: "17–18 Aralık", "17 Aralık",
     * "31 Aralık – 2 Ocak" (English: "17–18 December").
     */
    public static function dayRange(?CarbonInterface $from, ?CarbonInterface $to = null): string
    {
        if ($from === null) {
            return $to !== null ? date_text($to, 'day') : '';
        }

        if ($to === null || $from->isSameDay($to)) {
            return date_text($from, 'day');
        }

        if ($from->isSameMonth($to)) {
            return $from->day.'–'.date_text($to, 'day');
        }

        return date_text($from, 'day').' – '.date_text($to, 'day');
    }

    /** "16 Aralık 2026, 14:32" / "16 December 2026, 14:32". */
    public static function dateTime(CarbonInterface $moment): string
    {
        return date_text($moment).', '.time_text($moment);
    }

    /** "13:00–17:00" / "13:00–17:00". */
    public static function timeRange(CarbonInterface $from, CarbonInterface $to): string
    {
        return time_text($from).'–'.time_text($to);
    }

    /** "elif.demir@fevehan.com" → "e•••@fevehan.com": enough to recognise, not to copy. */
    public static function maskEmail(string $email): string
    {
        if (! str_contains($email, '@')) {
            return $email;
        }

        return mb_substr($email, 0, 1).'•••@'.Str::after($email, '@');
    }

    /** "Zeynep Kaya" → "Zeynep K.". */
    public static function shortName(?string $name): string
    {
        $parts = preg_split('/\s+/u', trim((string) $name)) ?: [];

        if (count($parts) < 2) {
            return trim((string) $name);
        }

        $last = array_pop($parts);

        return implode(' ', $parts).' '.mb_strtoupper(mb_substr($last, 0, 1)).'.';
    }

    /** First name of a full name: "Ayşe Kaya" → "Ayşe". */
    public static function firstName(?string $name): string
    {
        return Str::before(trim((string) $name), ' ');
    }

    /** A download size: "184 KB", "2,4 MB" (English "2.4 MB"). */
    public static function fileSize(int $bytes): string
    {
        if ($bytes >= 1024 * 1024) {
            return number_text($bytes / (1024 * 1024), 1).' MB';
        }

        return number_text(max(1, (int) round($bytes / 1024))).' KB';
    }

    /** A number with its unit, never broken: "<span style=white-space:nowrap>0850 …</span>". */
    public static function nowrap(string $text): HtmlString
    {
        return new HtmlString('<span style="white-space:nowrap;">'.e($text).'</span>');
    }

    /** A code to type or read out (iade kodu, kupon, hediye kartı). */
    public static function code(string $text): HtmlString
    {
        return new HtmlString(self::codeTag().e($text).'</span>');
    }

    /** The opening tag of a code inside a translated sentence: tagged(__('Kod: <0>:code</0>'), [MailText::codeTag()]). */
    public static function codeTag(): string
    {
        return '<span style="font-family:'.e(MailStyle::MONO).';white-space:nowrap;">';
    }

    /** The opening tag of a number that never breaks (a phone number, an amount). */
    public static function nowrapTag(): string
    {
        return '<span style="white-space:nowrap;">';
    }

    /** A link inside running text: underlined, the link colour (muted in small print). */
    public static function link(string $href, bool $muted = false): string
    {
        return '<a href="'.e($href).'" style="color:'.($muted ? MailStyle::MUTED : MailStyle::LINK).';text-decoration:underline;">';
    }

    /** Text in the secondary colour inside a box ("Ayşe" under a gift message). */
    public static function muted(): string
    {
        return '<span style="color:'.MailStyle::MUTED.';">';
    }
}
