@use('App\Mail\Support\MailText')
{{--
    The review reward (decisions 0102, 0104; config/loyalty.php), worded as
    on the account's review pages. Every published review earns the same,
    good or bad, and none is edited: said in the same breath (Reklam
    Yönetmeliği).
--}}
<x-mail.box>{{ MailText::tagged(__('<0>Deneyiminizi Yazın, :photo Puana Kadar Kazanın</0><1/>Her ürüne :points puan, fotoğraflıya :photo. Bu siparişin ilk değerlendirmesi yayınlanınca sonraki siparişinizde geçerli :percent kupon hesabınıza eklenir.', [
    'photo' => config('loyalty.review_photo_points'),
    'points' => config('loyalty.review_points'),
    'percent' => percent(config('loyalty.review_coupon_percent')),
]), ['<strong>', '<br>']) }}</x-mail.box>
<x-mail.paragraph muted small>{{ __('Olumlu ya da olumsuz, yayınlanan her değerlendirme aynı ödülü alır; değerlendirmeler düzenlenmeden yayınlanır.') }}</x-mail.paragraph>
