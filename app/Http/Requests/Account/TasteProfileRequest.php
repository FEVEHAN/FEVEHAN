<?php

namespace App\Http\Requests\Account;

use App\Enums\Room;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Scent profile › "Profilinizi Düzeltin" (pages_member.scent_profile): the
 * liked families, the notes to keep away from, the strength, the rooms and
 * whether suggestions use the profile; or "Koku Profilimi Sil"
 * (delete_profile), which needs nothing else.
 */
class TasteProfileRequest extends FormRequest
{
    /**
     * Notes the customer can keep away from: the key, the chip's label and
     * the words that find the note in a product's notes (Turkish, lower case).
     *
     * @var array<string, array{0: string, 1: list<string>}>
     */
    public const AVOID = [
        'vanilla' => ['Vanilya', ['vanilya']],
        'rose' => ['Gül', ['gül']],
        'musk' => ['Misk', ['misk']],
        'smoke' => ['İsli ve Tütsü', ['tütsü', 'tütün', 'duman']],
        'patchouli' => ['Paçuli', ['paçuli']],
        'lily' => ['Zambak', ['zambak']],
        'oud' => ['Ud', ['ud']],
        'leather' => ['Deri', ['deri']],
        'lavender' => ['Lavanta', ['lavanta']],
        'coconut' => ['Hindistan Cevizi', ['hindistan cevizi']],
    ];

    /** Strength answers, lightest first. */
    public const STRENGTHS = ['light', 'medium', 'strong'];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function isDeletion(): bool
    {
        return $this->boolean('delete_profile');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        if ($this->isDeletion()) {
            return ['delete_profile' => ['accepted']];
        }

        return [
            'families' => ['nullable', 'array', 'max:8'],
            'families.*' => ['string', 'distinct', Rule::exists('scent_families', 'key')],
            'avoid' => ['nullable', 'array', 'max:'.count(self::AVOID)],
            'avoid.*' => ['string', 'distinct', Rule::in(array_keys(self::AVOID))],
            'strength' => ['required', Rule::in(self::STRENGTHS)],
            'rooms' => ['nullable', 'array', 'max:'.count(Room::cases())],
            'rooms.*' => ['string', 'distinct', Rule::enum(Room::class)],
            'use_profile' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'families.*' => __('Listeden bir koku ailesi seçin.'),
            'avoid.*' => __('Listeden bir nota seçin.'),
            'strength.*' => __('Bir yoğunluk seçin.'),
            'rooms.*' => __('Listeden bir oda seçin.'),
        ];
    }

    /**
     * The profile with the corrected choices; what the shop worked out
     * (affinity, the scent finder's answers and day) is kept.
     *
     * @param  array<string, mixed>  $profile
     * @return array<string, mixed>
     */
    public function profile(array $profile): array
    {
        return array_merge($profile, [
            'families' => array_values((array) $this->input('families', [])),
            'avoid' => array_values((array) $this->input('avoid', [])),
            'strength' => (string) $this->input('strength'),
            'rooms' => array_values((array) $this->input('rooms', [])),
            'use_profile' => $this->boolean('use_profile'),
        ]);
    }
}
