<?php

namespace App\Http\Controllers\Content;

use App\Domain\Content\CompanyTokens;
use App\Domain\Content\HtmlSanitizer;
use App\Domain\Content\SafetyNotices;
use App\Domain\Product\SafetySheets;
use App\Http\Controllers\Controller;
use App\Models\Page;
use Dom\HTMLDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Legal pages (design-system/src/pages_legal.py): one GET route per text,
 * the page name in ->defaults('page', '<name>') (routes/storefront/content.php).
 *
 * The text is the published Page whose key is the page name: title,
 * description, lead, the “Kısaca” summary, body, last update, version and
 * history. The body is cleaned (App\Domain\Content\HtmlSanitizer) before it
 * is shown; its numbered headings (<h2 id="m1">1. Taraflar</h2>) make the
 * table of contents. A version below 1.0 is a draft and says so.
 *
 * Views: pages.legal.<name> when the page adds something of its own (the
 * withdrawal form, the emergency notice, the cookie switches, the KVKK
 * application form), pages.legal.document otherwise.
 *
 * Files on the "local" disk (storage/app/private), offered only when present:
 * - legal/<name>/<version>/<locale>.pdf: the text of that version as PDF,
 *   downloaded from ?format=pdf (“PDF Olarak İndir”). Without one the page
 *   offers printing only (the browser can save it as PDF).
 * - legal/gbf/<sheet>.pdf: a safety data sheet, product-safety ?gbf=<sheet>
 *   (SafetySheets; uploaded in the panel, decision 0175).
 */
class LegalController extends Controller
{
    public function __invoke(Request $request, HtmlSanitizer $sanitizer): Response
    {
        $name = (string) $request->route('page');
        $page = Page::findByKey($name);

        if ($name === 'kvkk-request') {
            return $this->applicationForm($request, $page);
        }

        abort_if($page === null, 404);

        if ($request->query('format') === 'pdf') {
            return $this->download($this->pdfPath($page), Str::slug($page->title).'-'.$page->version.'.pdf');
        }

        if ($name === 'product-safety' && $request->filled('gbf')) {
            $sheet = (string) $request->query('gbf');
            abort_unless(SafetySheets::valid($sheet), 404);

            return $this->download(SafetySheets::path($sheet), "gbf-{$sheet}.pdf");
        }

        $body = $this->withoutMissingSheets($sanitizer->clean(CompanyTokens::fill((string) $page->body)));
        $body = $name === 'product-safety' ? $this->withRecallState($body) : $body;

        return response()->view(view()->exists("pages.legal.{$name}") ? "pages.legal.{$name}" : 'pages.legal.document', [
            'pageName' => $name,
            'page' => $page,
            'body' => new HtmlString($body),
            'sections' => $this->sections($body),
            'summary' => array_values((array) $page->summary),
            'updated' => $this->updated($page),
            'isDraft' => (float) $page->version < 1,
            'history' => $this->history($page),
            'pdfUrl' => Storage::disk('local')->exists($this->pdfPath($page)) ? route($name, ['format' => 'pdf']) : null,
        ]);
    }

    /**
     * The KVKK application form (posted to FormController::kvkk). A response
     * that carries the visitor's own message, errors or input is personal.
     */
    private function applicationForm(Request $request, ?Page $page): Response
    {
        $response = response()->view('pages.legal.kvkk-request', [
            'pageName' => 'kvkk-request',
            'page' => $page,
        ]);

        $session = $request->hasSession() ? $request->session() : null;

        if ($session && ($session->has('status') || $session->has('errors') || $session->hasOldInput())) {
            $response->header('X-Page-Kind', 'private');
        }

        return $response;
    }

    /**
     * The numbered headings of the body for the table of contents: the
     * number stays in the text, the list numbers itself.
     *
     * @return list<array{title: string, id: string}>
     */
    private function sections(string $body): array
    {
        if ($body === '') {
            return [];
        }

        $document = HTMLDocument::createEmpty();
        $root = $document->createElement('body');
        $document->appendChild($root);
        $root->innerHTML = $body;

        $sections = [];

        foreach ($root->querySelectorAll('h2[id]') as $heading) {
            $title = trim((string) preg_replace('/\s+/u', ' ', (string) $heading->textContent));

            $sections[] = [
                'title' => (string) preg_replace('/^\d+\.\s*/u', '', $title),
                'id' => (string) $heading->getAttribute('id'),
            ];
        }

        return $sections;
    }

    /** “16 Aralık 2026”: the label written with the text, else its effective date. */
    private function updated(Page $page): string
    {
        if (filled($page->updated_label)) {
            return (string) $page->updated_label;
        }

        return date_text($page->effective_at ?? $page->updated_at);
    }

    /**
     * The version history rows (version, date, change) in the page's
     * language; a text without history shows its current version.
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function history(Page $page): array
    {
        $locale = app()->getLocale();
        $pick = fn (mixed $value): string => (string) (is_array($value) ? ($value[$locale] ?? $value['tr'] ?? '') : $value);

        $rows = array_map(fn (array $entry): array => [
            (string) ($entry['version'] ?? ''),
            $pick($entry['date'] ?? ''),
            $pick($entry['note'] ?? ''),
        ], array_values(array_filter((array) $page->history, 'is_array')));

        if ($rows === []) {
            $rows[] = [(string) $page->version, $this->updated($page), (float) $page->version < 1 ? __('İlk taslak') : __('İlk yayın')];
        }

        return $rows;
    }

    /**
     * A safety data sheet link (?gbf=<sheet>) stays only while its file is
     * there; otherwise the cell says the sheet is being prepared.
     */
    private function withoutMissingSheets(string $body): string
    {
        /* A sheet that is not there yet has no version and no date either. */
        $body = (string) preg_replace_callback(
            '#<tr\b(?:(?!</tr>).)*[?&]gbf=('.SafetySheets::NAME.')"(?:(?!</tr>).)*</tr>#s',
            fn (array $match): string => SafetySheets::exists($match[1])
                ? $match[0]
                : (string) preg_replace('#(<td\b[^>]*>)[^<]+(</td>)#', '$1–$2', $match[0]),
            $body,
        );

        return (string) preg_replace_callback(
            '#<a\b[^>]*href="[^"]*[?&]gbf=('.SafetySheets::NAME.')"[^>]*>.*?</a>#s',
            fn (array $match): string => SafetySheets::exists($match[1])
                ? $match[0]
                : '<span class="text-secondary">'.e(__('Hazırlanıyor')).'</span>',
            $body,
        );
    }

    /**
     * The box under “Geri Çağırma ve Duyurular” says what is so now: the
     * text was written once, the notices come and go in the panel.
     */
    private function withRecallState(string $body): string
    {
        return (string) preg_replace_callback(
            '#(<h2 id="m4">.*?</h2>\s*)<div class="alert alert--success">.*?</div>\s*</div>#s',
            fn (array $match): string => $match[1].view('pages.legal.partials.recall-state', ['notices' => SafetyNotices::open()])->render(),
            $body,
            1,
        );
    }

    private function pdfPath(Page $page): string
    {
        return "legal/{$page->key}/{$page->version}/".app()->getLocale().'.pdf';
    }

    private function download(string $path, string $filename): Response
    {
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, $filename, ['Content-Type' => 'application/pdf']);
    }
}
