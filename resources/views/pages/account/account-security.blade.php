@php
    /*
     * Güvenlik (pages_member.security): the checklist of five steps with
     * the next one as the button; the ways in (password, e-mail code, the
     * passkeys added); two-step verification (an authenticator app: off,
     * being set up with a QR code, or on with its recovery codes);
     * the devices signed in (this one first, the others with their own
     * sign-out); the last sign-ins (90 days, a refused one warned about);
     * the security alerts (the two required ones cannot be turned off).
     *
     * user; sessions: AccountSessions::list(); history: LoginActivity rows;
     * blocked: the latest refused attempt or null; phoneMasked: "+90 532 ••• •• 00";
     * passkeys: the customer's Passkey rows; setupSecret and setupUri: the
     * secret being set up (QR code), or null; recoveryLeft: recovery codes
     * not yet used. The flash "recovery_codes" holds new codes, shown once.
     */
    $verified = $user->email_verified_at !== null;
    $hasPassword = $user->hasPassword();
    $changed = $user->password_changed_at;
    $phoneVerified = filled($user->phone) && $user->phone_verified_at !== null;
    $checks = [
        $verified
            ? [true, __('E-posta doğrulandı'), __(':email · :date', ['email' => $user->email, 'date' => date_text($user->email_verified_at)])]
            : [false, __('E-posta doğrulanmadı'), __('Hesap Bilgilerim’den doğrulama bağlantısını yeniden isteyin.')],
        $hasPassword
            ? [true, __('Güçlü şifre'), $changed !== null ? __('Son değişiklik :date; sızdırılmış şifre listelerinde yok.', ['date' => date_text($changed)]) : __('Sızdırılmış şifre listelerinde yok.')]
            : [false, __('Şifre belirlenmedi'), __('Şimdilik e-postaya gelen kodla giriyorsunuz; Hesap Bilgilerim’den bir şifre belirleyin.')],
        $passkeys->isNotEmpty()
            ? [true, __('Geçiş anahtarı eklendi'), trans_choice(':count geçiş anahtarı', $passkeys->count(), ['count' => $passkeys->count()])]
            : [false, __('Geçiş anahtarı eklenmedi'), __('Parmak izi ya da yüzle, şifresiz ve oltalamaya dayanıklı giriş.')],
        $user->hasTwoFactor()
            ? [true, __('İki adımlı doğrulama açık'), __('Doğrulama uygulamasındaki kodla giriş yapılır.')]
            : [false, __('İki adımlı doğrulama kapalı'), __('Açarsanız şifreniz ele geçse bile hesabınıza girilemez.')],
        match (true) {
            $phoneVerified => [true, __('Telefon doğrulandı'), __(':phone · hesap kurtarma için', ['phone' => $phoneMasked])],
            filled($user->phone) => [false, __('Telefon doğrulanmadı'), __(':phone · hesap kurtarma için doğrulayın', ['phone' => $phoneMasked])],
            default => [false, __('Telefon eklenmedi'), __('Hesap kurtarma için Hesap Bilgilerim’den bir cep telefonu ekleyin.')],
        },
    ];
    $done = count(array_filter($checks, fn (array $check): bool => $check[0]));
    $left = count($checks) - $done;
    $title = match (true) {
        $left === 0 => __('Hesabınız Tam Korunuyor'),
        $left === 1 => __('Hesabınız İyi Korunuyor; Bir Adım Kaldı'),
        default => __('Hesabınızı Güçlendirin; :count Adım Kaldı', ['count' => $left]),
    };
    $text = $left === 0
        ? __('Beş güvenlik adımının hepsi tamam.')
        : __(':total güvenlik adımından :done tanesi tamam. Eksik adımları aşağıdan tamamlayın.', ['total' => count($checks), 'done' => $done]);
    $blockedPlace = $blocked !== null && filled($blocked->location) ? \Illuminate\Support\Str::after((string) $blocked->location, '|') : null;
    $blockedPlace = filled($blockedPlace) ? $blockedPlace : null;
    $historyRows = $history->map(fn (\App\Models\LoginActivity $entry): array => [
        __(':date, :time', ['date' => date_text($entry->created_at), 'time' => time_text($entry->created_at)]),
        $entry->method === 'code' ? __(':device · E-posta kodu', ['device' => $entry->device ?? __('Bilinmeyen cihaz')]) : ($entry->device ?? __('Bilinmeyen cihaz')),
        \App\Domain\Auth\VisitorLocation::label($entry->location, true) ?? __('Bilinmiyor'),
        new \Illuminate\Support\HtmlString('<span class="badge badge--'.($entry->succeeded ? 'success' : 'danger').'">'.e($entry->succeeded ? __('Başarılı') : __('Engellendi')).'</span>'),
    ])->all();
    $methods = [
        ['lock', __('Şifre'), $hasPassword ? ($changed !== null ? __('Son değişiklik :date', ['date' => date_text($changed)]) : __('Belirlendi')) : __('Henüz belirlenmedi'), $hasPassword ? __('Değiştir') : __('Belirle')],
    ];
