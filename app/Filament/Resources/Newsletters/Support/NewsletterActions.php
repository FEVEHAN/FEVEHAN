<?php

namespace App\Filament\Resources\Newsletters\Support;

use App\Domain\Newsletter\AudienceQuery;
use App\Domain\Newsletter\Newsletters;
use App\Domain\Notifications\AutomationSettings;
use App\Domain\Notifications\Notifier;
use App\Enums\NewsletterStatus;
use App\Enums\NotificationStatus;
use App\Filament\Resources\Newsletters\NewsletterResource;
use App\Filament\Resources\Newsletters\Pages\EditNewsletter;
use App\Filament\Resources\Shared\Display;
use App\Filament\Support\Duplicate;
use App\Models\Newsletter;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Throwable;

/**
 * What can be done with a newsletter from its pages. On the edit page the
 * form is saved first, so what is looked at, tried or sent is what is on
 * the screen.
 */
final class NewsletterActions
{
    public static function preview(): Action
    {
        return Action::make('preview')
            ->label(__('Ön İzle'))
            ->icon(Heroicon::OutlinedEye)
            ->color('gray')
            ->mountUsing(self::saveFirst())
            ->modalHeading(fn (Newsletter $record): string => $record->subject)
            ->modalContent(fn (Newsletter $record) => NewsletterPreview::frames($record))
            ->modalWidth('7xl')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('Kapat'));
    }

    public static function test(): Action
    {
        return Action::make('test')
            ->label(__('Deneme Gönder'))
            ->icon(Heroicon::OutlinedEnvelope)
            ->color('gray')
            ->mountUsing(self::saveFirst())
            ->modalHeading(__('Deneme Gönder'))
            ->modalDescription(__('Bültenin bir kopyası, konusunun başında “[Deneme]” yazarak hemen gider. Abonelere gönderilmez.'))
            ->modalSubmitActionLabel(__('Gönder'))
            ->schema([
                TextInput::make('email')
                    ->label(__('E-posta'))
                    ->email()
                    ->required()
                    ->default(fn (): ?string => Auth::user()?->email)
                    ->readOnly(fn (): bool => ! NewsletterResource::allows('send')),
            ])
            ->action(function (Newsletter $record, array $data): void {
                $user = Auth::user();
                $address = NewsletterResource::allows('send') ? (string) $data['email'] : (string) $user?->email;

                try {
                    app(Newsletters::class)->sendTest($record, $address, $user?->first_name);
                } catch (Throwable $exception) {
                    report($exception);
                    Notification::make()->danger()->title(__('Deneme E-postası Gönderilemedi'))->body(__('E-posta sunucusuna ulaşılamadı.'))->send();

                    return;
                }

                Notification::make()->success()->title(__('Deneme E-postası Gönderildi'))->body($address)->send();
            });
    }

    public static function send(): Action
    {
        return Action::make('send')
            ->label(__('Şimdi Gönder'))
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->visible(fn (Newsletter $record): bool => $record->isDraft() && NewsletterResource::allows('send'))
            ->authorize(fn (): bool => NewsletterResource::allows('send'))
            ->mountUsing(self::saveFirst(checked: true))
            ->requiresConfirmation()
            ->modalHeading(fn (Newsletter $record): string => __(':count kişiye gönderilsin mi?', ['count' => number_text(AudienceQuery::for($record)->count())]))
            ->modalDescription(fn (Newsletter $record): string => self::sendNote($record))
            ->modalSubmitActionLabel(__('Gönder'))
            ->schema([self::pendingConsent()])
            ->action(fn (Newsletter $record, Action $action) => self::run($action, $record, function () use ($record): string {
                app(Newsletters::class)->start($record, self::user());

                return __('Gönderim başladı.');
            }));
    }

    public static function schedule(): Action
    {
        return Action::make('schedule')
            ->label(__('Zamanla'))
            ->icon(Heroicon::OutlinedClock)
            ->color('gray')
            ->visible(fn (Newsletter $record): bool => $record->isDraft() && NewsletterResource::allows('send'))
            ->authorize(fn (): bool => NewsletterResource::allows('send'))
            ->mountUsing(self::saveFirst(checked: true))
            ->modalHeading(__('İleri Bir Zamana Planla'))
            ->modalDescription(fn (): string => __('Alıcılar gönderim anında belirlenir. Gönderim saatleri: :hours.', ['hours' => self::hours()]))
            ->modalSubmitActionLabel(__('Planla'))
            ->schema([
                DateTimePicker::make('scheduled_at')
                    ->label(__('Gönderim Zamanı'))
                    ->native(false)
                    ->seconds(false)
                    ->displayFormat('d.m.Y H:i')
                    ->default(fn (): CarbonImmutable => CarbonImmutable::tomorrow()->setTime(10, 0))
                    ->after('now')
                    ->required(),
                self::pendingConsent(),
            ])
            ->action(fn (Newsletter $record, array $data, Action $action) => self::run($action, $record, function () use ($record, $data): string {
                app(Newsletters::class)->schedule($record, CarbonImmutable::parse($data['scheduled_at']), self::user());

                return __('Bülten planlandı: :time.', ['time' => Display::dateTime($record->scheduled_at)]);
            }));
    }

    public static function unschedule(): Action
    {
        return self::step('unschedule', __('Planı İptal Et'), Heroicon::OutlinedXCircle, 'gray',
            fn (Newsletter $record): bool => $record->status === NewsletterStatus::Scheduled,
            __('Bülten taslağa döner; düzenleyip yeniden planlayabilirsiniz.'),
            fn (Newsletters $newsletters, Newsletter $record) => $newsletters->unschedule($record),
            __('Plan iptal edildi.'));
    }

    public static function stop(): Action
    {
        return self::step('stop', __('Durdur'), Heroicon::OutlinedStop, 'danger',
            fn (Newsletter $record): bool => $record->status === NewsletterStatus::Sending
                || ($record->status === NewsletterStatus::Sent && $record->logs()->where('status', NotificationStatus::Queued)->exists()),
            __('Sırada bekleyen e-postalar gönderilmez; gitmiş olanlar geri alınamaz.'),
            fn (Newsletters $newsletters, Newsletter $record) => $newsletters->stop($record),
            __('Gönderim durduruldu.'));
    }

    public static function resume(): Action
    {
        return self::step('resume', __('Devam Et'), Heroicon::OutlinedPlay, 'primary',
            fn (Newsletter $record): bool => $record->status === NewsletterStatus::Stopped,
            __('Bülten kalan kişilere gider; almış olanlara yeniden gönderilmez.'),
            fn (Newsletters $newsletters, Newsletter $record) => $newsletters->resume($record),
            __('Gönderim sürüyor.'));
    }

    public static function retry(): Action
    {
        return self::step('retry', __('Gönderilemeyenleri Yeniden Dene'), Heroicon::OutlinedArrowPath, 'primary',
            fn (Newsletter $record): bool => $record->status === NewsletterStatus::Sent && $record->logs()->where('status', NotificationStatus::Failed)->exists(),
            __('Yalnız gönderilemeyen kişilere yeniden denenir.'),
            fn (Newsletters $newsletters, Newsletter $record) => $newsletters->resume($record),
            __('Gönderim sürüyor.'));
    }

    /** A new draft from this one; its sending is not copied. */
    public static function duplicate(): Action
    {
        return Duplicate::action(NewsletterResource::class, function (Newsletter $copy): void {
            $copy->forceFill([
                'status' => NewsletterStatus::Draft,
                'scheduled_at' => null,
                'started_at' => null,
                'finished_at' => null,
                'recipients_total' => 0,
                'sent_by' => null,
            ]);
        })->modalDescription(__('Aynı içerikle yeni bir taslak açılır; kendiliğinden gönderilmez.'));
    }

    /**
     * @param  Closure(Newsletter): bool  $visible
     * @param  Closure(Newsletters, Newsletter): void  $do
     */
    private static function step(string $name, string $label, Heroicon $icon, string $color, Closure $visible, string $description, Closure $do, string $done): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon($icon)
            ->color($color)
            ->visible(fn (Newsletter $record): bool => NewsletterResource::allows('send') && $visible($record))
            ->authorize(fn (): bool => NewsletterResource::allows('send'))
            ->requiresConfirmation()
            ->modalDescription($description)
            ->modalSubmitActionLabel($label)
            ->action(fn (Newsletter $record, Action $action) => self::run($action, $record, function () use ($do, $record, $done): string {
                $do(app(Newsletters::class), $record);

                return $done;
            }));
    }

    /** Runs a change of status, tells how it went and shows the newsletter's page. @param  Closure(): string  $do */
    private static function run(Action $action, Newsletter $record, Closure $do): void
    {
        try {
            $title = $do();
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title(__('Yapılamadı'))->body(collect($exception->errors())->flatten()->implode(' '))->send();

            return;
        }

        Notification::make()->success()->title($title)->send();
        $action->redirect(NewsletterResource::getUrl($record->isDraft() ? 'edit' : 'view', ['record' => $record]));
    }

    /** Saves the edit page's form before the window opens; checked: also stops when the newsletter cannot be sent as it is. */
    private static function saveFirst(bool $checked = false): Closure
    {
        return function (Newsletter $record, Component $livewire, ?Schema $schema = null) use ($checked): void {
            if ($livewire instanceof EditNewsletter) {
                try {
                    $livewire->save(shouldRedirect: false, shouldSendSavedNotification: false);

                    /* Opening a window draws only the window: messages of an earlier try would stay under the fields. */
                    $livewire->resetErrorBag();
                    $livewire->forceRender();
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title(__('Önce Eksikleri Tamamlayın'))->body(collect($exception->errors())->flatten()->unique()->take(3)->implode(' '))->send();

                    throw $exception;
                }
            }

            $problems = $checked ? app(Newsletters::class)->problems($record->refresh()) : [];

            if ($problems !== []) {
                Notification::make()->danger()->title(__('Bülten Bu Hâliyle Gönderilemez'))->body(implode(' ', $problems))->send();

                throw new Halt;
            }

            $schema?->fill();
        };
    }

    private static function pendingConsent(): Checkbox
    {
        return Checkbox::make('pending_ok')
            ->label(__('Onay bekleyen abonelere de gideceğini biliyorum.'))
            ->accepted()
            ->visible(fn (Newsletter $record): bool => Newsletters::reachesPending($record));
    }

    private static function sendNote(Newsletter $record): string
    {
        $later = app(Notifier::class)->marketingSendTime();

        return Str::of($record->status === NewsletterStatus::Sent ? '' : __('Bir kişi ayda en çok iki bülten alır; sınırı dolan atlanır.'))
            ->when($later !== null, fn ($note) => $note->append(' ', __('Gönderim saatleri dışındasınız: e-postalar :time itibarıyla gider.', ['time' => Display::dateTime($later)])))
            ->toString();
    }

    /** "08:00–21:00": Ayarlar › Otomasyonlar. */
    private static function hours(): string
    {
        $settings = app(AutomationSettings::class);

        return $settings->get('marketing', 'window_start', '08:00').'–'.$settings->get('marketing', 'window_end', '21:00');
    }

    private static function user(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }
}
