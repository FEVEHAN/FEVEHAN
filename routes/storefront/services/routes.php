<?php

/*
| Services and programmes: the care guide's “Was this helpful?” vote posts
| to the page itself (<x-helpful>), so the page's address takes a POST; it
| is kept like the FAQ's (PageController::helpful, helpful_votes).
| Registered once per language (routes/web.php).
*/

use App\Http\Controllers\Content\PageController;
use Illuminate\Support\Facades\Route;

Route::post(lp('bakim-rehberi', 'care-guide'), [PageController::class, 'helpful'])
    ->middleware('throttle:forms')
    ->defaults('page', 'care-hub')
    ->name('care-hub.helpful');
