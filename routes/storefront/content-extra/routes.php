<?php

/*
| The press kit's picture sets (ZIP), and the content pages that take a
| POST at their own address: “Bu yazı işinize yaradı mı?” on an article,
| the FAQ and shipping and returns (<x-helpful> posts helpful=yes|no to
| the page itself). Registered once per language (routes/web.php).
*/

use App\Domain\Content\PressKit;
use App\Http\Controllers\Content\BlogController;
use App\Http\Controllers\Content\PageController;
use Illuminate\Support\Facades\Route;

Route::get(lp('basin/kit/{set}', 'press/kit/{set}'), [PageController::class, 'pressKit'])
    ->whereIn('set', array_keys(PressKit::SETS))
    ->name('press.kit')
    ->kind('public');

Route::post(lp('blog/{slug}', 'blog/{slug}'), [BlogController::class, 'helpful'])
    ->middleware('throttle:forms')
    ->name('blog.helpful');

Route::post(lp('sikca-sorulanlar', 'faq'), [PageController::class, 'helpful'])
    ->middleware('throttle:forms')
    ->defaults('page', 'faq')
    ->name('faq.helpful');

Route::post(lp('kargo-ve-iade', 'shipping-and-returns'), [PageController::class, 'helpful'])
    ->middleware('throttle:forms')
    ->defaults('page', 'shipping-returns')
    ->name('shipping-returns.helpful');
