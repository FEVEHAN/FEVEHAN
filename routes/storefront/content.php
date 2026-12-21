<?php

/*
| Content, help, company, services and legal pages, and the blog.
| Registered once per language (routes/web.php).
*/

use App\Http\Controllers\Content\BlogController;
use App\Http\Controllers\Content\ContactController;
use App\Http\Controllers\Content\FormController;
use App\Http\Controllers\Content\LegalController;
use App\Http\Controllers\Content\PageController;
use Illuminate\Support\Facades\Route;

/* Blog: posts, topics and authors share /blog/<slug>/; tags one level under. */
Route::get(lp('blog', 'blog'), [BlogController::class, 'index'])->name('journal')->kind('public');
Route::get(lp('blog/{slug}', 'blog/{slug}'), [BlogController::class, 'show'])->name('blog')->kind('public');

/* Content, help and company pages: one view each (resources/views/pages/content/). */
$pages = [
    'about' => ['hakkimizda', 'about'],
    'ingredients' => ['malzemeler-ve-guvenlik', 'ingredients-and-safety'],
    'sustainability' => ['surdurulebilirlik', 'sustainability'],
    'press' => ['basin', 'press'],
    'careers' => ['kariyer', 'careers'],
    'care-hub' => ['bakim-rehberi', 'care-guide'],
    'installments' => ['taksit-secenekleri', 'instalments'],
    'services' => ['hizmetlerimiz', 'services'],
    'engraving' => ['kisiye-ozel-etiket', 'personal-label'],
    'refill-program' => ['dolum-programi', 'refill-programme'],
    'selection-guide' => ['koku-secim-rehberi', 'scent-guide'],
    'discovery-program' => ['once-deneyin', 'try-first'],
    'box-builder' => ['kendi-setinizi-olusturun', 'build-your-set'],
    'loyalty-program' => ['puan-programi', 'points-programme'],
    'events' => ['dugun-ve-ozel-gunler', 'weddings-and-events'],
    'wholesale' => ['toptan-satis', 'wholesale'],
    'space-scenting' => ['mekan-kokulandirma', 'space-scenting'],
    'recalls' => ['guvenlik-duyurulari', 'safety-notices'],
    'stockists' => ['satis-noktalari', 'stockists'],
    'status' => ['sistem-durumu', 'status'],
    'early-access' => ['erken-erisim', 'early-access'],
    'help' => ['yardim', 'help'],
    'agreements' => ['sozlesmelerimiz', 'our-agreements'],
    'policies' => ['politikalarimiz', 'our-policies'],
    'faq' => ['sikca-sorulanlar', 'faq'],
    'shipping-returns' => ['kargo-ve-iade', 'shipping-and-returns'],
    'gift-wrapping' => ['hediye-paketleme', 'gift-wrapping'],
    'sitemap' => ['site-haritasi', 'sitemap'],
];

foreach ($pages as $name => [$turkish, $english]) {
    Route::get(lp($turkish, $english), PageController::class)->name($name)->defaults('page', $name)->kind('public');
}

Route::get(lp('iletisim', 'contact'), [ContactController::class, 'show'])->name('contact')->kind('public');
Route::post(lp('iletisim', 'contact'), [ContactController::class, 'store'])->middleware('throttle:contact')->name('contact.store');
Route::get(lp('asistan', 'assistant'), [ContactController::class, 'assistant'])->name('assistant')->kind('private');
Route::post(lp('asistan', 'assistant'), [ContactController::class, 'ask'])->middleware('throttle:forms')->name('assistant.ask');

/* Forms on content pages: wholesale, events, space scenting, early access, build your set. */
Route::post(lp('toptan-satis', 'wholesale'), [FormController::class, 'wholesale'])->middleware('throttle:forms')->name('wholesale.store');
Route::post(lp('dugun-ve-ozel-gunler', 'weddings-and-events'), [FormController::class, 'events'])->middleware('throttle:forms')->name('events.store');
Route::post(lp('mekan-kokulandirma', 'space-scenting'), [FormController::class, 'spaceScenting'])->middleware('throttle:forms')->name('space-scenting.store');
Route::post(lp('erken-erisim', 'early-access'), [FormController::class, 'earlyAccess'])->middleware('throttle:forms')->name('early-access.store');
Route::post(lp('kendi-setinizi-olusturun', 'build-your-set'), [FormController::class, 'boxBuilder'])->name('box-builder.store');
Route::post(lp('kariyer', 'careers'), [FormController::class, 'careers'])->middleware('throttle:forms')->name('careers.store');

/* Legal pages: root namespace, no /yasal/ prefix (decision 0058). */
$legal = [
    'legal' => ['mesafeli-satis-sozlesmesi', 'distance-sales-agreement'],
    'pre-information' => ['on-bilgilendirme-formu', 'pre-information-form'],
    'membership-agreement' => ['uyelik-sozlesmesi', 'membership-agreement'],
    'terms' => ['kullanim-kosullari', 'terms-of-use'],
    'privacy-policy' => ['gizlilik-politikasi', 'privacy-policy'],
    'privacy' => ['kvkk-aydinlatma-metni', 'privacy-notice'],
    'kvkk-request' => ['kvkk-basvuru-formu', 'data-request-form'],
    'cookie-policy' => ['cerez-politikasi', 'cookie-policy'],
    'cookie-preferences' => ['cerez-tercihleri', 'cookie-preferences'],
    'marketing-consent' => ['ticari-ileti-izni', 'marketing-consent'],
    'campaign-terms' => ['kampanya-kosullari', 'promotion-terms'],
    'gift-card-terms' => ['hediye-karti-kosullari', 'gift-card-terms'],
    'giveaway-terms' => ['cekilis-kosullari', 'giveaway-terms'],
    'review-rules' => ['yorum-kurallari', 'review-guidelines'],
    'information-society' => ['bilgi-toplumu-hizmetleri', 'company-information'],
    'accessibility-statement' => ['erisilebilirlik-beyani', 'accessibility-statement'],
    'candidate-privacy' => ['aday-aydinlatma-metni', 'candidate-privacy-notice'],
    'product-safety' => ['urun-guvenligi', 'product-safety'],
];

foreach ($legal as $name => [$turkish, $english]) {
    Route::get(lp($turkish, $english), LegalController::class)->name($name)->defaults('page', $name)->kind('public');
}

Route::post(lp('kvkk-basvuru-formu', 'data-request-form'), [FormController::class, 'kvkk'])->middleware('throttle:forms')->name('kvkk-request.store');
