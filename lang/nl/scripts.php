<?php

/*
 * What the page's scripts need beside the sentences of lang/nl.json
 * (TextOverrides::scriptLines → storefront.js › t()).
 *
 * one: the form after the number one. Turkish has a single form after a
 * number, so the key is the same sentence; the script uses these lines when
 * the count is 1 ("1 product", not "1 producten").
 */

return [
    'one' => [
        ':count dosya seçildi' => ':count bestand gekozen',
        ':count karakter kaldı.' => 'Nog :count teken.',
        ':count sonuç' => ':count resultaat',
        ':count Ürünü Göster' => ':count product tonen',
        ':count ürün' => ':count product',
        ':count ürün bulundu.' => ':count product gevonden.',
    ],
];