@endphp
<x-layouts.account :title="__ctx('account', 'Güvenlik')" current="account-security" :description="__('Hesabınızın ne kadar korunduğu, giriş yöntemleriniz, cihazlarınız ve son girişler.')">
              <x-order-status icon="shield" :tone="$left === 0 ? 'success' : 'warning'" :title="$title" :text="$text">
                <ul class="earn-list earn-list--stacked" role="list">
@foreach ($checks as [$ok, $label, $meta])
                  <li @class(['earn-item', 'earn-item--warning' => ! $ok])><x-icon :name="$ok ? 'check' : 'alert'" /><span><strong>{{ $label }}</strong><span class="earn-item__meta">{{ $meta }}</span></span></li>
@endforeach
                </ul>
                <x-slot:foot>
                  <p class="text-sm text-secondary">{{ __('Son kontrol bugün, :time.', ['time' => time_text(now())]) }}</p>
@if (! $user->hasTwoFactor())
                  <x-button size="sm" href="#sec-2fa">{{ __('İki Adımlı Doğrulamayı Aç') }}</x-button>
@elseif ($passkeys->isEmpty())
                  <x-button variant="primary" size="sm" href="#sec-methods">{{ __('Geçiş Anahtarı Ekle') }}</x-button>
@endif
                </x-slot:foot>
              </x-order-status>
              <x-settings-section :title="__('Giriş Yöntemleri')" id="sec-methods" :text="__('Geçiş anahtarı en güvenlisi: parmak izi ya da yüzle girersiniz; anahtar cihazınızda kalır, sahte sitelerde çalışmaz.')">
                  <ul class="line-items" role="list">
@foreach ($methods as [$icon, $label, $meta, $action])
                    <li class="line-item line-item--plain">
                      <div class="line-item__body">
                        <div class="line-item__top">
                          <div class="stack stack--xs">
                            <h3 class="line-item__title"><x-icon :name="$icon" size="sm" /> {{ $label }}</h3>
                            <span class="line-item__meta">{{ $meta }}</span>
                          </div>
                          <x-button size="sm" :href="route('profile').'#pf-pw'">{{ $action }}</x-button>
                        </div>
                      </div>
                    </li>
@endforeach
                    <li class="line-item line-item--plain">
                      <div class="line-item__body">
                        <div class="line-item__top">
                          <div class="stack stack--xs">
                            <h3 class="line-item__title"><x-icon name="mail" size="sm" /> {{ __('E-postaya Kod') }}</h3>
                            <span class="line-item__meta">{{ __('Şifrenizi hatırlamadığınızda tek kullanımlık kodla girersiniz.') }}</span>
                          </div>
                          <x-badge variant="success">{{ __('Açık') }}</x-badge>
                        </div>
                      </div>
                    </li>
@foreach ($passkeys as $passkey)
                    <li class="line-item line-item--plain">
                      <div class="line-item__body">
                        <div class="line-item__top">
                          <div class="stack stack--xs">
                            <h3 class="line-item__title"><x-icon name="key" size="sm" /> {{ $passkey->name }}</h3>
                            <span class="line-item__meta">{{ __('Eklendi :date', ['date' => date_text($passkey->created_at)]) }}@if ($passkey->device) · {{ $passkey->device }}@endif @if ($passkey->last_used_at !== null) · {{ __('Son kullanım :date', ['date' => date_text($passkey->last_used_at)]) }}@endif</span>
                          </div>
                          <form action="{{ route('passkey.destroy', $passkey) }}" method="post">@csrf @method('DELETE')<button class="button button--tertiary button--sm" type="submit">{{ __('Sil') }}<span class="visually-hidden">: {{ $passkey->name }}</span></button></form>
                        </div>
                      </div>
                    </li>
