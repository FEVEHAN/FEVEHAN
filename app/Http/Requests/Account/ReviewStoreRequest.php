<?php

namespace App\Http\Requests\Account;

use App\Domain\Reviews\PhotoEncoder;
use App\Domain\Reviews\VideoCleaner;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

/**
 * The review form of an order (pages_account.review_write): per product
 * (keyed by the product's address name, reviews[amber-ve-sedir][…]) the stars,
 * an optional comment of up to 1000 characters and up to three photos
 * (JPEG, PNG or WebP, 10 MB each; re-encoded on save); the delivery and
 * the packaging stars; whether only the initials are shown. Who may send
 * it (the signed e-mail link or the order's customer) is checked in the
 * controller, which then has ensureProductsAreIn() refuse a product the
 * order does not have.
 */
class ReviewStoreRequest extends FormRequest
{
    public const BODY_MAX = 1000;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reviews' => ['required', 'array', 'min:1', 'max:50'],
            'reviews.*' => ['array'],
            'reviews.*.rating' => ['required', 'integer', 'between:1,5'],
            'reviews.*.body' => ['nullable', 'string', 'max:'.self::BODY_MAX],
            'reviews.*.photos' => ['nullable', 'array', 'max:'.PhotoEncoder::MAX_FILES],
            'reviews.*.photos.*' => ['file', 'image', 'mimes:'.implode(',', PhotoEncoder::EXTENSIONS), 'max:'.PhotoEncoder::MAX_KILOBYTES, 'dimensions:max_width=12000,max_height=12000'],
            'reviews.*.video' => ['nullable', 'file', 'mimetypes:'.implode(',', VideoCleaner::TYPES), 'max:'.VideoCleaner::MAX_KILOBYTES],
            'delivery_rating' => ['nullable', 'integer', 'between:1,5'],
            'packaging_rating' => ['nullable', 'integer', 'between:1,5'],
            'show_initials_only' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Every product sent must be one the order can review (the
     * controller gives their address names once it knows the visitor may
     * write, so a stranger learns nothing about the order). One unknown
     * product refuses the whole form: nothing is saved, nobody is thanked.
     *
     * @param  list<string>  $slugs
     *
     * @throws ValidationException
     */
    public function ensureProductsAreIn(array $slugs): void
    {
        $unknown = array_diff(array_map(strval(...), array_keys((array) $this->validated('reviews'))), $slugs);

        if ($unknown === []) {
            return;
        }

        throw ValidationException::withMessages(collect($unknown)
            ->mapWithKeys(fn (string $slug): array => ['reviews.'.$slug => __('Bu siparişte olmayan bir ürünü değerlendiremezsiniz. Sayfayı yenileyip yeniden deneyin.')])
            ->all());
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reviews.required' => __('Ürüne bir puan verin.'),
            'reviews.array' => __('Ürüne bir puan verin.'),
            'reviews.min' => __('Ürüne bir puan verin.'),
            'reviews.*.rating.required' => __('Ürüne bir puan verin.'),
            'reviews.*.rating.between' => __('Ürüne bir puan verin.'),
            'reviews.*.body.max' => __('Yorumunuz en çok :max karakter olabilir.', ['max' => self::BODY_MAX]),
            'reviews.*.photos.max' => trans_choice('{1} En fazla :count fotoğraf ekleyebilirsiniz.|[0,*] En fazla :count fotoğraf ekleyebilirsiniz.', (int) (PhotoEncoder::MAX_FILES), ['count' => PhotoEncoder::MAX_FILES]),
            'reviews.*.photos.*.image' => __('Fotoğraf okunamadı. JPEG, PNG ya da WebP biçiminde bir fotoğraf seçin.'),
            'reviews.*.photos.*.mimes' => __('Fotoğraf okunamadı. JPEG, PNG ya da WebP biçiminde bir fotoğraf seçin.'),
            'reviews.*.video.mimetypes' => __('Video okunamadı. MP4 ya da MOV biçiminde bir video seçin.'),
            'reviews.*.video.max' => __('Video en çok 50 MB olabilir.'),
            'reviews.*.photos.*.max' => __('Her fotoğraf en çok 10 MB olabilir.'),
            'reviews.*.photos.*.uploaded' => __('Her fotoğraf en çok 10 MB olabilir.'),
            'reviews.*.photos.*.file' => __('Fotoğraf okunamadı. JPEG, PNG ya da WebP biçiminde bir fotoğraf seçin.'),
            'reviews.*.photos.*.dimensions' => __('Fotoğraf okunamadı. JPEG, PNG ya da WebP biçiminde bir fotoğraf seçin.'),
            'reviews.*.video.uploaded' => __('Video en çok 50 MB olabilir.'),
            'reviews.*.video.file' => __('Video okunamadı. MP4 ya da MOV biçiminde bir video seçin.'),
        ];
    }
}
