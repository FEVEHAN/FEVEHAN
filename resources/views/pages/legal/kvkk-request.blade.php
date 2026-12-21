@php
    /*
     * KVKK application form (pages_legal.py › kvkk_request; KVKK art. 11 and
     * 13; decision 0093): numbered cards (who you are, what you ask, how the
     * answer reaches you), the declaration and one button; beside it how the
     * application proceeds and the other ways to apply (signed letter, secure
     * e-signature, KEP). Posted to FormController::kvkk (route
     * kvkk-request.store) as multipart: name, national_id, email,
     * phone_country, phone, address, relation, requests[], details,
     * attachments[], reply_by, declaration.
     *
     * After the post the page shows the flashed status, an error that
     * belongs to no field (key "form") on top, and each field's own error
     * under it; the choices and the declaration have theirs under the group.
     *
     * $page: the Page "kvkk-request" (title, description, lead), the
     * template's text when there is none.
     */
    $title = $page?->title ?: __('KVKK Başvuru Formu');
    $lead = $page?->lead ?: __('Kişisel verilerinizle ilgili haklarınızı kullanmak için bu formu doldurun. Başvurunuzu en geç 30 gün içinde, ücretsiz yanıtlarız; yanıt ek bir maliyet gerektirirse Kurulun belirlediği tarife uygulanır.');
    $description = $page?->description ?: __('KVKK 11. madde kapsamındaki haklarınız için başvuru formu; 30 gün içinde ücretsiz yanıt.');
    $crumbs = [[__('Ana Sayfa'), route('home')], \App\Domain\Content\LegalSchema::crumb('kvkk-request'), [$title, null]];
    $company = config('shop.company');
    $relations = [
        'customer' => __('Müşteri'),
        'visitor' => __('Site Ziyaretçisi'),
        'applicant' => __('Çalışan Adayı'),
        'supplier' => __('Tedarikçi'),
        'other' => __('Diğer'),
    ];
    /* KVKK art. 11: the rights, in the law's order. */
    $rights = [
        'learn' => __('Kişisel verilerimin işlenip işlenmediğini öğrenmek'),
        'info' => __('İşleniyorsa buna ilişkin bilgi istemek'),
        'purpose' => __('İşleme amacını ve amacına uygun kullanılıp kullanılmadığını öğrenmek'),
        'recipients' => __('Aktarıldığı üçüncü kişileri öğrenmek'),
        'correct' => __('Eksik ya da yanlış işlenmişse düzeltilmesini istemek'),
        'delete' => __('Silinmesini ya da yok edilmesini istemek'),
        'notify' => __('Düzeltme ve silmenin aktarılan kişilere bildirilmesini istemek'),
        'object' => __('Otomatik analiz sonucu aleyhime bir sonuca itiraz etmek'),
        'damages' => __('Kanuna aykırı işleme nedeniyle zararın giderilmesini istemek'),
    ];
    $steps = [
        [__('Başvurunuz Alınır'), __('Kayıt numaranız e-postanıza hemen gelir.')],
        [__('Kimliğiniz Doğrulanır'), __('Gerekirse sizden ek belge isteriz; başka birinin verisini korumak için.')],
        [__('En Geç 30 Günde Yanıt'), __('Ücretsizdir; seçtiğiniz yolla, e-postayla ya da postayla.')],
    ];
    $requestsError = $errors->first('requests') ?: $errors->first('requests.*');
    $declarationError = $errors->first('declaration');
@endphp
<x-layouts.store :title="$title" :description="$description" current="explore">
<x-slot:head><x-json-ld :data="\App\Domain\Content\LegalSchema::for('kvkk-request', $title, $description, $page)" /></x-slot:head>
<x-page-header :title="$title" :description="$lead" :crumbs="$crumbs" />
<div class="container">
  <div class="split split--wide-aside">
    <form class="form" action="{{ route('kvkk-request.store') }}" method="post" enctype="multipart/form-data" data-submit-once>
      @csrf
@if (session('status'))
      <x-alert kind="success" role="status">{{ session('status') }}</x-alert>
