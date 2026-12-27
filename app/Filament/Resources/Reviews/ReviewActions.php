<?php

namespace App\Filament\Resources\Reviews;

use App\Domain\Reviews\ReviewModeration;
use App\Enums\ReviewStatus;
use App\Models\Review;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * The moderation actions of a review, for the table and the review page
 * (docs/40-blueprints/reviews.md › Eylemler). Every decision goes through
 * App\Domain\Reviews\ReviewModeration.
 */
final class ReviewActions
{
    /**
     * Why a review is not published (Değerlendirme ve Yorum Kuralları ›
     * Ne Yayınlanmaz): the sentence its author reads.
     *
     * @return array<string, string>
     */
    public static function reasons(): array
    {
        return [
            'abuse' => __('Değerlendirme hakaret, küfür, nefret söylemi ya da ayrımcılık içeriyor.'),
            'personal_data' => __('Değerlendirme kişisel veri (telefon, adres ya da başka bir kişinin adı) içeriyor.'),
            'off_topic' => __('Değerlendirme ürünle ilgili değil ya da reklam veya başka bir siteye bağlantı içeriyor.'),
            'health_claim' => __('Değerlendirme bir sağlık iddiası içeriyor; ürünlerimiz tıbbi ürün değildir.'),
            'unlawful' => __('Değerlendirme yasaya aykırı ya da başkasının haklarını ihlal eden bir içerik taşıyor.'),
        ];
    }

    public static function reason(string $key, ?string $note): string
    {
        return Str::limit(trim((self::reasons()[$key] ?? '').' '.trim((string) $note)), 255, '…');
    }

    public static function publish(): Action
    {
        return Action::make('publish')
            ->label(__('Yayınla'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn (Review $record): bool => in_array($record->status, [ReviewStatus::Pending, ReviewStatus::Rejected], true))
            ->authorize(fn (): bool => ReviewResource::allows('moderate'))
            ->modalHeading(__('Değerlendirmeyi Yayınla'))
            ->modalDescription(__('Değerlendirme olduğu gibi yayınlanır; ödül puanı ve kupon kurallara göre verilir, müşteriye e-posta gider.'))
            ->schema([
                Textarea::make('reply')->label(__('Mağaza Yanıtı (isteğe bağlı)'))->rows(3)->maxLength(1000),
            ])
            ->action(function (Review $record, array $data): void {
                $review = app(ReviewModeration::class)->publish($record, $data['reply'] ?? null);

                Notification::make()
                    ->success()
                    ->title(__('Değerlendirme Yayınlandı'))
                    ->body($review->rewarded_points > 0 ? __(':points puan verildi.', ['points' => $review->rewarded_points]) : null)
                    ->send();
            });
    }

    public static function reject(): Action
    {
        return Action::make('reject')
            ->label(__('Reddet'))
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (Review $record): bool => $record->status === ReviewStatus::Pending)
            ->authorize(fn (): bool => ReviewResource::allows('moderate'))
            ->modalHeading(__('Değerlendirmeyi Reddet'))
            ->modalDescription(__('Müşteriye gerekçeyle birlikte e-posta gider; değerlendirmeyi düzenleyip yeniden gönderebilir.'))
            ->schema(self::reasonFields())
            ->action(function (Review $record, array $data): void {
                app(ReviewModeration::class)->reject($record, self::reason($data['reason'], $data['note'] ?? null));

                Notification::make()->success()->title(__('Değerlendirme reddedildi.'))->send();
            });
    }

    public static function reply(): Action
    {
        return Action::make('reply')
            ->label(fn (Review $record): string => filled($record->reply) ? __('Yanıtı Düzenle') : __('Yanıtla'))
            ->icon(Heroicon::OutlinedChatBubbleLeft)
            ->color('gray')
            ->visible(fn (Review $record): bool => $record->status === ReviewStatus::Published)
            ->authorize(fn (): bool => ReviewResource::allows('moderate'))
            ->fillForm(fn (Review $record): array => ['reply' => $record->reply])
            ->schema([
                Textarea::make('reply')
                    ->label(__('Mağaza Yanıtı'))
                    ->helperText(__('Değerlendirmenin altında “Mağaza yanıtı” başlığıyla görünür. Boş bırakılırsa yanıt kalkar.'))
                    ->rows(4)
                    ->maxLength(1000),
            ])
            ->action(function (Review $record, array $data): void {
                app(ReviewModeration::class)->reply($record, $data['reply'] ?? null);

                Notification::make()->success()->title(__('Yanıt kaydedildi.'))->send();
            });
    }

    public static function remove(): Action
    {
        return Action::make('remove')
            ->label(__('Yayından Kaldır'))
            ->icon(Heroicon::OutlinedEyeSlash)
            ->color('danger')
            ->visible(fn (Review $record): bool => $record->status === ReviewStatus::Published)
            ->authorize(fn (): bool => ReviewResource::allows('moderate'))
            ->modalHeading(__('Değerlendirmeyi Yayından Kaldır'))
            ->modalDescription(__('Kurallara aykırı olduğu sonradan anlaşılan değerlendirme kaldırılır; verilen puan geri alınır, kullanılmamış kupon kapanır.').' '.__('Müşteriye gerekçeyle birlikte e-posta gider.'))
            ->schema(self::reasonFields())
            ->action(function (Review $record, array $data): void {
                app(ReviewModeration::class)->remove($record, self::reason($data['reason'], $data['note'] ?? null));

                Notification::make()->success()->title(__('Değerlendirme yayından kaldırıldı.'))->send();
            });
    }

    public static function bulkPublish(): BulkAction
    {
        return BulkAction::make('publish')
            ->label(__('Yayınla'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->requiresConfirmation()
            ->modalDescription(__('Seçilenlerden onay bekleyenler olduğu gibi yayınlanır.'))
            ->authorize(fn (): bool => ReviewResource::allows('moderate'))
            ->action(function (Collection $records): void {
                $published = $records->filter(fn (Review $review): bool => $review->status === ReviewStatus::Pending)
                    ->each(fn (Review $review) => app(ReviewModeration::class)->publish($review))
                    ->count();

                Notification::make()->success()->title(trans_choice(':count değerlendirme yayınlandı.', $published))->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    public static function bulkReject(): BulkAction
    {
        return BulkAction::make('reject')
            ->label(__('Reddet'))
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->authorize(fn (): bool => ReviewResource::allows('moderate'))
            ->schema(self::reasonFields())
            ->action(function (Collection $records, array $data): void {
                $reason = self::reason($data['reason'], $data['note'] ?? null);
                $rejected = $records->filter(fn (Review $review): bool => $review->status === ReviewStatus::Pending)
                    ->each(fn (Review $review) => app(ReviewModeration::class)->reject($review, $reason))
                    ->count();

                Notification::make()->success()->title(trans_choice(':count değerlendirme reddedildi.', $rejected))->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    /** @return array<int, mixed> */
    private static function reasonFields(): array
    {
        return [
            Select::make('reason')
                ->label(__('Gerekçe'))
                ->options(self::reasons())
                ->required()
                ->native(false),
            Textarea::make('note')
                ->label(__('Açıklama (isteğe bağlı)'))
                ->helperText(__('Gerekçenin ardından müşteriye gider: hangi ifadenin kurala uymadığı gibi.'))
                ->rows(2)
                ->maxLength(150),
        ];
    }
}
