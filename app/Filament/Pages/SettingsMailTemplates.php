<?php

namespace App\Filament\Pages;

use App\Filament\Support\Fields;
use App\Http\Controllers\Dev\MailPreviewController;
use App\Mail\Support\MailCatalog;
use App\Mail\Support\MailLayout;
use App\Models\Setting;
use App\Support\Localization\Locales;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * Ayarlar › E-posta Şablonları: what the panel may change in the frame of
 * the 72 e-mails (docs/40-blueprints/pages.md › E-posta Şablonları): the
 * colour of the button, where the brand mark sits, a note under the footer
 * text of every e-mail and a note under the body of one. The sentences of
 * an e-mail are edited in Sayfa Metinleri › E-postalar. A preview draws the
 * e-mail with the values on the screen before they are saved; a draft keeps
 * unfinished work; a test e-mail goes to the administrator's own address.
 */
class SettingsMailTemplates extends SettingsPage
{
    private const DRAFT_KEY = 'mail_layout_draft';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'mail-templates';

    public static function getNavigationLabel(): string
    {
        return __('E-posta Şablonları');
    }

    public function getTitle(): string|Htmlable
    {
        return __('E-posta Şablonları');
    }

    protected function settingKeys(): array
    {
        return [MailLayout::KEY];
    }

