<?php

namespace App\Filament\Resources\ServicePages\Support;

use App\Domain\Content\SafetyNotices;
use App\Filament\Resources\ServicePages\ServicePageSettings;
use App\Filament\Support\CatalogRoles;
use App\Support\Localization\Locales;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;

/** What an administrator does with an open safety notice, on its row. */
final class NoticeActions
{
    /** Writes to the buyers: only a notice that is saved as it stands and names its products. */
    public static function email(): Action
    {
        $notice = fn (array $arguments, Repeater $component): ?array => ServicePageSettings::savedNotice((array) ($component->getRawState()[$arguments['item']] ?? []));

        return Action::make('emailBuyers')
            ->label(__('Alıcılara E-posta Gönder'))
            ->tooltip(__('Alıcılara E-posta Gönder'))
            ->icon(Heroicon::OutlinedEnvelope)
            ->requiresConfirmation()
            ->modalHeading(__('Alıcılara e-posta gönderilsin mi?'))
            ->modalDescription(function (array $arguments, Repeater $component) use ($notice): string {
                $saved = $notice($arguments, $component);

                if ($saved === null) {
                    return __('Bu duyuruda kaydedilmemiş değişiklik var. Pencereyi kapatıp sayfayı kaydedin, sonra yeniden deneyin.');
                }

                if (SafetyNotices::products($saved) === []) {
                    return __('Duyurunun “İlgili Ürünler” alanı boş; kimin aldığı bilinmiyor. Ürünleri seçip sayfayı kaydedin.');
                }

                $figures = SafetyNotices::figures($saved);

                return match (true) {
                    $figures['buyers'] === 0 => __('Bu ürünleri seçtiğiniz tarihlerde alan kimse yok.'),
                    $figures['sent'] === 0 => __('Ürünü alan :buyers kişiye gider. Bu bir güvenlik bildirimidir: kampanya izni aranmaz, hemen gönderilir.', $figures),
                    $figures['sent'] >= $figures['buyers'] => __('Ürünü alan herkese (:buyers kişi) gönderildi. Sonradan alan olursa buradan yalnız onlara gönderebilirsiniz.', $figures),
                    default => __('Ürünü alan :buyers kişiden :sent kişiye daha önce gönderildi; yalnız kalanlara gider.', $figures),
                };
            })
            ->modalSubmitActionLabel(__('Gönder'))
            ->modalSubmitAction(function (Action $action, array $arguments, Repeater $component) use ($notice): Action|false {
                $figures = self::figures($notice($arguments, $component));

                return $figures['buyers'] > $figures['sent'] ? $action : false;
            })
            ->action(function (array $arguments, Repeater $component) use ($notice): void {
                abort_unless(CatalogRoles::has(CatalogRoles::ADMIN), 403);

                $saved = $notice($arguments, $component);
                $figures = self::figures($saved);

                if ($figures['buyers'] <= $figures['sent']) {
                    return;
                }

                SafetyNotices::send(SafetyNotices::id($saved));

                Notification::make()->success()
                    ->title(__('Gönderim Başladı'))
                    ->body(__(':count kişiye gidiyor. Sonucu Bildirim Kayıtları’nda görebilirsiniz.', ['count' => $figures['buyers'] - $figures['sent']]))
                    ->send();
            });
    }

    /** Moves the notice to the closed ones, its stages done; the page's own save keeps it. */
    public static function close(): Action
    {
        return Action::make('closeNotice')
            ->label(__('Duyuruyu Kapat'))
            ->tooltip(__('Duyuruyu Kapat'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->requiresConfirmation()
            ->modalDescription(__('Duyuru “Kapanan Duyurular” bölümüne taşınır, bütün aşamaları tamamlanır ve ürün sayfasındaki uyarı kalkar. Sayfayı kaydedince geçerli olur.'))
            ->action(function (array $arguments, Repeater $component, Get $get, Set $set): void {
                $open = $component->getRawState();
                $notice = $open[$arguments['item']] ?? null;

                if ($notice === null) {
                    return;
                }

                $stages = array_map(fn (array $stage): array => [...$stage, 'state' => 'complete'], (array) ($notice['timeline'] ?? []));

                if (data_get(end($stages), 'stage.tr') !== 'Kapanış') {
                    $stages[(string) Str::uuid()] = [
                        'stage' => Locales::each(fn (string $locale): string => __('Kapanış', [], $locale)),
                        'date' => Locales::each(fn (string $locale): string => date_text(now(), locale: $locale)),
                        'state' => 'complete',
                    ];
                }

                unset($open[$arguments['item']]);
                $set('recalls.past', [$arguments['item'] => [...$notice, 'timeline' => $stages], ...(array) $get('recalls.past')]);
                $component->rawState($open);

                Notification::make()->success()->title(__('Duyuru Kapananlara Taşındı'))->body(__('Geçerli olması için sayfayı kaydedin.'))->send();
            });
    }

    /**
     * @param  array<string, mixed>|null  $notice
     * @return array{buyers: int, sent: int}
     */
    private static function figures(?array $notice): array
    {
        return $notice === null || SafetyNotices::products($notice) === [] ? ['buyers' => 0, 'sent' => 0] : SafetyNotices::figures($notice);
    }
}
