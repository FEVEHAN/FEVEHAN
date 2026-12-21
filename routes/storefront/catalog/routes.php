<?php

/*
| Catalogue: the filter drawer's live counts for a category page
| (js/modules/facets.js, form[data-facet-count]): every product's facet
| values as JSON, cached like data (ETag, an hour). Home, search and the
| root namespace (categories, scents, products) are in shop.php and
| routes/web.php. Registered once per language (routes/web.php).
*/

use App\Http\Controllers\Shop\SlugController;
use Illuminate\Support\Facades\Route;

Route::get(lp('kategori/{category}/filtreler.json', 'category/{category}/filters.json'), [SlugController::class, 'facets'])
    ->whereNumber('category')
    ->name('collection.facets')
    ->kind('data');
