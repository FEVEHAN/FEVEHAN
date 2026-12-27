<?php

/*
 * What the page's scripts need beside the sentences of lang/de.json
 * (TextOverrides::scriptLines → storefront.js › t()).
 *
 * one: the form after the number one. Turkish has a single form after a
 * number, so the key is the same sentence; the script uses these lines when
 * the count is 1 ("1 Produkt", not "1 Produkte").
 */

return [
    'one' => [
        ':count dosya seçildi' => ':count Datei ausgewählt',
        ':count karakter kaldı.' => 'Noch :count Zeichen.',
        ':count sonuç' => ':count Ergebnis',
        ':count Ürünü Göster' => ':count Produkt anzeigen',
        ':count ürün' => ':count Produkt',
        ':count ürün bulundu.' => ':count Produkt gefunden.',
    ],
];
