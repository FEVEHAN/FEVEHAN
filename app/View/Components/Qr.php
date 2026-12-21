<?php

namespace App\View\Components;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\Component;

/**
 * <x-qr>: a QR code as inline SVG (ISO/IEC 18004), the same markup as the
 * design system's src/qr.py: error correction M, a 4-module quiet zone,
 * dark modules as one path on a white square, crisp edges. The value is a
 * code or a short link, never personal data; the label says the code too
 * ("İade kodunun karekodu, YK-48 213 907").
 */
class Qr extends Component
{
    /** Modules of quiet zone around the symbol. */
    public const QUIET_ZONE = 4;

    public int $size;

    public string $path;

    public function __construct(public string $value, public string $label)
    {
        // The value is its own cache key: one code, one drawing.
        ['size' => $this->size, 'path' => $this->path] = Cache::rememberForever(
            'qr:'.hash('sha256', $value),
            fn (): array => self::draw($value),
        );
    }

    /**
     * The symbol's side in modules (quiet zone included) and its dark
     * modules as SVG path commands: "M{x} {y}h1v1h-1z" each.
     *
     * @return array{size: int, path: string}
     */
    public static function draw(string $value): array
    {
        $matrix = Encoder::encode($value, ErrorCorrectionLevel::M(), 'UTF-8', null, false)->getMatrix();
        $path = '';

        for ($y = 0; $y < $matrix->getHeight(); $y++) {
            for ($x = 0; $x < $matrix->getWidth(); $x++) {
                if ($matrix->get($x, $y) === 1) {
                    $path .= 'M'.($x + self::QUIET_ZONE).' '.($y + self::QUIET_ZONE).'h1v1h-1z';
                }
            }
        }

        return ['size' => $matrix->getWidth() + 2 * self::QUIET_ZONE, 'path' => $path];
    }

    public function render(): View|Closure|string
    {
        return view('components.qr');
    }
}
