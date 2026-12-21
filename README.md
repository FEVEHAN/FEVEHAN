# FEVEHAN

Oda kokusu, mum ve tütsü mağazası: Türkçe ve İngilizce vitrin, 72 işlem ve bilgilendirme e-postası, Filament yönetim paneli.

## Yığın

- Laravel 13, PHP 8.5, Livewire 4, Filament 5 (panel `/admin`)
- Laravel Scout (veritabanı sürücüsü), kuyruk ve oturum veritabanında
- Vite; mağaza CSS’i design system’den gelir, Tailwind yalnız panelde
- PHPUnit; Laravel Boost geliştirmede

## Kurulum

```bash
composer run setup          # bağımlılıklar, .env, anahtar, göç, varlık derlemesi
php artisan db:seed         # katalog, içerik, ayarlar ve örnek müşteri
php artisan storage:link
php artisan scout:import "App\Models\Product"
```

Ücretli Filament paketleri (Sharp Theme, Compact Theme, Blueprint) için kimlik bilgisi depoya yazılmaz. Global Composer ayarında, `.gitignore`’daki `auth.json`’da ya da canlıda `COMPOSER_AUTH` ortam değişkeninde durur.

## Yerelde çalıştırma

Adres her zaman `http://127.0.0.1:9988`’dir (`APP_URL`, `SERVER_HOST`, `SERVER_PORT`).

```bash
composer run dev            # sunucu (9988), kuyruk, günlük ve Vite birlikte
```

Ya da ayrı ayrı:

```bash
php artisan serve --host=127.0.0.1 --port=9988
php artisan queue:work
php artisan schedule:work
```

Örnek hesaplar (yalnız yerel tohum verisi; müşterinin şifresi `password`):

- Müşteri: `elif.demir@fevehan.com`
- Yönetici: `info@fevehan.com` → `/admin` (şifre yerelde ayrıca saklanır)

Yerelde e-posta önizlemesi: `/_mail` (her şablon, iki dil, HTML ve düz metin).

## Test

```bash
php artisan test --compact
vendor/bin/pint --dirty
```

## Yapı

- `app/Domain/*`: iş kuralları (sepet, sipariş, iade, puan, içerik, bildirim)
- `app/Events`, `app/Listeners`: alan olayları ve e-postalar. Her gönderim `Notifier` üzerinden geçer ve `notification_log` tek `event_key` ile kaydeder.
- `routes/storefront/*`: mağaza rotaları. Her rota iki dilde (`lp('tr-yol', 'en-path')`) ve türüyle (`->kind()`) tanımlanır; önbellek başlığı türden gelir.
- `resources/views/pages`, `resources/views/components`: design system’in Blade karşılıkları
- `lang/en.json`: anahtar Türkçe metnin kendisi, değer İngilizcesi. İki anlamlı sözcükler `__ctx()` ile ayrılır.
- `config/shop.php`, `config/loyalty.php`, `config/payments.php`, `config/automations.php`: varsayılanlar. Panel ayarları bunların üstüne yazılır.

Tasarım ve iş kararları depo dışındaki `docs/` ve `design-system/` klasörlerindedir.
