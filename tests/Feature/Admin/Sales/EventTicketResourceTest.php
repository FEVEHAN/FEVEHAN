<?php

namespace Tests\Feature\Admin\Sales;

use App\Events\EventTicketsIssued;
use App\Filament\Resources\EventTickets\EventTicketResource;
use App\Filament\Resources\EventTickets\Pages\ListEventTickets;
use App\Models\EventTicket;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\Feature\Admin\Sales\Concerns\ActsAsPanelUser;
use Tests\TestCase;

class EventTicketResourceTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_the_list_shows_the_tickets_and_their_state(): void
    {
        $this->actingAsAdmin();
        $valid = EventTicket::factory()->create(['code' => 'K7M2-9QX4']);
        $used = EventTicket::factory()->checkedIn()->create();
        $closed = EventTicket::factory()->closed()->create();

        $this->get(EventTicketResource::getUrl('index'))->assertOk()->assertSee('K7M2-9QX4');

        Livewire::test(ListEventTickets::class)
            ->assertCanSeeTableRecords([$valid, $used, $closed])
            ->searchTable('k7m2 9qx4')
            ->assertCanSeeTableRecords([$valid])
            ->assertCanNotSeeTableRecords([$used, $closed]);
    }

    public function test_the_door_check_admits_a_code_once(): void
    {
        $this->actingAsAdmin();
        $ticket = EventTicket::factory()->create();

        Livewire::test(ListEventTickets::class)
            ->callAction('checkIn', ['code' => $ticket->code])
            ->assertNotified()
            ->callAction('checkIn', ['code' => $ticket->code])
            ->assertNotified();

        $this->assertNotNull($ticket->fresh()->checked_in_at);
    }

    public function test_a_read_ticket_can_be_taken_back_and_a_seat_cancelled(): void
    {
        $this->actingAsAdmin();
        $ticket = EventTicket::factory()->checkedIn()->create();

        Livewire::test(ListEventTickets::class)
            ->callAction(TestAction::make('undoCheckIn')->table($ticket))
            ->callAction(TestAction::make('cancel')->table($ticket));

        $ticket->refresh();
        $this->assertNull($ticket->checked_in_at);
        $this->assertNotNull($ticket->cancelled_at);
    }

    public function test_the_tickets_can_be_e_mailed_again(): void
    {
        Event::fake([EventTicketsIssued::class]);
        $this->actingAsAdmin();
        $ticket = EventTicket::factory()->create();

        Livewire::test(ListEventTickets::class)
            ->callAction(TestAction::make('resend')->table($ticket))
            ->assertNotified();

        Event::assertDispatched(EventTicketsIssued::class, fn (EventTicketsIssued $event): bool => $event->resent && $event->ticketIds === [$ticket->id]);
    }
}