    public function mount(): void
    {
        parent::mount();

        $this->data['preview'] = ['mail' => array_key_first(MailCatalog::MAILS), 'locale' => 'tr'];
        $this->form->fill($this->data);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('saveDraft')
                ->label(__('Taslak Kaydet'))
                ->icon(Heroicon::OutlinedDocument)
                ->color('gray')
                ->action(function (): void {
                    Setting::put(self::DRAFT_KEY, $this->layoutState($this->form->getRawState()));

                    Notification::make()->success()->title(__('Taslak kaydedildi'))->body(__('Yayınlamak için Kaydet’e basın.'))->send();
                }),
            Action::make('openDraft')
                ->label(__('Taslağı Aç'))
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->visible(fn (): bool => Setting::get(self::DRAFT_KEY) !== null)
                ->requiresConfirmation()
                ->modalDescription(__('Ekrandaki değerlerin yerine kayıtlı taslak gelir.'))
                ->action(function (): void {
                    $this->form->fill([...$this->form->getRawState(), MailLayout::KEY => (array) Setting::get(self::DRAFT_KEY)]);
                }),
            Action::make('sendTest')
                ->label(__('Deneme E-postası Gönder'))
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription(fn (): string => __('Seçili e-posta, ekrandaki değerlerle :address adresine gönderilir.', ['address' => (string) Auth::user()?->email]))
                ->action(fn () => $this->sendTest()),
        ];
    }

    protected function components(): array
    {
        $options = [];

        foreach (MailCatalog::MAILS as $template => [$group, $title]) {
            $options[$group][$template] = $title;
        }

        return [
            Section::make(__('Genel Düzen'))
                ->description(__('Bütün e-postaların çerçevesi. Genişlik, yazı, renkler ve yasal alt bilgi değişmez.'))
                ->schema([
                    Select::make(MailLayout::KEY.'.button')->label(__('Düğme Rengi'))
                        ->options(['ink' => __('Koyu (mürekkep)'), 'accent' => __('Orman yeşili')])->default('ink')->selectablePlaceholder(false)->live(onBlur: true),
                    Select::make(MailLayout::KEY.'.align')->label(__('Marka Konumu'))
                        ->options(['left' => __('Solda'), 'center' => __('Ortada')])->default('left')->selectablePlaceholder(false)->live(onBlur: true),
                    Textarea::make(MailLayout::KEY.'.note.tr')->label(__('Alt Not (Türkçe)'))->rows(2)->maxLength(300)->live(onBlur: true)
                        ->helperText(__('Her e-postanın alt bilgi metninin altına eklenir. Kampanya cümlesi yazmayın: işlem e-postalarında kampanya olmaz.')),
                    ...array_map(
                        fn (string $locale): Textarea => Textarea::make(MailLayout::KEY.'.note.'.$locale)->label(__('Alt Not (:language)', ['language' => Fields::localeLabel($locale)]))->rows(2)->maxLength(300)->live(onBlur: true),
                        Locales::others(),
                    ),
                ]),
            Section::make(__('Bir E-postayı Seçin'))
                ->description(__('Ek not ve ön izleme seçilen e-postaya göre gelir. E-postanın cümlelerini Sayfa Metinleri › E-postalar bölümünden düzenleyin.'))
                ->schema([
                    Grid::make(['default' => 1, 'lg' => 2])->schema([
                        Select::make('preview.mail')->label(__('E-posta'))->options($options)->searchable()->live()->selectablePlaceholder(false)->dehydrated(false),
                        Select::make('preview.locale')->label(__('Dil'))->options(fn (): array => collect(Locales::all())->mapWithKeys(fn (string $code): array => [$code => Fields::localeLabel($code)])->all())->live()->selectablePlaceholder(false)->dehydrated(false),
                    ]),
                    ...$this->noteFields(),
                ]),
            Section::make(__('Ön İzleme'))
                ->description(__('Ekrandaki değerlerle çizilir; kaydetmeden önce nasıl görüneceğini gösterir.'))
                ->schema([
                    Text::make(fn (Get $get): HtmlString => $this->previewFrame($this->form->getRawState())),
                ]),
        ];
    }

    /** One pair of note fields per e-mail; only the chosen e-mail's pair shows. @return list<mixed> */
    private function noteFields(): array
    {
        $fields = [];

        foreach (array_keys(MailCatalog::MAILS) as $template) {
            $fields[] = Grid::make(['default' => 1, 'lg' => 2])
                ->visible(fn (Get $get): bool => $get('preview.mail') === $template)
                ->schema([
                    Textarea::make(MailLayout::KEY.'.notes.'.$template.'.tr')->label(__('Ek Not (Türkçe)'))->rows(3)->maxLength(500)->live(onBlur: true)
                        ->helperText(__('Bu e-postanın gövdesinin altına, alt bilgiden önce eklenir.')),
                    ...array_map(
                        fn (string $locale): Textarea => Textarea::make(MailLayout::KEY.'.notes.'.$template.'.'.$locale)->label(__('Ek Not (:language)', ['language' => Fields::localeLabel($locale)]))->rows(3)->maxLength(500)->live(onBlur: true),
                        Locales::others(),
                    ),
                ]);
        }

        return $fields;
    }

    /**
     * The layout values of a form state, without empty ones.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function layoutState(array $state): array
    {
        $layout = (array) ($state[MailLayout::KEY] ?? []);
        $clean = ['button' => $layout['button'] ?? 'ink', 'align' => $layout['align'] ?? 'left'];

        foreach (Locales::known() as $locale) {
            if (filled($layout['note'][$locale] ?? null)) {
                $clean['note'][$locale] = trim((string) $layout['note'][$locale]);
            }
        }

        foreach ((array) ($layout['notes'] ?? []) as $template => $texts) {
            foreach (Locales::known() as $locale) {
                if (isset(MailCatalog::MAILS[$template]) && filled($texts[$locale] ?? null)) {
                    $clean['notes'][$template][$locale] = trim((string) $texts[$locale]);
                }
            }
        }

        return $clean;
    }

    protected function toSetting(string $key, mixed $state): mixed
    {
        $clean = $this->layoutState([MailLayout::KEY => $state]);

        return $clean === ['button' => 'ink', 'align' => 'left'] ? null : $clean;
    }

    protected function afterSave(): void
    {
        Setting::query()->where('key', self::DRAFT_KEY)->get()->each->delete();
    }

    /** The chosen e-mail drawn with the values on the screen. */
    private function renderMail(array $state): string
    {
        $template = (string) data_get($state, 'preview.mail');
        $locale = in_array(data_get($state, 'preview.locale'), Locales::all(), true) ? data_get($state, 'preview.locale') : Locales::DEFAULT;

        MailLayout::preview($this->layoutState($state));

        try {
            $mail = (new MailPreviewController)->mailable($template);
            $mail->locale($locale);

            return $mail->render();
        } finally {
            MailLayout::preview(null);
        }
    }

    private function previewFrame(array $state): HtmlString
    {
        try {
            $html = $this->renderMail($state);
        } catch (Throwable) {
            return new HtmlString('<p>'.e(__('Bu e-posta için örnek kayıt yok: ön izleme, mağazada ilgili bir kayıt (sipariş, iade, hediye kartı…) olunca çizilir.')).'</p>');
        }

        return new HtmlString('<iframe title="'.e(__('E-posta ön izlemesi')).'" sandbox="" style="width:100%;height:720px;border:1px solid #E1DED9;background:#F5F4F2" srcdoc="'.e($html).'"></iframe>');
    }

    private function sendTest(): void
    {
        $address = (string) Auth::user()?->email;

        try {
            $state = $this->form->getRawState();
            $html = $this->renderMail($state);
            $mail = (new MailPreviewController)->mailable((string) data_get($state, 'preview.mail'));
            $subject = $mail->subjectLine();
        } catch (Throwable) {
            Notification::make()->warning()->title(__('Deneme e-postası gönderilemedi'))->body(__('Bu e-posta için örnek kayıt yok.'))->send();

            return;
        }

        Mail::html($html, fn ($message) => $message->to($address)->subject('['.__('Deneme').'] '.$subject));

        Notification::make()->success()->title(__('Deneme e-postası gönderildi'))->body($address)->send();
    }
}
