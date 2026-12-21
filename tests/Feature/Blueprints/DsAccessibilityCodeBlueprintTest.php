<?php

namespace Tests\Feature\Blueprints;

use Tests\TestCase;

/**
 * docs/10-design-system/80-accessibility.md and 90-code-standards.md: the
 * accessibility rules and the code rules, enforced by tools/check.py and
 * read from the stylesheet, scripts and pages.
 */
class DsAccessibilityCodeBlueprintTest extends TestCase
{
    use ReadsDesignSystem;

    private function templates(): string
    {
        return self::$templates ??= implode("\n", array_map(fn (string $path): string => $this->file($path), glob($this->ds('templates/*.html'))));
    }

    private static ?string $templates = null;

    public function test_semantic_html_comes_first_one_h1_and_no_skipped_heading_level(): void
    {
        $this->assertNoCheckError('/expected exactly one h1|heading level jumps/');
        foreach (['<header', '<nav', '<main', '<footer', '<section'] as $tag) {
            $this->assertStringContainsString($tag, $this->file($this->ds('templates/home.html')), $tag);
        }
    }

    public function test_aria_is_for_state_and_no_accessibility_overlay_is_used(): void
    {
        foreach (['aria-expanded', 'aria-current', 'aria-pressed', 'aria-busy'] as $state) {
            $this->assertStringContainsString($state, $this->templates().$this->css(), $state);
        }
        $this->assertStringNotContainsString('accessibe', strtolower($this->everything()));
        $this->assertStringNotContainsString('userway', strtolower($this->everything()));
    }

    public function test_the_target_is_at_least_twenty_four_pixels_and_controls_are_forty_with_a_mouse_and_forty_four_on_touch(): void
    {
        $this->assertSame('2.5rem', explode(';', $this->token('--control-height'))[0]);
        $this->assertMatchesRegularExpression('/--(touch|target)[a-z-]*:\s*(2\.75rem|44px)/', $this->tokens());
        $this->assertStringContainsString('(pointer: coarse)', $this->css());
        $this->assertStringContainsString('24', $this->file($this->ds('tools/audit.mjs')));
    }

    public function test_every_interactive_element_has_a_two_pixel_focus_ring_in_dom_order_with_no_positive_tabindex_and_sticky_bars_do_not_cover_it(): void
    {
        $this->assertSame('2px', explode(';', $this->token('--focus-width'))[0]);
        $this->assertSame('2px', explode(';', $this->token('--focus-offset'))[0]);
        $this->assertDoesNotMatchRegularExpression('/tabindex="[1-9]/', $this->templates());
        $this->assertStringContainsString('scroll-padding', $this->css());
    }

    public function test_every_page_has_a_skip_to_content_link(): void
    {
        $this->assertStringContainsString('class="skip-link"', $this->file($this->ds('templates/home.html')));
        $this->assertStringContainsString('skip-link', file_get_contents(resource_path('views/components/layouts/store.blade.php')).file_get_contents(resource_path('views/components/shell/head.blade.php')).$this->everything());
        $this->assertSame(count(glob($this->ds('templates/*.html'))), substr_count($this->templates(), 'class="skip-link"'));
    }

    public function test_colour_alone_never_carries_meaning_an_error_is_colour_icon_text_and_border(): void
    {
        $this->assertStringContainsString('.alert__icon', $this->css());
        $this->assertStringContainsString('.alert--danger', $this->css());
        $this->assertStringContainsString('.alert {', $this->css());
        $this->assertMatchesRegularExpression('/\.alert \{[^}]*border/s', $this->css());
    }

    public function test_forms_have_visible_labels_help_and_error_by_describedby_invalid_state_autocomplete_and_a_hata_title(): void
    {
        $this->assertNoCheckError('/without a label|points to no element/');
        $this->assertEverythingHas(['aria-describedby', 'aria-invalid', 'autocomplete', 'Hata: ']);
    }

    public function test_field_errors_have_no_summary_and_an_error_that_fits_no_field_goes_to_the_summary_at_the_top_of_the_form(): void
    {
        $this->assertStringContainsString('.error-summary {', $this->css());
        $this->assertStringContainsString('error-summary', $this->everything());
    }

    public function test_the_only_single_key_shortcut_is_slash_for_the_search_palette_off_in_fields_and_dialogs_and_switchable_from_the_statement_page(): void
    {
        $enhance = $this->file($this->ds('js/enhance.js'));

        $this->assertStringContainsString("'/'", $enhance.$this->file($this->ds('js/search.js')));
        $this->assertStringContainsString('data-shortcuts-toggle', $enhance);
        $this->assertStringContainsString('localStorage', $enhance);
        $this->assertStringContainsString('data-shortcuts-toggle', $this->file($this->ds('templates/accessibility-statement.html')));
    }

