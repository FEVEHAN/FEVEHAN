<?php

namespace App\Domain\Content;

/**
 * The company's address (Ayarlar › Şirket Bilgileri) in parts, for
 * structured data: “Moda Cad. No.: 1, Kadıköy / İstanbul” is the street,
 * then after the last comma the district and the city. The street may hold
 * commas of its own (“Caferağa Mah., Moda Cad. No.: 1, Kadıköy / İstanbul”).
 */
final class CompanyAddress
{
    /** How the panel asks for it: a street, a comma, district / city. */
    public const FORMAT = '~^.*[^\s,].*,\s*[^,/]*[^\s,/]\s*/\s*[^\s,/][^,/]*$~u';

    /** @return array{street: string, district: string, city: string} */
    public static function parts(): array
    {
        $address = trim((string) config('shop.company.address'));

        if (preg_match(self::FORMAT, $address) !== 1) {
            return ['street' => $address, 'district' => '', 'city' => ''];
        }

        $comma = (int) mb_strrpos($address, ',');
        [$district, $city] = array_map('trim', explode('/', mb_substr($address, $comma + 1), 2));

        return ['street' => trim(mb_substr($address, 0, $comma)), 'district' => $district, 'city' => $city];
    }

    /**
     * schema.org PostalAddress, without the parts it does not have.
     *
     * @return array<string, string>
     */
    public static function schema(): array
    {
        $parts = self::parts();

        return array_filter([
            '@type' => 'PostalAddress',
            'streetAddress' => $parts['street'],
            'addressLocality' => $parts['district'],
            'addressRegion' => $parts['city'],
            'addressCountry' => 'TR',
        ], fn (string $value): bool => $value !== '');
    }
}
