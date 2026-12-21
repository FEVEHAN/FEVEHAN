{{-- Bilet Kontrolü: reads the ticket's QR code with the device camera (BarcodeDetector; Chrome, Edge, Safari on iOS 17+), then types the code into the field. Without the API or the camera the button stays hidden and the code is typed. --}}
<div
    x-data="{
        supported: 'BarcodeDetector' in window && !!navigator.mediaDevices,
        open: false,
        stream: null,
        timer: null,
        error: '',
        async start() {
            this.error = '';
            try {
                this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            } catch (e) {
                this.error = @js(__('Kameraya erişilemedi; kodu elle yazın.'));
                return;
            }
            this.open = true;
            await this.$nextTick();
            this.$refs.video.srcObject = this.stream;
            await this.$refs.video.play();
            const detector = new BarcodeDetector({ formats: ['qr_code'] });
            this.timer = setInterval(async () => {
                const found = await detector.detect(this.$refs.video).catch(() => []);
                if (found.length) {
                    this.stop();
                    $wire.set('mountedActions.0.data.code', found[0].rawValue);
                }
            }, 400);
        },
        stop() {
            clearInterval(this.timer);
            this.stream?.getTracks().forEach((track) => track.stop());
            this.stream = null;
            this.open = false;
        },
    }"
    x-on:close-modal.window="stop()"
    x-show="supported"
    x-cloak
    class="space-y-2"
>
    <x-filament::button type="button" color="gray" icon="heroicon-o-camera" x-on:click="open ? stop() : start()" x-text="open ? @js(__('Kamerayı Kapat')) : @js(__('Kamerayla Oku'))"></x-filament::button>
    <p x-show="error" x-text="error" class="text-sm text-danger-600"></p>
    <video x-show="open" x-ref="video" playsinline muted class="w-full"></video>
</div>
