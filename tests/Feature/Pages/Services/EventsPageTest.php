<?php

namespace Tests\Feature\Pages\Services;

use App\Http\Requests\Forms\EventsRequest;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;

/**
 * Weddings and events (events): packages, label styles, calendar and the
 * quote form (FormController::events).
 */
class EventsPageTest extends ServicesPageTestCase
{
    #[Test]
    public function the_page_shows_packages_labels_and_the_quote_form(): void
    {
        $response = $this->get('/dugun-ve-ozel-gunler/')->assertOk();

        $this->assertTitle($response, 'Düğün ve Özel Günler');
        $response
            ->assertSee('<a class="button" href="#ev-form">Teklif İste</a>', false)
            ->assertSee('id="ev-match"', false)
            ->assertSee("290,00\u{00A0}TL", false)
            ->assertSee('<figure class="label-preview" data-style="hand">', false)
            ->assertSee('Elif &amp; Can · 12.06.2027', false)
            ->assertSee('action="'.route('events.store').'"', false)
            ->assertSee('name="event_type"', false)
            ->assertSee('value="match" checked', false)
            ->assertDontSee('Teklif İsteğiniz Alındı');
    }

    #[Test]
    public function the_earliest_event_day_is_eight_weeks_ahead(): void
    {
        Carbon::setTestNow('2026-12-17 10:00');

        $this->assertSame('2027-02-11', EventsRequest::earliestDate());
        $this->get('/dugun-ve-ozel-gunler/')->assertOk()->assertSee('min="2027-02-11"', false);

        Carbon::setTestNow();
    }

    #[Test]
    public function after_sending_the_thanks_stand_above_the_form(): void
    {
        $this->withSession(['status' => 'Etkinlik ekibimiz iki iş günü içinde size dönüş yapacak.'])
            ->get('/dugun-ve-ozel-gunler/')
            ->assertOk()
            ->assertSee('Teklif İsteğiniz Alındı')
            ->assertSee('Etkinlik ekibimiz iki iş günü içinde size dönüş yapacak.');
    }

    #[Test]
    public function a_refused_request_keeps_the_answers_and_marks_the_title(): void
    {
        /* The error bag as the session keeps it (config/session.php › serialization: json). */
        $errors = ['default' => ['format' => ':message', 'messages' => ['quantity' => ['Adedi rakamla yazın.']]]];

        $response = $this->withSession(['errors' => $errors, '_old_input' => ['name' => 'Ada Yılmaz', 'quantity' => 'yüz', 'package' => 'diffuser']])
            ->get('/dugun-ve-ozel-gunler/')
            ->assertOk();

        $this->assertTitle($response, 'Hata: Düğün ve Özel Günler');
        $response->assertSee('value="Ada Yılmaz"', false)
            ->assertSee('<span class="field__message field__message--error" id="ev-qty-error">', false)
            ->assertSee('Adedi rakamla yazın.')
            ->assertSee('value="diffuser" checked', false)
            ->assertDontSee('error-summary', false);
    }

    #[Test]
    public function the_english_page_answers(): void
    {
        $response = $this->get('/en/weddings-and-events/')->assertOk();

        $this->assertTitle($response, 'Weddings and Special Days');
        $response->assertSee('Request a Quote')->assertSee('action="'.route('events.store').'"', false);
    }
}
