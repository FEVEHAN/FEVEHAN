<?php

namespace App\Filament\Resources\KvkkRequests\Support;

use App\Models\KvkkRequest;

/**
 * The KVKK application's codes as the form names them
 * (resources/views/pages/legal/kvkk-request.blade.php): the applicant's
 * relation to the company and the rights of KVKK art. 11, in the law's order.
 */
final class KvkkLabels
{
    public const RELATIONS = [
        'customer' => 'Müşteri',
        'visitor' => 'Site Ziyaretçisi',
        'applicant' => 'Çalışan Adayı',
        'supplier' => 'Tedarikçi',
        'other' => 'Diğer',
    ];

    public const RIGHTS = [
        'learn' => 'Kişisel verilerimin işlenip işlenmediğini öğrenmek',
        'info' => 'İşleniyorsa buna ilişkin bilgi istemek',
        'purpose' => 'İşleme amacını ve amacına uygun kullanılıp kullanılmadığını öğrenmek',
        'recipients' => 'Aktarıldığı üçüncü kişileri öğrenmek',
        'correct' => 'Eksik ya da yanlış işlenmişse düzeltilmesini istemek',
        'delete' => 'Silinmesini ya da yok edilmesini istemek',
        'notify' => 'Düzeltme ve silmenin aktarılan kişilere bildirilmesini istemek',
        'object' => 'Otomatik analiz sonucu aleyhime bir sonuca itiraz etmek',
        'damages' => 'Kanuna aykırı işleme nedeniyle zararın giderilmesini istemek',
    ];

    /** Short names of the rights for the table. */
    public const RIGHTS_SHORT = [
        'learn' => 'Öğrenme',
        'info' => 'Bilgi',
        'purpose' => 'Amaç',
        'recipients' => 'Aktarım',
        'correct' => 'Düzeltme',
        'delete' => 'Silme',
        'notify' => 'Bildirim',
        'object' => 'İtiraz',
        'damages' => 'Tazminat',
    ];

    public const REPLY_BY = [
        'email' => 'E-posta',
        'post' => 'Posta',
    ];

    public static function relation(?string $code): ?string
    {
        return isset(self::RELATIONS[$code]) ? __(self::RELATIONS[$code]) : $code;
    }

    public static function replyBy(?string $code): ?string
    {
        return isset(self::REPLY_BY[$code]) ? __(self::REPLY_BY[$code]) : $code;
    }

    /** @return list<string> */
    public static function rights(KvkkRequest $request, bool $short = false): array
    {
        $names = $short ? self::RIGHTS_SHORT : self::RIGHTS;

        return array_values(array_map(
            fn (string $code): string => isset($names[$code]) ? __($names[$code]) : $code,
            array_filter((array) $request->requests, 'is_string'),
        ));
    }

    /** “••••••••146”: the last three digits only. */
    public static function maskedIdentity(KvkkRequest $request): ?string
    {
        $identity = (string) $request->national_id;

        if ($identity === '') {
            return null;
        }

        return str_repeat('•', max(0, mb_strlen($identity) - 3)).mb_substr($identity, -3);
    }
}
