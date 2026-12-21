<?php

namespace App\Filament\Resources\FormSubmissions\Support;

use App\Domain\Content\Pages\EventsPage;
use App\Models\FormSubmission;
use Illuminate\Support\Str;

/**
 * A form submission's data (the fields after the contact columns, keyed by
 * the form's field names; App\Http\Requests\Forms\*Request::details()) as
 * label => answer for the panel. Option codes read as the form shows them;
 * an unknown field shows its name made readable. Empty answers are left out.
 */
final class FormAnswers
{
    /** Field name => label (translation key). */
    public const LABELS = [
        'tax_number' => 'Vergi Numarası',
        'tax_office' => 'Vergi Dairesi',
        'store_type' => 'Mağaza Türü',
        'website' => 'Web Sitesi',
        'event_type' => 'Etkinlik Türü',
        'quantity' => 'Adet',
        'event_date' => 'Etkinlik Tarihi',
        'package' => 'Paket',
        'event_note' => 'Not',
        'note' => 'Not',
        'city' => 'Şehir',
        'area_m2' => 'Alan (m²)',
        'notify' => 'Haber Verilecek Satış',
        'position' => 'Pozisyon',
        'message' => 'Mesaj',
        'score' => 'Önerme Puanı (0–10)',
        'comment' => 'Nedeni',
        'order_number' => 'Sipariş',
        'phone_country' => 'Telefon Ülkesi',
    ];

    /** Option codes => labels (translation keys), as the forms offer them. */
    public const OPTIONS = [
        'store_type' => [
            'concept' => 'Konsept Mağaza',
            'home' => 'Ev ve Dekorasyon',
            'gift' => 'Hediyelik',
            'hotel' => 'Otel ve Spa',
            'online' => 'Çevrim İçi Mağaza',
        ],
        'event_type' => [
            'wedding' => 'Düğün ve Nikâh',
            'engagement' => 'Nişan ve Söz',
            'baby' => 'Doğum ve Baby Shower',
            'corporate' => 'Şirket Etkinliği',
            'other' => 'Diğer',
        ],
    ];

    /** @return array<string, string> */
    public static function for(FormSubmission $submission): array
    {
        $answers = [];

        foreach ((array) $submission->data as $field => $value) {
            $text = self::value((string) $field, $value);

            if ($text === null || $text === '') {
                continue;
            }

            $label = isset(self::LABELS[$field]) ? __(self::LABELS[$field]) : Str::headline((string) $field);

            $answers[self::unique($answers, $label)] = $text;
        }

        return $answers;
    }

    private static function value(string $field, mixed $value): ?string
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }

        if (is_array($value)) {
            $parts = array_filter(array_map(fn (mixed $item): ?string => self::value($field, $item), $value), fn (?string $part): bool => filled($part));

            return implode(', ', $parts);
        }

        if (is_bool($value)) {
            return $value ? __('Evet') : __('Hayır');
        }

        if (isset(self::OPTIONS[$field][$value])) {
            return __(self::OPTIONS[$field][$value]);
        }

        return match ($field) {
            'package' => self::package((string) $value),
            'quantity', 'area_m2' => is_numeric($value) ? number_text((float) $value) : (string) $value,
            'event_date' => self::date((string) $value),
            default => (string) $value,
        };
    }

    private static function package(string $code): string
    {
        foreach (EventsPage::packages() as $package) {
            if ($package['value'] === $code) {
                return __($package['title']);
            }
        }

        return $code;
    }

    private static function date(string $value): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? date_text($value, 'long') : $value;
    }

    /** Two fields with one label (event_note and note) keep both answers. @param  array<string, string>  $answers */
    private static function unique(array $answers, string $label): string
    {
        $key = $label;
        $n = 2;

        while (array_key_exists($key, $answers)) {
            $key = $label.' ('.$n++.')';
        }

        return $key;
    }
}