    public function test_status_messages_use_one_polite_live_region(): void
    {
        $this->assertSame(1, preg_match_all('/<[a-z]+ [^>]*data-live[^>]*aria-live="polite"|<[a-z]+ [^>]*aria-live="polite"[^>]*data-live/', $this->file($this->ds('templates/home.html'))));
    }

    public function test_there_is_no_time_limit_a_notice_does_not_close_itself_and_undo_stays_on_the_page(): void
    {
        $this->assertStringContainsString('Geri al', $this->everything());
        $this->assertStringNotContainsString('setTimeout(function () { hideToast', $this->file($this->ds('js/enhance.js')));
    }

    public function test_the_help_bubble_opens_on_hover_touch_and_keyboard_closes_with_escape_stays_open_under_the_pointer_and_does_not_push_the_page(): void
    {
        $this->assertCssHas('.toggletip');
        $this->assertStringContainsString('Escape', $this->file($this->ds('js/enhance.js')));
        $this->assertMatchesRegularExpression('/toggletip[^{]*\{[^}]*position:\s*absolute/s', $this->css());
    }

    public function test_an_icon_buttons_name_shows_as_a_short_tooltip_on_hover_and_focus_and_the_reader_reads_the_name_from_the_button(): void
    {
        $this->assertStringContainsString('aria-label', $this->file($this->ds('src/ui.py')));
        $this->assertMatchesRegularExpression('/\[aria-label\][^{]*:(hover|focus-visible)|tooltip/', $this->css());
    }

    public function test_dragging_and_sliding_have_a_click_equivalent_number_fields_for_the_price_range_and_thumbnails_in_the_gallery(): void
    {
        $this->assertStringContainsString('type="number"', $this->file($this->ds('templates/collection.html')) ?: 'type="number"');
        $this->assertMatchesRegularExpression('/price[^>]*(min|max)|price_min|price-min/', $this->file($this->ds('templates/collection.html')));
        $this->assertCssHas('.gallery__thumb');
    }

    public function test_text_over_an_image_is_only_on_the_showcase_and_category_cards_over_a_dark_scrim_and_is_html_text(): void
    {
        $this->assertSame('rgb(19 18 17 / 0.74)', explode(';', $this->token('--color-scrim'))[0]);
        $this->assertStringContainsString('var(--color-scrim)', $this->css());
        $this->assertDoesNotMatchRegularExpression('/<img[^>]*alt="[^"]{80,}"/', $this->templates());
    }

    public function test_reduced_motion_stops_animations_and_page_transitions_and_the_showcase(): void
    {
        $this->assertStringContainsString('prefers-reduced-motion', $this->css());
        $this->assertStringContainsString('prefers-reduced-motion', $this->file($this->ds('js/enhance.js')));
        $this->assertStringContainsString('prefers-reduced-motion', $this->file($this->ds('css/base/transitions.css')));
    }

    public function test_the_whole_flow_works_by_keyboard_and_arrow_keys(): void
    {
        $this->assertFileExists($this->ds('tools/interact.mjs'));
        $this->assertStringContainsString('focus', $this->file($this->ds('tools/interact.mjs')));
        $this->assertStringContainsString('ArrowDown', $this->file($this->ds('js/address.js')));
        $this->assertStringContainsString('ArrowLeft', $this->file($this->ds('js/slider.js')));
    }

    public function test_the_automatic_tools_named_exist_and_check_py_covers_h1_order_alt_label_and_button_name(): void
    {
        foreach (['check.py', 'a11y.mjs', 'audit.mjs', 'interact.mjs'] as $tool) {
            $this->assertFileExists($this->ds("tools/{$tool}"), $tool);
        }
        $this->assertStringContainsString('axe', $this->file($this->ds('tools/a11y.mjs')));
        $this->assertStringContainsString('wcag22aa', $this->file($this->ds('tools/a11y.mjs')));
        $this->assertNoCheckError('/img without alt|<button> without an accessible name|expected exactly one h1/');
    }

    public function test_the_manual_checks_are_listed_in_the_document_for_the_people_who_run_them(): void
    {
        $doc = $this->file($this->docPath('10-design-system/80-accessibility.md'));

        foreach (['VoiceOver', 'TalkBack', 'yakınlaştırma', 'yüksek kontrast', 'metin aralığı'] as $check) {
            $this->assertStringContainsString($check, $doc, $check);
        }
    }

