{{--
    “Yeni sürüm hazır.” (shell.py › _update_toast): the service worker found
    a new version; “Yenile” activates it (data-sw-update, storefront.js).
--}}
<div {{ $attributes->class(['toast']) }} id="update-toast" popover="manual" role="status"><x-icon name="refresh" /><span class="toast__text">{{ __('Yeni sürüm hazır.') }}</span><x-button variant="inverse" size="sm" data-sw-update>{{ __('Yenile') }}</x-button><x-icon-button icon="close" :label="__('Kapat')" command="hide-popover" commandfor="update-toast" /></div>
