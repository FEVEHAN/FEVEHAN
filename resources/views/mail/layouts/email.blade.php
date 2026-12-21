@use('App\Mail\Support\MailLayout')
@use('App\Mail\Support\MailStyle')
@use('App\Mail\Support\MailText')
@use('Illuminate\Support\HtmlString')
@php
    /*
     * Every e-mail's frame (design-system/src/emails.py › layout): 600px
     * table, inline styles (e-mail clients read no stylesheet), Outlook
     * wrappers, a hidden preheader with filler, the brand mark, the body and
     * the footer. Data from App\Mail\ShopMailable::content(): $subject,
     * $preheader, $marketing (İYS consent line and opt-out link), $team
     * (to the shop team: no KVKK line), $unsubscribeUrl.
     */
    $locale = app()->getLocale();
    $company = config('shop.company');
    $phone = new HtmlString('<a href="tel:'.e($company['phone_e164']).'" style="color:'.MailStyle::MUTED.';text-decoration:underline;white-space:nowrap;" translate="no">'.e($company['phone']).'</a>');
    $hidden = 'display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;';
    $footer = 'font-size:12px;line-height:18px;color:'.MailStyle::MUTED.';';
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="ltr" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<meta name="format-detection" content="telephone=no, date=no, address=no, email=no, url=no">
<meta name="color-scheme" content="light only">
<meta name="supported-color-schemes" content="light only">
<title>{{ $subject }}</title>
<!--[if mso]><noscript><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript><![endif]-->
<!--[if mso]><style>table, td, p, a, h1, h2 { font-family: Arial, sans-serif !important; }</style><![endif]-->
<style>
  :root { color-scheme: light only; supported-color-schemes: light only; }
</style>
<style>
  @media (max-width: 600px) {
    .gutter { padding-left: 20px !important; padding-right: 20px !important; }
  }
</style>
</head>
<body style="margin:0;padding:0;background:{{ MailStyle::SUBTLE }};-webkit-text-size-adjust:100%;">
<div style="{{ $hidden }}">{{ $preheader }}</div>
<div style="{{ $hidden }}" translate="no">@for ($i = 0; $i < 80; $i++)&#847;&zwnj;&nbsp;@endfor</div>
<div role="article" aria-roledescription="{{ __('e-posta') }}" aria-label="{{ $subject }}" lang="{{ $locale }}" dir="ltr">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="{{ MailStyle::SUBTLE }}" style="background:{{ MailStyle::SUBTLE }};">
<tr><td align="center" style="padding:24px 12px;">
<!--[if mso]><table role="presentation" width="600" align="center" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" bgcolor="{{ MailStyle::PAPER }}" style="width:100%;max-width:600px;background:{{ MailStyle::PAPER }};border:1px solid {{ MailStyle::BORDER }};border-radius:8px;font-family:{{ MailStyle::FONT }};">
<tr><td class="gutter" style="padding:20px 32px;border-bottom:1px solid {{ MailStyle::BORDER }};{{ MailLayout::align() === 'center' ? 'text-align:center;' : '' }}">
<p style="margin:0;font-size:16px;line-height:24px;font-weight:600;color:{{ MailStyle::TEXT }};"><a href="{{ route('home') }}" style="color:{{ MailStyle::TEXT }};text-decoration:none;"><x-mail.brand-mark /></a></p></td></tr>
<tr><td class="gutter" style="padding:32px 32px 16px;color:{{ MailStyle::TEXT }};">
@yield('body')
@if ($mailNote = MailLayout::mailNote($mailTemplate ?? null, $locale))
<p style="margin:0 0 16px;font-size:16px;line-height:24px;color:{{ MailStyle::TEXT }};">{{ $mailNote }}</p>
@endif
</td></tr>
<tr><td class="gutter" style="padding:24px 32px;border-top:1px solid {{ MailStyle::BORDER }};">
@if ($team)
<p style="margin:0 0 8px;{{ $footer }}">{{ MailText::tagged(__('Bu e-posta mağaza ekibine gönderilir. Alıcıları ve eşikleri yönetim panelinde değiştirebilirsiniz: <0>Ayarlar › Otomasyonlar</0>.'), [MailText::link(url('admin/settings/automations'), muted: true)]) }}</p>
@else
<p style="margin:0 0 8px;{{ $footer }}">{{ MailText::tagged(__('Sorunuz mu var? Bu e-postayı yanıtlayın, <0>yardım merkezine</0> bakın ya da <1></1> numarasını arayın.'), [MailText::link(route('help'), muted: true), $phone]) }}</p>
<p style="margin:0 0 8px;{{ $footer }}">{{ MailText::tagged(__('Kişisel verileriniz <0>KVKK Aydınlatma Metni</0> kapsamında işlenir.'), [MailText::link(route('privacy'), muted: true)]) }}</p>
@endif
@if ($marketing)
<p style="margin:0 0 8px;{{ $footer }}">{{ MailText::tagged(__('Bu e-postayı ticari elektronik ileti izninize dayanarak gönderdik. İzninizi ücretsiz ve gerekçe göstermeden geri alabilirsiniz: <0>Abonelikten çıkın</0>.'), [MailText::link($unsubscribeUrl, muted: true)]) }}</p>
@endif
@if ($footerNote = MailLayout::footerNote($locale))
<p style="margin:0 0 8px;{{ $footer }}">{{ $footerNote }}</p>
@endif
<p style="margin:0;{{ $footer }}"><span translate="no">{{ $company['legal'] }} · {{ $company['address'] }} · MERSİS {{ $company['mersis'] }}</span></p>
</td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr>
</table>
</div>
</body>
</html>