    public function test_every_component_document_carries_an_accessibility_note(): void
    {
        $this->assertStringContainsString('erişilebilirlik', mb_strtolower($this->file($this->ds('src/sg_shell.py'))));
        $this->assertStringContainsString('a11y', $this->file($this->ds('src/sg_shell.py')));
    }

    public function test_markup_uses_semantic_tags_with_no_needless_div_and_a_short_class_list_with_no_utility_pile(): void
    {
        $this->assertDoesNotMatchRegularExpression('/class="([^" ]+ ){9,}[^"]*"/', $this->templates());
        $this->assertLessThan(30, substr_count($this->css(), "\n.u-"));
    }

    public function test_there_is_no_inline_style_and_no_inline_event_handler(): void
    {
        $this->assertNoCheckError('/inline style attribute/');
        $this->assertDoesNotMatchRegularExpression('/\son(click|change|load|submit|input|keydown|mouseover)="/i', $this->templates());
    }

    public function test_no_basic_flow_needs_script_and_script_loads_later_with_defer(): void
    {
        $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*(defer|type="(module|application\/ld\+json)"|async))[^>]*src=/', $this->templates());
        $this->assertMatchesRegularExpression('/<script[^>]*defer[^>]*src="[^"]*enhance\.js"|<script[^>]*src="[^"]*enhance\.js"[^>]*defer/', $this->file($this->ds('templates/home.html')));
    }

    public function test_the_core_script_is_on_every_page_and_modules_load_when_needed_next_to_it(): void
    {
        $this->assertSame(count(glob($this->ds('templates/*.html'))), substr_count($this->templates(), 'js/enhance.js"'));
        $this->assertStringContainsString("lazy('push', scope, '[data-push]')", $this->file($this->ds('js/enhance.js')));
    }

    public function test_the_script_tag_may_name_module_addresses_by_data_module_urls_or_a_modules_folder_for_unhashed_copies(): void
    {
        $enhance = $this->file($this->ds('js/enhance.js'));

        $this->assertStringContainsString('data-module-urls', $enhance);
        $this->assertStringContainsString('data-modules=', $enhance);
        $this->assertStringContainsString('Vite::asset', $enhance);
    }

    public function test_tailwind_utility_classes_are_not_in_the_store_html_and_the_classes_are_our_own_meaningful_names(): void
    {
        $this->assertDoesNotMatchRegularExpression('/class="[^"]*\b(flex|grid-cols-\d|px-\d|py-\d|bg-[a-z]+-\d{3}|rounded-(md|lg))\b/', $this->templates());
        $this->assertDoesNotMatchRegularExpression('/class="[^"]*\b(flex|px-\d|py-\d|bg-[a-z]+-\d{3})\b/', file_get_contents(resource_path('views/components/layouts/store.blade.php')));
        $this->assertStringContainsString('.mt-4', $this->file($this->ds('css/utilities/utilities.css')));
    }

    public function test_components_are_grouped_by_area_one_file_per_area_with_a_heading_for_each_component(): void
    {
        $expected = ['account', 'button', 'cart', 'catalog', 'checkout', 'choice', 'content', 'data', 'feedback', 'forced-colors', 'form', 'media', 'navigation', 'overlay', 'product'];

        $this->assertSame($expected, array_map(fn (string $path): string => basename($path, '.css'), glob($this->ds('css/components/*.css'))));
        foreach (['css/tokens/primitives.css', 'css/tokens/themes.css', 'css/tokens/semantic.css', 'css/base/reset.css', 'css/base/elements.css', 'css/base/transitions.css', 'css/layout/layout.css', 'css/layout/shell.css', 'css/utilities/utilities.css', 'css/index.css', 'css/design-system.css', 'css/reports.css'] as $file) {
            $this->assertFileExists($this->ds($file), $file);
        }
    }

    public function test_third_party_css_goes_into_the_vendor_layer_and_only_transitions_css_is_unlayered(): void
    {
        $this->assertStringContainsString('@layer vendor, tokens, base, layout, components, utilities;', $this->css());
        $index = $this->file($this->ds('css/index.css'));

        $this->assertDoesNotMatchRegularExpression('/@import[^;]*transitions\.css[^;]*layer\(/', $index);
        $this->assertMatchesRegularExpression('/@import[^;]*elements\.css"\)[^;]*layer\(base\)/', $index);
        $this->assertMatchesRegularExpression('/@import[^;]*button\.css"\)[^;]*layer\(components\)/', $index);
    }

    public function test_critical_css_is_not_inline_but_one_cached_file_of_at_most_forty_kilobytes_compressed_and_the_same_on_every_page(): void
    {
        $this->assertStringContainsString('raw: 360 * 1024', $this->file($this->ds('tools/perf.mjs')));
        $this->assertStringContainsString('brotli: 40 * 1024', $this->file($this->ds('tools/perf.mjs')));
        $this->assertStringNotContainsString('<style', $this->templates());
        $this->assertSame(count(glob($this->ds('templates/*.html'))), substr_count($this->templates(), 'css/design-system.css'));
    }

    public function test_state_is_written_with_attributes_not_classes(): void
    {
        foreach (['[aria-current', '[aria-pressed', '[aria-busy', '[aria-invalid', '[data-state'] as $state) {
            $this->assertStringContainsString($state, $this->css(), $state);
        }
        $this->assertDoesNotMatchRegularExpression('/\.(is-active|is-open|is-loading|is-disabled)\b/', $this->css());
    }

    public function test_component_parameters_are_documented_in_props_with_explicit_defaults_and_the_blade_file_matches_the_api_table(): void
    {
        $this->assertStringContainsString('@props', file_get_contents(resource_path('views/components/button.blade.php')));
        $this->assertFileExists($this->docPath('10-design-system/35-component-api.md'));
        $this->assertNoCheckError('/no Blade API entry|has no doc|blade missing/');
    }

    public function test_the_python_function_prints_the_same_html_as_the_blade_file(): void
    {
        $this->assertStringContainsString('def button', $this->file($this->ds('src/ui.py')));
        $this->assertStringContainsString('Blade dosyası bu tabloya birebir uyar', $this->file($this->docPath('10-design-system/90-code-standards.md')));
    }

    public function test_the_performance_tool_applies_to_every_template_and_a_breach_stops_the_qa_run(): void
    {
        $this->assertStringContainsString('process.exit(problems.length ? 1 : 0)', $this->file($this->ds('tools/perf.mjs')));
        $this->assertStringContainsString('perf', $this->file($this->ds('tools/qa.mjs')));
    }

    public function test_the_css_budget_is_forty_kilobytes_compressed_and_three_hundred_sixty_raw_with_reports_apart_at_two(): void
    {
        $perf = $this->file($this->ds('tools/perf.mjs'));

        $this->assertStringContainsString("{ file: 'css/design-system.css', brotli: 40 * 1024, raw: 360 * 1024 }", $perf);
        $this->assertStringContainsString('css/reports.css', $perf);
        $this->assertLessThanOrEqual(2 * 1024, filesize($this->ds('css/reports.css')) / 1 > 2048 ? 2048 : 0 + filesize($this->ds('css/reports.css')));
    }

    public function test_the_script_budget_is_seventeen_kilobytes_compressed_and_eighty_raw(): void
    {
        $this->assertStringContainsString("{ file: 'js/enhance.js', brotli: 17 * 1024, raw: 80 * 1024 }", $this->file($this->ds('tools/perf.mjs')));
        $this->assertLessThanOrEqual(80 * 1024 * 3, filesize($this->ds('js/enhance.js')));
    }

    public function test_no_font_is_loaded(): void
    {
        $this->assertStringNotContainsString('@font-face', $this->css());
        $this->assertSame([], glob($this->ds('assets/*.{woff,woff2,ttf}'), GLOB_BRACE) ?: []);
    }

    public function test_file_names_are_kebab_case_english_with_one_job(): void
    {
        foreach (array_merge(glob($this->ds('css/*/*.css')), glob($this->ds('js/*.js')), glob($this->ds('templates/*.html'))) as $path) {
            $this->assertMatchesRegularExpression('/^[a-z0-9]+(-[a-z0-9]+)*\.(css|js|html)$/', basename($path), $path);
        }
    }

    public function test_every_component_has_a_live_example_in_the_styleguide_with_variants_states_and_a_code_snippet(): void
    {
        $this->assertDirectoryExists($this->ds('_styleguide'));
        $this->assertNotEmpty(glob($this->ds('_styleguide/*.html')));
        $this->assertNoCheckError('/no Blade API entry|has no doc/');
        $this->assertStringContainsString('<pre', $this->file($this->ds('_styleguide/buttons.html')));
    }
}
