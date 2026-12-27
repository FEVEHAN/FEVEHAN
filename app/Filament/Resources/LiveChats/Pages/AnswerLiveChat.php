<?php

namespace App\Filament\Resources\LiveChats\Pages;

use App\Domain\Assistant\LiveSupport;
use App\Enums\ConversationState;
use App\Filament\Resources\ContactRequests\ContactRequestResource;
use App\Filament\Resources\ContactRequests\Support\InboxLinks;
use App\Filament\Resources\LiveChats\LiveChatResource;
use App\Models\AssistantConversation;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Locked;

/**
 * One live conversation: the thread (asked again every four seconds), the
 * reply field, “Görüşmeyi Üstlen”, “Görüşmeyi Devral” (from a colleague
 * who cannot go on) and “Görüşmeyi Bitir”. A conversation the customer
 * deletes meanwhile leads back to the list.
 */
class AnswerLiveChat extends Page
{
    protected static string $resource = LiveChatResource::class;

    protected string $view = 'filament.pages.live-chat';

    /** The conversation's token; the row is read again on every request, because the customer may delete it. */
    #[Locked]
    public string $token = '';

    public string $text = '';

    private ?AssistantConversation $conversation = null;

    public function mount(string $record): void
    {
        abort_unless(LiveChatResource::allows('view'), 403);

        $this->token = $record;
        $this->conversation = $this->find();

        abort_if($this->conversation === null, 404);
    }

    public function hydrate(): void
    {
        $this->conversation = $this->find();
    }

    public function getTitle(): string|Htmlable
    {
        return $this->conversation()->user?->full_name ?? __('Canlı Görüşme');
    }

    public function getSubheading(): string|Htmlable|null
    {
        $conversation = $this->conversation();

        return collect([$conversation->state->label(), $conversation->contactRequest?->number, $conversation->user?->email])->filter()->implode(' · ');
    }

    /** The conversation; an empty closed one when it was deleted meanwhile. */
    public function conversation(): AssistantConversation
    {
        return $this->conversation ??= new AssistantConversation(['state' => ConversationState::Closed, 'messages' => []]);
    }

    /** The polled refresh. */
    public function refresh(): void
    {
        $this->authorizeStaff();

        if ($this->conversation()->exists) {
            return;
        }

        Notification::make()->warning()->title(__('Müşteri bu konuşmayı sildi.'))->send();
        $this->redirect(LiveChatResource::getUrl('index'));
    }

    public function updatedText(): void
    {
        $this->authorizeStaff();

        if (trim($this->text) !== '') {
            app(LiveSupport::class)->typing($this->conversation(), $this->agent());
        }
    }

    public function send(): void
    {
        $this->authorizeStaff();
        $this->validate(['text' => ['required', 'string', 'max:2000']], attributes: ['text' => __('Yanıt')]);

        if (! $this->canReply() || ! app(LiveSupport::class)->reply($this->conversation(), $this->agent(), $this->text)) {
            Notification::make()->warning()->title(__('Bu görüşme bitti ya da başka bir temsilcide.'))->send();

            return;
        }

        $this->text = '';
    }

    /** Whether the signed-in agent may write now. */
    public function canReply(): bool
    {
        $conversation = $this->conversation();

        return $conversation->state === ConversationState::Queued
            || ($conversation->state === ConversationState::Agent && $conversation->agent_id === $this->agent()->id);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('take')
                ->label(__('Görüşmeyi Üstlen'))
                ->visible(fn (): bool => $this->conversation()->state === ConversationState::Queued)
                ->action(function (): void {
                    $this->authorizeStaff();

                    if (! app(LiveSupport::class)->take($this->conversation(), $this->agent())) {
                        Notification::make()->warning()->title(__('Bu görüşme bitti ya da başka bir temsilcide.'))->send();
                    }
                }),
            Action::make('takeOver')
                ->label(__('Görüşmeyi Devral'))
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription(fn (): string => __('Görüşme şu an :name üzerinde. Devralırsanız müşteriyi siz yanıtlarsınız.', ['name' => $this->conversation()->agent->full_name ?? __('başka bir temsilci')]))
                ->visible(fn (): bool => $this->conversation()->state === ConversationState::Agent && ! $this->canReply())
                ->action(function (): void {
                    $this->authorizeStaff();

                    if (! app(LiveSupport::class)->takeOver($this->conversation(), $this->agent())) {
                        Notification::make()->warning()->title(__('Bu görüşme bitti ya da başka bir temsilcide.'))->send();
                    }
                }),
            Action::make('close')
                ->label(__('Görüşmeyi Bitir'))
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription(__('Yanıt yazdıysanız döküm müşteriye e-postayla gider ve talep yanıtlandı sayılır; yazmadıysanız talep açık kalır.'))
                ->visible(fn (): bool => $this->conversation()->state === ConversationState::Agent && $this->canReply())
                ->action(function (): void {
                    $this->authorizeStaff();
                    app(LiveSupport::class)->close($this->conversation());
                    Notification::make()->success()->title(__('Görüşme bitti.'))->send();
                }),
            Action::make('request')
                ->label(__('Talebi Aç'))
                ->color('gray')
                ->visible(fn (): bool => $this->conversation()->contactRequest !== null)
                ->url(fn (): string => ContactRequestResource::getUrl('view', ['record' => $this->conversation()->contactRequest])),
            Action::make('customer')
                ->label(__('Müşteriyi Aç'))
                ->color('gray')
                ->visible(fn (): bool => $this->conversation()->user !== null)
                ->url(fn (): ?string => InboxLinks::customer($this->conversation()->user)),
        ];
    }

    private function find(): ?AssistantConversation
    {
        return LiveChatResource::getEloquentQuery()->where('token', $this->token)->first();
    }

    private function authorizeStaff(): void
    {
        abort_unless(LiveChatResource::allows('view'), 403);
    }

    private function agent(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
