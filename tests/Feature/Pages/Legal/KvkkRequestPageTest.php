<?php

namespace Tests\Feature\Pages\Legal;

use App\Models\Page;

/**
 * The KVKK application form (pages_legal.py › kvkk_request): the page in
 * both languages, the fields FormController::kvkk receives, the other ways
 * to apply, and what the page shows after a post.
 */
class KvkkRequestPageTest extends LegalPageTestCase
{
    public function test_the_form_page_renders_in_turkish(): void
    {
        $response = $this->get('/kvkk-basvuru-formu/');

        $response->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, public')
            ->assertSee('<h1 class="title-lg">KVKK Başvuru Formu</h1>', false)
            ->assertSee('<meta name="description" content="KVKK 11. madde kapsamındaki haklarınız için başvuru formu; 30 gün içinde ücretsiz yanıt.">', false)
            ->assertSee('<form class="form" action="'.route('kvkk-request.store').'" method="post" enctype="multipart/form-data" data-submit-once>', false)
            ->assertSee('name="_token"', false)
            ->assertSee('<legend class="fieldset__legend fieldset__legend--title">1. Kimlik ve İletişim</legend>', false)
            ->assertSee('"@type": "BreadcrumbList"', false)
            ->assertDontSee('data-toc', false);

        foreach (['name="name"', 'name="national_id"', 'name="email"', 'name="phone_country"', 'name="phone"', 'name="address"', 'name="relation"', 'name="requests[]" value="learn"', 'name="requests[]" value="damages"', 'name="details"', 'name="attachments[]"', 'name="reply_by" value="email" checked', 'name="reply_by" value="post"', 'name="declaration" required'] as $field) {
            $response->assertSee($field, false);
        }

        $response->assertSee('pattern="[0-9]{11}" data-validate="national-id"', false)
            ->assertSee('<span class="field__counter" id="kv-details-counter">0 / 3000</span>', false)
            ->assertSee('Islak imzalı dilekçeyle Moda Cad. No.: 1, Kadıköy / İstanbul adresine, güvenli elektronik imzalı e-postayla ya da KEP ile:')
            ->assertSee('data-copy="'.config('shop.company.kep').'" aria-label="KEP adresi kopyala"', false)
            ->assertSee('<a href="'.route('privacy').'">KVKK Aydınlatma Metni</a>', false);

        $this->assertTitle($response, 'KVKK Başvuru Formu');
    }

    public function test_the_form_page_renders_in_english(): void
    {
        $response = $this->get('/en/data-request-form/');

        $response->assertOk()
            ->assertSee('<h1 class="title-lg">KVKK Application Form</h1>', false)
            ->assertSee('<link rel="canonical" href="'.shop_url('/en/data-request-form/').'">', false)
            ->assertSee('Ask for your data to be corrected if it has been processed incompletely or incorrectly')
            ->assertSee('How Does Your Request Progress?');

        $this->assertTitle($response, 'KVKK Application Form');
    }

    public function test_the_page_keeps_its_text_when_the_record_is_missing(): void
    {
        Page::query()->where('key', 'kvkk-request')->delete();

        $this->get('/kvkk-basvuru-formu/')
            ->assertOk()
            ->assertSee('<h1 class="title-lg">KVKK Başvuru Formu</h1>', false)
            ->assertSee('Başvurunuzu en geç 30 gün içinde, ücretsiz yanıtlarız');
    }

    public function test_after_a_post_the_page_shows_the_status_and_is_personal(): void
    {
        $this->withSession(['status' => 'Başvurunuzu aldık. Kanun gereği en geç 30 gün içinde ücretsiz yanıt vereceğiz.'])
            ->get('/kvkk-basvuru-formu/')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('<div class="alert alert--success" role="status">', false)
            ->assertSee('Başvurunuzu aldık. Kanun gereği en geç 30 gün içinde ücretsiz yanıt vereceğiz.');
    }

    public function test_errors_appear_under_their_fields_and_the_choices(): void
    {
        /* The error bag as the session keeps it (config/session.php › serialization: json). */
        $errors = ['default' => ['format' => ':message', 'messages' => [
            'national_id' => ['T.C. kimlik numarası geçerli değil.'],
            'requests' => ['En az bir talep seçin.'],
            'declaration' => ['Beyanı onaylayın.'],
            'form' => ['Ek belge yüklenemedi.'],
        ]]];

        $this->withSession(['errors' => $errors, '_old_input' => ['name' => 'Elif Demir', 'requests' => ['delete'], 'reply_by' => 'post']])
            ->get('/kvkk-basvuru-formu/')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('<h2 class="error-summary__title" id="error-summary-title">', false)
            ->assertSee('Ek belge yüklenemedi.')
            ->assertSee('<span class="field__message field__message--error" id="kv-tckn-error">', false)
            ->assertSee('T.C. kimlik numarası geçerli değil.')
            ->assertSee('<span class="field__message field__message--error" id="kv-requests-error">', false)
            ->assertSee('En az bir talep seçin.')
            ->assertSee('aria-invalid="true" aria-describedby="kv-declaration-error"', false)
            ->assertSee('Beyanı onaylayın.')
            ->assertSee('value="Elif Demir"', false)
            ->assertSee('name="requests[]" value="delete" checked', false)
            ->assertSee('name="reply_by" value="post" checked', false)
            ->assertDontSee('name="reply_by" value="email" checked', false);
    }
}
