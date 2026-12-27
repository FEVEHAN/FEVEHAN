{{--
    Draft status (admin.html › Otomatik Kaydetme › Kayıt Durumu): the script
    sends the typed state to the page's saveDraft() 3 seconds after typing
    stops, when a field is left and when the session is about to end. A field
    left by pressing a button is sent once the press is over: the request
    disables the page's buttons while it runs and would swallow the click.
    A dialog that is not part of the form says so with data-draft-ignore (the
    safety data sheets): what is done in it starts no draft.
    wire:ignore: the text is written here, not by the server.
--}}
<span
    wire:ignore
    x-data="{
        state: 'idle',
        at: '',
        timer: null,
        retry: null,
        pressed: false,
        left: false,
        text() {
            if (this.state === 'saving') return @js(__('Kaydediliyor'));
            if (this.state === 'saved') return @js(__('Kaydedildi')) + ' · ' + this.at;
            if (this.state === 'failed') return @js(__('Kaydedilemedi, Yeniden Deneniyor'));
            return '';
        },
        stamp() {
            const now = new Date();
            const pad = (n) => String(n).padStart(2, '0');
            this.at = pad(now.getHours()) + (document.documentElement.lang === 'tr' ? '.' : ':') + pad(now.getMinutes());
        },
        async send() {
            clearTimeout(this.timer);
            clearTimeout(this.retry);
            this.timer = null;
            this.state = 'saving';
            let ok = false;
            try { ok = await $wire.saveDraft(); } catch (e) { ok = false; }
            if (ok) { this.stamp(); this.state = 'saved'; return; }
            this.state = 'failed';
            this.retry = setTimeout(() => this.send(), 5000);
        },
        later() { clearTimeout(this.timer); this.timer = setTimeout(() => this.send(), 3000); },
    }"
    x-init="
        const page = $root.closest('.fi-page') || document;
        const apart = (event) => event.target instanceof Element && event.target.closest('[data-draft-ignore]') !== null;
        page.addEventListener('input', (event) => { if (! apart(event)) { later(); } });
        page.addEventListener('focusout', (event) => { if (! apart(event) && event.target.matches('input, textarea, select, [contenteditable]') && timer) { if (pressed) { left = true; } else { send(); } } });
        const released = () => { pressed = false; if (left) { left = false; setTimeout(() => send(), 0); } };
        window.addEventListener('pointerdown', () => { pressed = true; }, true);
        window.addEventListener('pointerup', released, true);
        window.addEventListener('pointercancel', released, true);
        window.addEventListener('admin-session-expiring', () => send());
    "
    class="text-sm"
    role="status"
    aria-live="polite"
    x-text="text()"
></span>
