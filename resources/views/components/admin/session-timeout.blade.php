@php
    /*
     * Panel session timeout (docs: admin.html › Oturum Süresi, WCAG 2.2.1):
     * after the session lifetime without action the session ends; two
     * minutes before, this dialog warns and one button extends it. Drafts
     * are saved the moment the warning shows (event admin-session-expiring),
     * so what was typed is kept when the session closes.
     */
    $lifetime = max(5, (int) config('session.lifetime'));
    $warn = 2;
@endphp
<div
    x-data="{
        lifetime: {{ $lifetime * 60 }},
        warn: {{ $warn * 60 }},
        left: {{ $lifetime * 60 }},
        timer: null,
        open: false,
        busy: false,
        start() {
            this.reset();
            ['pointerdown', 'keydown'].forEach((name) => window.addEventListener(name, () => { if (! this.open) this.reset(); }, { passive: true }));
            document.addEventListener('livewire:init', () => Livewire.hook('request', ({ succeed }) => succeed(() => { if (! this.open) this.reset(); })));
            this.timer = setInterval(() => this.tick(), 1000);
        },
        reset() { this.left = this.lifetime; },
        tick() {
            this.left -= 1;
            if (this.left <= this.warn && ! this.open) {
                this.open = true;
                window.dispatchEvent(new CustomEvent('admin-session-expiring'));
                this.$nextTick(() => { this.$refs.dialog.showModal(); this.$refs.extend.focus(); });
            }
            if (this.left <= 0) {
                clearInterval(this.timer);
                window.location.reload();
            }
        },
        async extend() {
            this.busy = true;
            try {
                await fetch('{{ route('filament.admin.keep-alive') }}', { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '', Accept: 'application/json' } });
                this.open = false;
                this.$refs.dialog.close();
                this.reset();
            } finally { this.busy = false; }
        },
        get minutes() { return Math.max(1, Math.ceil(this.left / 60)); },
    }"
    x-init="start()"
>
    <dialog
        x-ref="dialog"
        role="alertdialog"
        aria-labelledby="session-timeout-title"
        aria-describedby="session-timeout-text"
        class="fi-session-timeout"
        x-on:cancel.prevent
    >
        <h2 id="session-timeout-title" class="fi-session-timeout__title">
            {{ __('Oturumunuz :minutes Dakika Sonra Kapanacak', ['minutes' => $warn]) }}
        </h2>
        <p id="session-timeout-text" class="fi-session-timeout__text">
            {{ trans_choice('Yaklaşık :hours saattir işlem yapılmadı. Kaydedilmemiş değişiklikleriniz taslak olarak saklanır.', max(1, intdiv($lifetime, 60)), ['hours' => max(1, intdiv($lifetime, 60))]) }}
        </p>
        <button type="button" x-ref="extend" x-on:click="extend()" x-bind:disabled="busy" class="fi-btn fi-color-primary fi-btn-color-primary fi-size-md">
            {{ __('Oturumu Uzat') }}
        </button>
    </dialog>
</div>
