<?php

namespace App\Http\Requests\Forms;

use App\Http\Requests\Forms\Concerns\ContactFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * The weddings and events quote (design-system/src/pages_services.py ›
 * events; field names as the template's): contact, the event (type,
 * quantity from 30, the day at least 8 weeks ahead, the package) and a
 * note. The phone is optional.
 */
class EventsRequest extends FormRequest
{
    use ContactFields;

    /** Event types of the form's list. */
    public const EVENT_TYPES = ['wedding', 'engagement', 'baby', 'corporate', 'other'];

    /** Packages (the plan cards). */
    public const PACKAGES = ['mini', 'match', 'diffuser'];

    /** The smallest order. */
    public const MIN_QUANTITY = 30;

    /** Weeks the workshop needs before the day. */
    public const LEAD_WEEKS = 8;

    public const NOTE_LIMIT = 500;

    /** The earliest day the form accepts: today plus the lead time (Y-m-d). */
    public static function earliestDate(): string
    {
        return Carbon::today()->addWeeks(self::LEAD_WEEKS)->toDateString();
    }

    public function authorize(): bool
    {
        return true;
    }

    /** Back to the form itself when something needs fixing. */
    protected function getRedirectUrl(): string
    {
        return route('events').'#ev-form';
    }

    protected function prepareForValidation(): void
    {
        $this->prepareContactFields();
        $this->merge([
            'quantity' => filled($this->input('quantity')) ? preg_replace('/[\s.,]+/', '', (string) $this->input('quantity')) : null,
            'event_note' => filled($this->input('event_note')) ? trim((string) $this->input('event_note')) : null,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...$this->contactRules(),
            'event_type' => ['required', Rule::in(self::EVENT_TYPES)],
            'quantity' => ['required', 'integer', 'min:'.self::MIN_QUANTITY, 'max:9999'],
            'event_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.self::earliestDate(), 'before_or_equal:+2 years'],
            'package' => ['required', Rule::in(self::PACKAGES)],
            'event_note' => ['nullable', 'string', 'max:'.self::NOTE_LIMIT],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...$this->contactMessages(),
            'event_type.*' => __('Listeden bir seçenek seçin.'),
            'quantity.required' => __('Kaç adet istediğinizi yazın.'),
            'quantity.integer' => __('Adedi rakamla yazın.'),
            'quantity.min' => trans_choice('{1} En az :min adet.|[0,*] En az :min adet.', (int) (self::MIN_QUANTITY), ['min' => self::MIN_QUANTITY]),
            'quantity.*' => __('Adedi rakamla yazın.'),
            'event_date.required' => __('Etkinlik tarihini seçin.'),
            'event_date.after_or_equal' => __('En erken 8 hafta sonrası.'),
            'event_date.before_or_equal' => __('Etkinlik tarihi en fazla iki yıl sonrası olabilir.'),
            'event_date.*' => __('Etkinlik tarihini gün, ay ve yıl olarak seçin.'),
            'package.*' => __('Bir paket seçin.'),
            'event_note.*' => __('Not en fazla :max karakter olabilir.', ['max' => self::NOTE_LIMIT]),
        ];
    }

    /**
     * The rest of the form, kept on the record by field name.
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        return [
            'event_type' => $this->validated('event_type'),
            'quantity' => (int) $this->validated('quantity'),
            'event_date' => $this->validated('event_date'),
            'package' => $this->validated('package'),
            'event_note' => $this->validated('event_note'),
            'phone_country' => $this->validated('phone_country'),
        ];
    }
}
