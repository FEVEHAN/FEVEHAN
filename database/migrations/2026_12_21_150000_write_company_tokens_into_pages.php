<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The legal pages seeded before the company tokens carried their own copy of
 * the company's details, so Ayarlar › Şirket Bilgileri did not reach them.
 * Each placeholder detail becomes its token (App\Domain\Content\CompanyTokens);
 * a detail written differently in the panel is left as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('pages')->whereNotNull('body')->get(['id', 'key', 'body']) as $page) {
            $body = json_decode((string) $page->body, true);

            if (! is_array($body)) {
                continue;
            }

            $email = match ($page->key) {
                'product-safety' => '[[company.recall]]',
                'accessibility-statement' => '[[company.accessibility]]',
                default => '[[company.email]]',
            };

            $filled = array_map(fn (mixed $html): mixed => is_string($html) ? strtr($html, [
                'tel:+908500000000' => 'tel:[[company.phone_e164]]',
                '0850 000 00 00' => '[[company.phone]]',
                "0850\u{00A0}000\u{00A0}00\u{00A0}00" => '[[company.phone_nbsp]]',
                'info@fevehan.com' => $email,
                'fevehan@hs01.kep.tr' => '[[company.kep]]',
                'Örnek Ticaret AŞ' => '[[company.legal]]',
                'FEVEHAN AŞ' => '[[company.legal]]',
                'Moda Cad. No.: 1, Kadıköy / İstanbul' => '[[company.address]]',
                'Kadıköy Vergi Dairesi 0000000000' => '[[company.tax]]',
                'Kadıköy Tax Office 0000000000' => '[[company.tax]]',
                'İstanbul Ticaret Sicili Müdürlüğü, sicil numarası 000000' => '[[company.registry]]',
                'Istanbul Trade Registry Office, registration number 000000' => '[[company.registry]]',
                "1.000.000,00\u{00A0}TL (tamamı ödenmiş)" => '[[company.capital]]',
                "TRY\u{00A0}1,000,000.00 (fully paid in)" => '[[company.capital]]',
                '1.000.000,00 TL (tamamı ödenmiş)' => '[[company.capital]]',
                'TRY 1,000,000.00 (fully paid in)' => '[[company.capital]]',
                'Yönetim kurulu başkanı: Ad Soyad' => '[[company.board]]',
                'Chair of the board: Name Surname' => '[[company.board]]',
                'ETBİS kayıt no. 0000000000000000' => '[[company.etbis]]',
                'ETBİS registration no. 0000000000000000' => '[[company.etbis]]',
                '0000000000000000' => '[[company.mersis]]',
            ]) : $html, $body);

            if ($filled !== $body) {
                DB::table('pages')->where('id', $page->id)->update(['body' => json_encode($filled, JSON_THROW_ON_ERROR)]);
            }
        }
    }

    public function down(): void
    {
        /* The tokens stay: the page shows the same text either way. */
    }
};
