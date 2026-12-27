<?php

namespace App\Filament\Support;

use App\Models\BlogPost;
use App\Models\Campaign;
use App\Models\Coupon;
use App\Support\Localization\Locales;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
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
            ->modalHeading(__('Kaydı Çoğalt'))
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
            self::suffix($copy, 'name');
            self::uniqueSlugs($copy);
            $copy->is_active = false;
            $copy->is_featured = false;
        });
    }

    /** @param  class-string<resource>  $resource */
    public static function post(string $resource): Action
    {
        return self::action($resource, function (BlogPost $copy): void {
            self::suffix($copy, 'title');
            self::uniqueSlugs($copy);
            $copy->published_at = null;
            $copy->is_featured = false;
            $copy->view_count = 0;
        });
    }

    /**
     * "Yaz Kampanyası (kopya)" in every language that has the text, each in
     * its own words ("Summer Offer (copy)"), whatever the panel's language.
     */
    private static function suffix(Model $copy, string $attribute): void
    {
        foreach ($copy->getTranslations($attribute) as $locale => $value) {
            if (filled($value)) {
                $copy->setTranslation($attribute, $locale, $value.' '.__('(kopya)', [], (string) $locale));
            }
        }
    }

    /**
     * Each language's address gets its own word for a copy ("-kopya",
     * "-copy"), then "-kopya-2"… until nothing holds it.
     */
    private static function uniqueSlugs(Model $copy): void
    {
        foreach ($copy->getTranslations('slug') as $locale => $slug) {
            if (blank($slug)) {
                continue;
            }

            $word = Str::slug(__('(kopya)', [], (string) $locale), '-', (string) $locale) ?: 'kopya';
            $candidate = $slug.'-'.$word;
            $number = 2;

            while ($copy::query()->withTrashed()->where(fn (Builder $query) => collect(Locales::known())->each(fn (string $known) => $query->orWhere('slug->'.$known, $candidate)))->exists()) {
                $candidate = $slug.'-'.$word.'-'.$number++;
            }

            $copy->setTranslation('slug', $locale, $candidate);
        }
    }
}
