<?php

namespace App\Domain\Content\Pages;

use Illuminate\Http\Request;

/**
 * Prepares the data of one content page rendered by
 * App\Http\Controllers\Content\PageController.
 *
 * Contract (shared by the content and services pages):
 * - The route passes the page name with ->defaults('page', '<name>')
 *   (routes/storefront/content.php), e.g. "refill-program".
 * - The view is pages.content.<name>
 *   (resources/views/pages/content/refill-program.blade.php).
 * - The data class is App\Domain\Content\Pages\<Studly(name)>Page
 *   (RefillProgramPage). It is optional; when it exists it is resolved from
 *   the container (constructor injection works) and must implement this
 *   interface. Its array is merged into the view data.
 * - Every view also receives $pageName (string) and $record (?App\Models\Page,
 *   the published Page whose key is the page name). When $record is set, the
 *   view takes the title, description, lead and body from it and falls back
 *   to the template text otherwise.
 */
interface ContentPage
{
    /**
     * The view data of the page; keys become view variables.
     *
     * @return array<string, mixed>
     */
    public function data(Request $request): array;
}