@endif
      <x-error-summary :title="__('Başvurunuz Gönderilemedi')" :errors="$errors->get('form')" />
      <div class="card"><fieldset class="fieldset"><legend class="fieldset__legend fieldset__legend--title">{{ __('1. Kimlik ve İletişim') }}</legend><div class="stack stack--md">
        <div class="form-row">
          <x-field :label="__('Ad Soyad')" name="name" id="kv-name" autocomplete="name" required />
          <x-field :label="__('T.C. Kimlik Numarası')" name="national_id" id="kv-tckn" inputmode="numeric" required maxlength="11" pattern="[0-9]{11}" data-validate="national-id" :tip="__('Yabancı uyruklu iseniz pasaport numaranızı yazın.')" />
        </div>
        <div class="form-row">
          <x-field :label="__('E-posta')" name="email" id="kv-email" type="email" autocomplete="email" required />
          <x-field :label="__('Telefon')" name="phone" id="kv-phone" optional><x-phone-input id="kv-phone" /></x-field>
        </div>
        <x-field :label="__('Tebligat Adresi')" name="address" id="kv-address"><x-textarea id="kv-address" name="address" rows="2" autocomplete="street-address" required /></x-field>
        <x-field :label="__('Bizimle İlişkiniz')" name="relation" id="kv-relation"><x-select id="kv-relation" name="relation" :options="$relations" :placeholder="__('Seçin')" required /></x-field>
      </div></fieldset></div>
      <div class="card"><fieldset class="fieldset"><legend class="fieldset__legend fieldset__legend--title">{{ __('2. Talebiniz') }}</legend><div class="stack stack--md">
        <div class="choice-list">@foreach ($rights as $value => $label)<x-choice :label="$label" name="requests[]" :value="$value" />@endforeach</div>
@if ($requestsError)
        <span class="field__message field__message--error" id="kv-requests-error"><x-icon name="alert" />{{ $requestsError }}</span>
@endif
        <x-field :label="__('Açıklama')" name="details" id="kv-details" counter="0 / 3000"><x-textarea id="kv-details" name="details" rows="5" maxlength="3000" :placeholder="__('Talebinizi, ilgili sipariş ya da hesap bilgisiyle birlikte yazın.')" required /></x-field>
        <x-field :label="__('Ek Belge')" name="attachments[]" id="kv-file" optional :hint="__('Kimliğinizi doğrulamak için istenirse. PDF ya da fotoğraf, en çok 10 MB.')"><x-file-input id="kv-file" name="attachments[]" accept="image/*,application/pdf" hint :text="__('Belge seçin')" /></x-field>
      </div></fieldset></div>
      <div class="card"><fieldset class="fieldset"><legend class="fieldset__legend fieldset__legend--title">{{ __('3. Yanıtı Nasıl Alacaksınız?') }}</legend><div class="option-card-list"><x-option-card name="reply_by" value="email" :title="__('E-postayla')" :meta="__('Yazdığınız e-posta adresine')" icon="mail" checked /><x-option-card name="reply_by" value="post" :title="__('Posta ile')" :meta="__('Tebligat adresinize, iadeli taahhütlü')" icon="map-pin" /></div></fieldset></div>
      <x-choice :label="__('Verdiğim bilgilerin doğru olduğunu ve başvurunun bana ait olduğunu beyan ederim.')" name="declaration" required :aria-invalid="$declarationError ? 'true' : null" :aria-describedby="$declarationError ? 'kv-declaration-error' : null" />
@if ($declarationError)
      <span class="field__message field__message--error" id="kv-declaration-error"><x-icon name="alert" />{{ $declarationError }}</span>
@endif
      <div class="form-actions"><x-button variant="primary" type="submit">{{ __('Başvuruyu Gönder') }}</x-button></div>
    </form>
    <aside class="stack stack--lg split__sticky" aria-label="{{ __('Başvuru hakkında') }}">
      <section class="card stack stack--md" aria-labelledby="kv-how"><h2 class="title-sm" id="kv-how">{{ __('Başvurunuz Nasıl İlerler?') }}</h2><ol class="care-list" role="list">@foreach ($steps as [$stepTitle, $stepText])<li class="care-list__item"><div><p class="text-semibold">{{ $stepTitle }}</p><p class="text-sm text-secondary">{{ $stepText }}</p></div></li>@endforeach</ol></section>
      <section class="stack stack--sm" aria-labelledby="kv-other"><h2 class="title-sm" id="kv-other">{{ __('Başka Yollarla Başvuru') }}</h2><p class="text-sm text-secondary">{{ __('Islak imzalı dilekçeyle :address adresine, güvenli elektronik imzalı e-postayla ya da KEP ile:', ['address' => $company['address']]) }}</p><x-copy-field :value="$company['kep']" :label="__('KEP adresi')" /></section>
      <p class="text-sm text-secondary">{{ tagged(__('Başvurunuzdaki kişisel veriler yalnızca başvurunuzu yanıtlamak için işlenir. <0>KVKK Aydınlatma Metni</0>'), ['<a href="'.e(route('privacy')).'">']) }}</p>
    </aside>
  </div>
</div>
</x-layouts.store>