@endforeach
                  </ul>
                  <form class="stack stack--sm js-only" action="{{ route('passkey.store') }}" method="post" data-passkey-add data-options-url="{{ route('passkey.options') }}">
                    @csrf
                    <div class="cluster"><x-button type="submit" icon-start="key" data-passkey-add-button>{{ __('Geçiş Anahtarı Ekle') }}</x-button></div>
                    <p class="text-sm text-secondary" role="status" data-passkey-note hidden></p>
                  </form>
                  <noscript><p class="text-sm text-secondary">{{ __('Geçiş anahtarı eklemek için JavaScript gerekir.') }}</p></noscript>
              </x-settings-section>
              <x-settings-section :title="__('İki Adımlı Doğrulama')" id="sec-2fa" :text="__('Şifreden sonra ikinci bir kod. Şifreniz başkasının eline geçse bile hesabınız korunur.')">
@if (session('recovery_codes'))
                  <x-alert kind="warning" :title="__('Kurtarma Kodlarınızı Kaydedin')">
                    {{ __('Telefonunuzu kaybederseniz bu kodlardan biriyle girersiniz. Her kod bir kez çalışır ve bu liste bir daha gösterilmez.') }}
                  </x-alert>
                  <x-recovery-codes :codes="session('recovery_codes')" />
@endif
@if ($user->hasTwoFactor())
                  <div><x-badge variant="success">{{ __('Açık') }}</x-badge></div>
                  <p class="text-sm text-secondary">{{ trans_choice('Girişte doğrulama uygulamasındaki 6 haneli kodu yazarsınız. :count kurtarma kodunuz kaldı.', $recoveryLeft, ['count' => $recoveryLeft]) }}</p>
                  <form class="stack stack--md" action="{{ route('two-factor.regenerate') }}" method="post">
                    @csrf
                    <x-field :label="$hasPassword ? __('Şifreniz') : __('Doğrulama Kodu')" name="confirm" id="tf-regen" :type="$hasPassword ? 'password' : 'text'" :autocomplete="$hasPassword ? 'current-password' : 'one-time-code'" required />
                    <div class="cluster"><x-button type="submit">{{ __('Yeni Kurtarma Kodları Üret') }}</x-button><x-button type="submit" variant="danger" :formaction="route('two-factor.disable')">{{ __('İki Adımlı Doğrulamayı Kapat') }}</x-button></div>
                  </form>
@elseif ($setupSecret !== null)
@php
    $qr = \App\View\Components\Qr::draw($setupUri);
@endphp
                  <div><x-badge variant="warning">{{ __('Kuruluyor') }}</x-badge></div>
                  <ol class="stack stack--sm" role="list">
                    <li>{{ __('Doğrulama uygulamanızı (Google Authenticator, Microsoft Authenticator, 1Password) açın ve yeni hesap ekleyin.') }}</li>
                    <li>{{ __('Karekodu okutun. Okutamıyorsanız anahtarı elle yazın:') }} <code class="text-mono">{{ trim(chunk_split($setupSecret, 4, ' ')) }}</code></li>
                    <li>{{ __('Uygulamanın gösterdiği 6 haneli kodu aşağıya yazın.') }}</li>
                  </ol>
                  <svg class="qr" viewBox="0 0 {{ $qr['size'] }} {{ $qr['size'] }}" role="img" aria-label="{{ __('İki adımlı doğrulama karekodu') }}" shape-rendering="crispEdges"><rect width="{{ $qr['size'] }}" height="{{ $qr['size'] }}" fill="#fff"/><path fill="#000" d="{{ $qr['path'] }}"/></svg>
                  <form class="stack stack--md" action="{{ route('two-factor.confirm') }}" method="post" data-submit-once>
                    @csrf
                    <x-field :label="__('Doğrulama Kodu')" name="code" id="tf-code" inputmode="numeric" autocomplete="one-time-code" required />
                    <div class="cluster"><x-button variant="primary" type="submit">{{ __('Doğrula ve Aç') }}</x-button><x-button type="submit" :formaction="route('two-factor.cancel')" formnovalidate>{{ __('Vazgeç') }}</x-button></div>
                  </form>
