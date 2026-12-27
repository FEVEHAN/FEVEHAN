<?php

/*
 * What the page's scripts need beside the sentences of lang/fr.json
 * (TextOverrides::scriptLines → storefront.js › t()).
 *
 * one: the form after the number one. Turkish has a single form after a
 * number, so the key is the same sentence; the script uses these lines when
 * the count is 1 ("1 produit", not "1 produits").
 */

return [
    'one' => [
        ':count dosya seçildi' => ':count fichier sélectionné',
        ':count karakter kaldı.' => ':count caractère restant.',
        ':count sonuç' => ':count résultat',
        ':count Ürünü Göster' => 'Afficher :count produit',
        ':count ürün' => ':count produit',
        ':count ürün bulundu.' => ':count produit trouvé.',
    ],
];
