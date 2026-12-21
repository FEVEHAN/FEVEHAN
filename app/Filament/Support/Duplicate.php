<?php

namespace App\Filament\Support;

use App\Models\BlogPost;
use App\Models\Campaign;
use App\Models\Coupon;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * "Çoğalt": a copy of a record to start from (a coupon, a campaign, an
 * article). The copy never goes live by itself: coupons start passive and
 * unused, campaigns inactive, articles unpublished, and every address or
 * code is made unique. The editor opens on the copy.
 */
final class Duplicate
{
    /**
     * @param  class-string<resource>  $resource
     * @param  Closure(Model): void  $prepare  makes the unsaved copy ready
     */
    public static function action(string $resource, Closure $prepare): Action
    {
        return Action::make('duplicate')
            ->label(__('Çoğalt'))
            ->icon(Heroicon::OutlinedDocumentDuplicate)
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading(__('Kaydı çoğalt'))
            ->modalDescription(__('Kopya yayında olmadan, kapalı olarak oluşturulur.'))
            ->modalSubmitActionLabel(__('Çoğalt'))
            ->visible(fn (Model $record): bool => $resource::canCreate() && ! (method_exists($record, 'trashed') && $record->trashed()))
            ->action(function (Model $record, Action $action) use ($resource, $prepare): void {
                // fresh(): a list row carries counts and exists flags that are not columns.
                $copy = $record->fresh()->replicate();
                $prepare($copy);

                try {
                    $copy->save();
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title(__('Çoğaltılamadı'))->body(collect($exception->errors())->flatten()->first())->send();

                    return;
                }

                Notification::make()->success()->title(__('Kopya oluşturuldu.'))->send();

                $action->redirect($resource::getUrl('edit', ['record' => $copy]));
            });
    }

    /** @param  class-string<resource>  $resource */
    public static function coupon(string $resource): Action
    {
        return self::action($resource, function (Coupon $copy): void {
            $base = $copy->code;
            $number = 2;

            do {
                $code = $base.'-'.$number++;
            } while (Coupon::query()->withTrashed()->where('code', $code)->exists());

            $copy->code = $code;
            $copy->used_count = 0;
            $copy->order_id = null;
            $copy->is_active = false;
        });
    }

    /** @param  class-string<resource>  $resource */
    public static function campaign(string $resource): Action
    {
        return self::action($resource, function (Campaign $copy): void {
            self::suffix($copy, 'name', __('(kopya)'));
            self::uniqueSlugs($copy);
            $copy->is_active = false;
            $copy->is_featured = false;
        });
    }

    /** @param  class-string<resource>  $resource */
    public static function post(string $resource): Action
    {
        return self::action($resource, function (BlogPost $copy): void {
            self::suffix($copy, 'title', __('(kopya)'));
            self::uniqueSlugs($copy);
            $copy->published_at = null;
            $copy->is_featured = false;
            $copy->view_count = 0;
        });
    }

    /** "Yaz Kampanyası (kopya)" in every language that has the text. */
    private static function suffix(Model $copy, string $attribute, string $suffix): void
    {
        foreach ($copy->getTranslations($attribute) as $locale => $value) {
            if (filled($value)) {
                $copy->setTranslation($attribute, $locale, $value.' '.$suffix);
            }
        }
    }

    /** Each language's address gets "-kopya", "-kopya-2"… until nothing holds it. */
    private static function uniqueSlugs(Model $copy): void
    {
        foreach ($copy->getTranslations('slug') as $locale => $slug) {
            if (blank($slug)) {
                continue;
            }

            $candidate = $slug.'-kopya';
            $number = 2;

            while ($copy::query()->withTrashed()->where('slug->'.$locale, $candidate)->exists()) {
                $candidate = $slug.'-kopya-'.$number++;
            }

            $copy->setTranslation('slug', $locale, $candidate);
        }
    }
}