@else
                  <div><x-badge variant="warning">{{ __('Kapalı') }}</x-badge></div>
                  <form class="stack stack--md" action="{{ route('two-factor.start') }}" method="post">
                    @csrf
                    <p class="text-sm text-secondary">{{ __('Google Authenticator, Microsoft Authenticator ya da 1Password 30 saniyede bir yeni kod üretir.') }}</p>
                    <div><x-button variant="primary" type="submit">{{ __('İki Adımlı Doğrulamayı Aç') }}</x-button></div>
                  </form>
                  <p class="text-sm text-secondary">{{ __('Açtığınızda 10 kurtarma kodu verilir; telefonunuzu kaybederseniz bu kodlardan biriyle girersiniz. Geçiş anahtarıyla girişte ayrıca kod istenmez.') }}</p>
@endif
              </x-settings-section>
              <x-settings-section :title="__('Oturum Açık Cihazlar')" id="sec-devices" :text="__('Tanımadığınız bir cihaz görürseniz çıkış yapın ve şifrenizi değiştirin.')">
                  <ul class="line-items" role="list">
@foreach ($sessions as $session)
@php
    $device = $session['name'] ?? __('Bilinmeyen cihaz');
@endphp
                    <li class="line-item line-item--plain">
                      <div class="line-item__body">
                        <div class="line-item__top">
                          <div class="stack stack--xs">
                            <h3 class="line-item__title"><x-icon name="device" size="sm" /> {{ $device }}</h3>
                            <span class="line-item__meta">@if (filled($session['location'])){{ $session['location'] }} · @endif
@if ($session['current']){{ __('Şu an') }}@else<x-relative-time :datetime="$session['active_at']" />@endif</span>
                          </div>
@if ($session['current'])
                          <x-badge variant="success">{{ __('Bu Cihaz') }}</x-badge>
@else
                          <form action="{{ route('account-security.sessions') }}" method="post">@csrf<button class="button button--tertiary button--sm" type="submit" name="sign_out_device" value="{{ $session['key'] }}">{{ __('Çıkış Yap') }}<span class="visually-hidden">: {{ $device }}</span></button></form>
@endif
                        </div>
                      </div>
                    </li>
@endforeach
                  </ul>
                  <form action="{{ route('account-security.sessions') }}" method="post">@csrf<x-button type="submit" name="sign_out_others" value="1">{{ __('Diğer Tüm Cihazlardan Çıkış Yap') }}</x-button></form>
              </x-settings-section>
              <x-settings-section :title="__('Son Girişler')" id="sec-history" :text="__('Konum IP adresinden yaklaşık bulunur; kayıtlar 90 gün saklanır.')">
@if ($blocked !== null)
                  <x-alert kind="warning" :title="__('Engellenen Bir Giriş Denemesi')">
                    {{ $blockedPlace !== null
                        ? __(':date:at :place:from yanlış şifreyle giriş denendi ve engellendi. Siz değilseniz şifrenizi değiştirin.', ['date' => date_text($blocked->created_at, 'day'), 'at' => tr_suffix(date_text($blocked->created_at, 'day')), 'place' => $blockedPlace, 'from' => tr_suffix($blockedPlace, 'ablative')])
                        : __(':date:at yanlış şifreyle giriş denendi ve engellendi. Siz değilseniz şifrenizi değiştirin.', ['date' => date_text($blocked->created_at, 'day'), 'at' => tr_suffix(date_text($blocked->created_at, 'day'))]) }}
                    <x-slot:actions><x-button size="sm" :href="route('profile').'#pf-pw'">{{ __('Şifreyi Değiştir') }}</x-button></x-slot:actions>
                  </x-alert>
@endif
@if ($history->isNotEmpty())
                  <x-table :caption="__('Son Girişler')" id="sec-history-table" :row-header="false" :columns="[__('Tarih'), __('Cihaz'), __('Konum'), __('Sonuç')]" :rows="$historyRows" />
@else
                  <p class="text-sm text-secondary">{{ __('Son 90 günde kayıtlı giriş yok.') }}</p>
@endif
              </x-settings-section>
              <x-settings-section :title="__('Güvenlik Bildirimleri')" id="sec-alerts" :text="__('Hesabınızda önemli bir değişiklik olduğunda haber veririz.')">
                  <div class="choice-list"><x-switch :label="__('Yeni cihazdan giriş')" name="alerts[new_device]" :hint="__('E-postayla gelir; kapatılamaz.')" checked disabled /><x-switch :label="__('Şifre ya da e-posta değişikliği')" name="alerts[credentials]" :hint="__('E-postayla gelir; kapatılamaz.')" checked disabled /><x-switch :label="__('Kayıtlı kartla ödeme')" name="alerts[card_payment]" :hint="__('E-posta')" checked /></div>
              </x-settings-section>
</x-layouts.account>
