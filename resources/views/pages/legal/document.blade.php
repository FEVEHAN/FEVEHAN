@php
    /*
     * A legal text (pages_legal.py › legal_doc; decision 0093), from
     * App\Http\Controllers\Content\LegalController. Above the text: the last
     * update and version, the draft notice while the version is below 1.0,
     * and “Kısaca”, the text in four plain sentences (the text itself is what
     * binds, and says so). Beside the text on a desktop, folded above it on a
     * phone: the table of contents, marking the section being read
     * (<x-layouts.document>). Below: the version history, print and, when
     * the version has a PDF, the download.
     *
     * $page: the Page (title, description, lead); $body: the cleaned text;
     * $sections: its numbered headings; $summary: the “Kısaca” items (icon,
     * title, text); $updated, $isDraft, $history (rows), $pdfUrl.
     *
     * A page of its own extends this view and adds:
     * - before: what must be read before the text (product safety: emergency),
     * - prose: a text written by the view instead of $body (the company
     *   registry; it sets $sections too),
     * - after: what follows the text (pre-information: the withdrawal form).
     */
    $title = $page->title;
    $crumbs = [[__('Ana Sayfa'), route('home')], \App\Domain\Content\LegalSchema::crumb($pageName), [$title, null]];
@endphp
<x-layouts.store :title="$title" :description="$page->description" current="explore">
<x-slot:head><x-json-ld :data="\App\Domain\Content\LegalSchema::for($pageName, $title, $page->description, $page)" /></x-slot:head>
<x-page-header :title="$title" :description="$page->lead" :crumbs="$crumbs" />
<x-layouts.document :sections="$sections">
<x-slot:intro>
<p class="byline"><span>{{ __('Son güncelleme: :date', ['date' => $updated]) }}</span><span>{{ __('Sürüm :version', ['version' => $page->version]) }}</span></p>
@if ($isDraft)
<x-alert kind="warning" :title="__('Taslak Metin')">{{ __('Bu metin taslaktır; yayından önce hukuki kontrolden geçirilecektir.') }}</x-alert>
@endif
@if ($summary !== [])
<section class="stack stack--sm" aria-labelledby="brief"><h2 class="title-sm" id="brief">{{ __('Kısaca') }}</h2><x-value-list :items="$summary" pair tiles /><p class="text-xs text-secondary">{{ __('Bu özet kolay okumanız içindir; bağlayıcı olan aşağıdaki metindir.') }}</p></section>
@endif
@yield('before')
</x-slot:intro>
@hasSection('prose')
@yield('prose')
@else
{{ $body }}
@endif
<x-slot:after>
@yield('after')
<x-accordion-item :title="__('Sürüm Geçmişi')"><x-table :caption="__('Sürüm Geçmişi')" :columns="[__('Sürüm'), __('Tarih'), __('Değişiklik')]" :rows="$history" :id="$pageName.'-versions'" /></x-accordion-item>
<div class="cluster no-print"><x-button icon-start="printer" class="js-only" data-print>{{ __('Yazdır') }}</x-button>@if ($pdfUrl)<x-button variant="tertiary" icon-start="download" :href="$pdfUrl">{{ __('PDF Olarak İndir') }}</x-button>@endif</div>
</x-slot:after>
</x-layouts.document>
</x-layouts.store>
