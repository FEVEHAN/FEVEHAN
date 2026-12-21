<?php

namespace Tests\Feature\Mail;

use App\Enums\FormType;
use App\Mail\AssistantTranscript;
use App\Mail\CorporateQuoteReceived;
use App\Mail\MessageReceived;
use App\Models\AssistantConversation;
use App\Models\ContactRequest;
use App\Models\CorporateQuote;
use App\Models\FormSubmission;
use App\Support\Localization\Locales;

/**
 * Contact e-mails (75-emails.md › İletişim) against the design system,
 * Turkish and English.
 */
class ContactMailsTest extends MailTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
    }

    /**
     * The corporate form asks one budget per person; the design system's
     * sample shows a range. The rest of the e-mail is compared as drawn.
     */
    protected function design(string $template, string $locale, string $extension): string
    {
        return str_replace(
            ["1.000–1.500\u{00A0}TL", "TRY\u{00A0}1,000–1,500"],
            ["1.500\u{00A0}TL", "TRY\u{00A0}1,500"],
            parent::design($template, $locale, $extension),
        );
    }

    private function contactRequest(string $message): ContactRequest
    {
        return ContactRequest::factory()->create([
            'number' => 'TLP-2026-000184',
            'name' => 'Elif Demir',
            'email' => 'elif.demir@fevehan.com',
            'topic' => 'order',
            'message' => $message,
            'locale' => 'tr',
            'created_at' => '2026-12-16 15:10',
        ]);
    }

    public function test_message_received_matches_the_design_system(): void
    {
        $this->assertMatchesDesign(new MessageReceived($this->contactRequest('Siparişime hediye notu eklemeyi unuttum, ekleyebilir misiniz?')));

        ContactRequest::query()->delete();
        $this->assertMatchesDesign(new MessageReceived($this->contactRequest('I forgot to add a gift note to my order. Could you add one?')), 'en');
    }

    public function test_assistant_transcript_matches_the_design_system(): void
    {
        foreach (['tr', 'en'] as $locale) {
            $conversation = Locales::in($locale, fn (): AssistantConversation => AssistantConversation::query()->forceCreate([
                'token' => 'kayit-'.$locale,
                'locale' => $locale,
                'created_at' => '2026-12-16 16:08',
                'messages' => [
                    ['who' => 'assistant', 'at' => '2026-12-16T16:08:00+03:00', 'text' => __('Merhaba, ben yapay zekâ destekli alışveriş asistanıyım. Koku seçimi, yanma süresi ve bakım sorularınızı yanıtlayabilirim. Sipariş, iade ve ödeme için sizi bir temsilcimize bağlarım.')],
                    ['who' => 'customer', 'at' => '2026-12-16T16:09:00+03:00', 'text' => $locale === 'tr' ? 'Kuru Gül mum kaç saat yanar?' : 'How many hours does the Dried Rose candle burn?'],
                    ['who' => 'assistant', 'at' => '2026-12-16T16:10:00+03:00', 'text' => $locale === 'tr'
                        ? '220 g mum yaklaşık 45 saat yanar; ilk yakışta yüzeyin tamamı eriyene kadar bekleyin.'
                        : 'The 220 g candle burns for about 45 hours; on the first burn, wait until the whole surface has melted.'],
                ],
            ]));

            $this->assertMatchesDesign(new AssistantTranscript($conversation, 'elif.demir@fevehan.com'), $locale);
        }
    }

    public function test_message_received_answers_a_form_without_a_number(): void
    {
        $submission = FormSubmission::factory()->create([
            'type' => FormType::Wholesale,
            'name' => 'Deniz Ak',
            'email' => 'deniz@fevehan.com',
            'data' => ['message' => 'Toptan fiyat listesi rica ediyorum.'],
            'locale' => 'tr',
        ]);
        $mail = new MessageReceived($submission);

        $mail->assertTo('deniz@fevehan.com');
        $mail->assertHasSubject('Mesajınızı Aldık');
        $mail->assertSeeInHtml('Toptan Satış');
        $mail->assertSeeInHtml('“Toptan fiyat listesi rica ediyorum.”');
        $mail->assertDontSeeInHtml('Talep Numarası');
    }

    public function test_corporate_quote_received_matches_the_design_system(): void
    {
        $quote = CorporateQuote::factory()->create([
            'number' => 'KRM-2026-000012',
            'company' => 'Örnek Yazılım AŞ',
            'name' => 'Can Yıldız',
            'email' => 'can@ornekyazilim.com',
            'quantity' => 120,
            'budget_per_person' => 150000,
            'delivery_date' => '2027-01-05',
            'locale' => 'tr',
        ]);

        $this->assertMatchesDesign(new CorporateQuoteReceived($quote));
        $this->assertMatchesDesign(new CorporateQuoteReceived($quote->fresh()), 'en');
    }
}
