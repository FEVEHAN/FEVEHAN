<?php

namespace App\Domain\Product;

use App\Models\Product;

/**
 * The safety marks of a product's kind (pages_shop.py › SAFETY), drawn by
 * x-product.hazard in “Güvenlik ve Alerjenler”: a candle's burning rules,
 * or a liquid's GHS pictograms, signal word and H/P statements. The
 * product's own warning and allergens come from its details.
 */
class SafetyProfile
{
    /**
     * @return array{pictograms: list<array{0: string, 1: string}>, signal: string|null, statements: string}
     */
    public static function for(Product $product): array
    {
        $kind = (string) $product->detail('safety', $product->type->burns() ? 'candle' : 'liquid');

        if ($kind === 'candle') {
            return [
                'pictograms' => [
                    ['candle-unattended', __('Yanan mumu gözetimsiz bırakmayın.')],
                    ['child', __('Çocukların ulaşamayacağı yerde yakın.')],
                    ['paw', __('Evcil hayvanlardan uzak tutun.')],
                    ['wind', __('Cereyanlı yerde yakmayın.')],
                    ['distance', __('Yanıcı nesnelerden 30 cm uzak tutun.')],
                ],
                'signal' => null,
                'statements' => __('EUH208: Alerjik reaksiyona yol açabilecek koku bileşenleri içerir.'),
            ];
        }

        return [
            'pictograms' => [
                ['hazard-flame', __('Alevlenir sıvı ve buhar (GHS02)')],
                ['hazard-exclamation', __('Göz tahrişine yol açar (GHS07)')],
                ['child', __('Çocukların ulaşamayacağı yerde saklayın.')],
            ],
            'signal' => __('Dikkat'),
            'statements' => __('H226 Alevlenir sıvı ve buhar. H319 Ciddi göz tahrişine yol açar. H317 Alerjik cilt reaksiyonuna yol açabilir. P102 Çocukların ulaşamayacağı yerde saklayın. P210 Isı, sıcak yüzey, kıvılcım ve açık alevden uzak tutun. P305+P351+P338 Gözle temas hâlinde birkaç dakika suyla dikkatlice durulayın.'),
        ];
    }
}
