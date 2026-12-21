<?php

namespace App\Http\Controllers\Content;

use App\Domain\Content\Pages\ContentPage;
use App\Domain\Content\PressKit;
use App\Domain\Content\RecordHelpfulVote;
use App\Http\Controllers\Content\Concerns\MarksPrivatePages;
use App\Http\Controllers\Controller;
use App\Http\Requests\Content\HelpfulRequest;
use App\Models\Page;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use LogicException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Content, help, company and service pages: one GET route per page, the page
 * name in ->defaults('page', '<name>') (routes/storefront/content.php).
 *
 * Contract:
 * - View: pages.content.<name> (resources/views/pages/content/<name>.blade.php).
 * - Data: App\Domain\Content\Pages\<Studly(name)>Page when the class exists
 *   ("refill-program" → RefillProgramPage), resolved from the container,
 *   implementing App\Domain\Content\Pages\ContentPage::data(Request): array.
 *   The returned array is merged into the view data.
 * - Every view receives $pageName (string) and $record (?App\Models\Page:
 *   the published Page whose key is the page name; title, description, lead
 *   and body come from it when present).
 * - Cache: a data class may return 'pageKind' => 'private' for a page that
 *   shows the visitor's own state; a flashed error, status, old input or
 *   helpful thanks does the same (X-Page-Kind: private, PageCache).
 */
class PageController extends Controller
{
    use MarksPrivatePages;

    public function __invoke(Request $request): Response
    {
        $name = (string) $request->route('page');
        $view = 'pages.content.'.$name;

        abort_unless(view()->exists($view), 404);

        $data = $this->pageData($name, $request);
        $response = response()->view($view, [
            'pageName' => $name,
            'record' => Page::findByKey($name),
            ...$data,
        ]);

        return $this->markPrivate($request, $response, ($data['pageKind'] ?? null) === 'private');
    }

    /**
     * “Bu sayfa işinize yaradı mı?” (<x-helpful>) on a content page: one
     * answer per visitor and page; JSON in the background, otherwise back to
     * the page (303) with the thanks shown.
     */
    public function helpful(HelpfulRequest $request, RecordHelpfulVote $record): JsonResponse|RedirectResponse
    {
        $name = (string) $request->route('page');

        $record($name, $request->isHelpful(), $request);

        if ($request->expectsJson()) {
            return response()->json(['recorded' => true]);
        }

        return redirect()->route($name, [], 303)->with('helpful', true);
    }

    /** A press kit picture set as a ZIP download (Basın › Basın Kiti). */
    public function pressKit(PressKit $pressKit, string $set): BinaryFileResponse
    {
        abort_if($pressKit->pictures($set) === [], 404);

        return response()
            ->download($pressKit->archive($set), Str::slug(config('shop.brand').' '.PressKit::sets()[$set][1]).'.zip', ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }

    /**
     * The data of the page's ContentPage class, if it has one.
     *
     * @return array<string, mixed>
     */
    private function pageData(string $name, Request $request): array
    {
        $class = 'App\\Domain\\Content\\Pages\\'.Str::studly($name).'Page';

        if (! class_exists($class)) {
            return [];
        }

        $page = app($class);

        if (! $page instanceof ContentPage) {
            throw new LogicException($class.' must implement '.ContentPage::class.'.');
        }

        return $page->data($request);
    }
}
