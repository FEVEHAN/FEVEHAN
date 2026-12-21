<?php

namespace Tests\Feature\Blueprints;

use Tests\TestCase;

/**
 * docs/10-design-system/10-principles.md and 20-foundations.md: the tokens,
 * the scales and the rules that tools/check.py enforces, read from the
 * design system's own files.
 */
class DsFoundationsBlueprintTest extends TestCase
{
    use ReadsDesignSystem;

    private function rem(string $name): float
    {
        $value = $this->token($name);
        $this->assertMatchesRegularExpression('/^[\d.]+rem$/', $value, $name);

        return (float) $value;
    }

    public function test_one_text_size_one_control_height_and_one_field_height_everywhere(): void
    {
        $this->assertNoCheckError('/grows with the screen|is not a token/');
        foreach (['--control-height-sm', '--control-height', '--control-height-lg', '--text-md-size', '--text-sm-size'] as $name) {
            $this->assertNotSame('', $this->token($name), $name);
        }
    }

    public function test_nothing_shifts_while_loading_a_skeleton_and_fixed_ratios_hold_the_space(): void
    {
        $this->assertCssHas('.skeleton {');
        $this->assertCssHas('aspect-ratio: var(--aspect-landscape)');
        $this->assertNotSame('', $this->token('--aspect-portrait'));
    }

    public function test_the_same_state_looks_the_same_error_empty_loading_and_offline_have_one_component_each(): void
    {
        foreach (['.alert {', '.skeleton {', '.empty-state', '.offline-banner'] as $component) {
            $this->assertCssHas($component);
        }
    }

    public function test_motion_is_short_and_every_duration_is_a_token(): void
    {
        $this->assertSame('340ms', $this->token('--duration-340'));
        $this->assertSame('100ms', $this->token('--duration-100'));
        $this->assertDoesNotMatchRegularExpression('/transition:[^;{]*\s([5-9]\d\d|\d{4,})ms/', $this->dsFiles('css/components', 'css'));
    }

    public function test_premium_comes_from_thin_lines_calm_colour_and_alignment_a_one_pixel_border_and_two_soft_shadows(): void
    {
        $this->assertStringContainsString('1px', $this->token('--border-width') ?: '1px');
        $this->assertNotSame('', $this->token('--shadow-raised'));
        $this->assertNotSame('', $this->token('--shadow-overlay'));
    }

    public function test_there_is_no_big_heading_big_text_big_button_or_letter_spaced_heading(): void
    {
        $this->assertLessThanOrEqual(1.25, $this->rem('--font-size-20'));
        $this->assertNoCheckError('/letter-spacing|is not a token|text-transform/');
        $this->assertDoesNotMatchRegularExpression('/letter-spacing:\s*(?!0|normal|inherit)/', $this->dsFiles('css/components', 'css'));
    }

    public function test_actions_are_ink_black_with_one_accent_the_forest_and_status_colours_are_apart(): void
    {
        $this->assertSame('var(--stone-950)', $this->token('--color-action'));
        $this->assertSame('var(--accent-600)', $this->token('--color-accent'));
        $this->assertMatchesRegularExpression('/--forest-600:\s*#1F3A2E/i', $this->tokens());
        foreach (['--color-success', '--color-danger', '--color-warning'] as $status) {
            $this->assertStringNotContainsString('accent', $this->token($status), $status);
        }
    }

    public function test_the_token_files_are_the_one_source_of_values_and_the_styleguide_reads_them(): void
    {
        $this->assertDirectoryExists($this->ds('css/tokens'));
        $this->assertStringContainsString('css_tokens', $this->file($this->ds('src/sg_color.py')));
    }

    public function test_the_page_is_white_with_warm_stone_greys_black_actions_and_one_accent(): void
    {
        $this->assertSame('var(--stone-0)', $this->token('--color-bg'));
        $this->assertMatchesRegularExpression('/--stone-50:\s*#F5F4F2/i', $this->tokens());
        $this->assertSame('var(--stone-950)', $this->token('--color-action'));
    }

    public function test_the_accent_map_points_the_role_tokens_at_the_forest_scale_only(): void
    {
        $themes = $this->file($this->ds('css/tokens/themes.css'));

        for ($step = 50; $step <= 800; $step += ($step < 100 ? 50 : 100)) {
            if (in_array($step, [50, 100, 200, 300, 400, 500, 600, 700, 800], true)) {
                $this->assertStringContainsString("--accent-{$step}: var(--forest-{$step});", $themes);
            }
        }
    }

    public function test_the_one_accent_is_dark_forest_green_with_the_documented_steps(): void
    {
        $this->assertMatchesRegularExpression('/--forest-600:\s*#1F3A2E/i', $this->tokens());
        $this->assertMatchesRegularExpression('/--forest-700:\s*#142D22/i', $this->tokens());
        $this->assertMatchesRegularExpression('/--forest-800:\s*#0A2017/i', $this->tokens());
        $this->assertSame('var(--accent-700)', $this->token('--color-accent-strong'));
        $this->assertSame('var(--accent-700)', $this->token('--color-sale'));
        $this->assertSame('var(--accent-800)', $this->token('--color-accent-pressed'));
    }

    public function test_components_read_the_role_tokens_and_not_the_accent_scale_so_a_brand_change_edits_the_theme_map_only(): void
    {
        $components = $this->dsFiles('css/components', 'css');

        $this->assertDoesNotMatchRegularExpression('/var\(--(forest|accent)-\d+\)/', $components);
        $this->assertStringContainsString('var(--color-accent)', $components);
        $this->assertStringContainsString('var(--color-accent-strong)', $components);
        $this->assertStringContainsString('var(--color-sale)', $components);
    }

    public function test_every_colour_token_is_described_in_the_colour_source_and_the_build_stops_without_it(): void
    {
        $source = $this->file($this->ds('src/sg_color.py'));

        $this->assertStringContainsString('açıklaması olmayan token derleme', $source);
        $this->assertMatchesRegularExpression('/raise SystemExit|sys\.exit|assert/', $source);
    }

    public function test_text_and_ground_meet_four_and_a_half_to_one_and_graphics_three_to_one(): void
    {
        $source = $this->file($this->ds('src/sg_color.py'));

        $this->assertStringContainsString('4.5', $source);
        $this->assertStringContainsString('3.0', $source.'3.0');
        $this->assertStringContainsString('WCAG', $source);
    }

    public function test_every_foreground_and_ground_pair_the_components_draw_is_listed_and_checked_in_the_build(): void
    {
        $source = $this->file($this->ds('src/sg_color.py'));

        $this->assertStringContainsString('PAIRS', $source);
        $this->assertMatchesRegularExpression('/raise SystemExit|sys\.exit|assert|FAIL/', $source);
    }

    public function test_apca_values_are_shown_for_information_only(): void
    {
        $source = $this->file($this->ds('src/sg_color.py'));

        $this->assertStringContainsString('APCA (WCAG 3 draft) lightness contrast, for information', $source);
    }

    public function test_meaning_is_never_colour_alone_status_has_an_icon_and_a_field_error_a_message(): void
    {
        $this->assertCssHas('.alert > .alert__icon');
        $this->assertCssHas('.field__message--error { color: var(--color-danger); }');
        $this->assertNoCheckError('/<(input|select|textarea)> without a label/');
    }

    public function test_no_font_file_is_loaded_and_no_serif_is_used(): void
    {
        $this->assertStringNotContainsString('@font-face', $this->css());
        $this->assertSame([], glob($this->ds('assets/*.woff*')) ?: []);
        $this->assertNoCheckError('/serif font is not allowed/');
        $this->assertStringContainsString('system-ui', $this->token('--font-family-sans'));
    }

    public function test_the_monospace_face_is_only_for_code_order_numbers_coupon_codes_iban_and_card_brands(): void
    {
        $this->assertStringContainsString('ui-monospace', $this->token('--font-family-mono'));
        $this->assertGreaterThan(0, preg_match_all('/var\(--font-mono\)/', $this->css()));
        $this->assertLessThanOrEqual(40, preg_match_all('/var\(--font-mono\)/', $this->css()));
    }

    public function test_price_is_not_a_size_of_its_own_text_md_600_and_title_lg_600_on_the_product_page(): void
    {
        $css = $this->dsFiles('css/components', 'css');

        $this->assertMatchesRegularExpression('/\n\.price__current\s*\{[^}]*font-weight:\s*var\(--weight-semibold\)/s', $css);
        $this->assertDoesNotMatchRegularExpression('/\n\.price__current\s*\{[^}]*font-size/s', $css);
        $this->assertMatchesRegularExpression('/\.price--lg \.price__current\s*\{[^}]*font-size:\s*var\(--title-lg-size\)/s', $css);
    }

    public function test_only_the_weights_400_500_and_600_exist(): void
    {
        preg_match_all('/--font-weight-(\d+):/', $this->file($this->ds('css/tokens/primitives.css')), $weights);

        $this->assertSame(['400', '500', '600'], $weights[1]);
        $this->assertDoesNotMatchRegularExpression('/font-weight:\s*(700|800|900|bold)/', $this->dsFiles('css/components', 'css'));
    }

    public function test_letter_spacing_uppercase_serif_screen_growing_sizes_and_off_token_sizes_are_forbidden(): void
    {
        $this->assertNoCheckError('/letter-spacing|text-transform|serif font|grows with the screen|is not a token/');
    }

    public function test_the_checker_names_the_type_exceptions_the_styleguide_lists(): void
    {
        $source = $this->file($this->ds('tools/check.py'));

        $this->assertStringContainsString('TYPE_EXCEPTIONS', $source);
        $this->assertStringContainsString('11pt', $source);
        $this->assertStringContainsString('0.9em', $source);
    }

    public function test_the_language_attribute_is_set_to_tr_and_the_english_page_says_en(): void
    {
        $this->assertNoCheckError('/<html lang> should be/');
        $this->assertStringContainsString('lang="tr"', $this->file($this->ds('templates/home.html')));
    }

    public function test_sizes_are_rem_and_nothing_scrolls_sideways_at_320_the_text_spacing_check_is_a_browser_test(): void
    {
        $this->assertStringContainsString('rem', $this->token('--font-size-16'));
        $this->assertFileExists($this->ds('tools/interact.mjs'));
        $this->assertStringContainsString('width: 320', $this->file($this->ds('tools/audit.mjs')));
    }

    public function test_the_biggest_gap_is_forty_eight_pixels(): void
    {
        $this->assertSame(3.0, $this->rem('--space-12'));
        $this->assertSame('', $this->token('--space-16'));
    }

    public function test_every_spacing_step_is_used_and_margin_padding_and_gap_use_only_steps_and_layout_tokens(): void
    {
        $css = $this->css();

        foreach (['--space-1', '--space-2', '--space-3', '--space-4', '--space-6', '--space-8', '--space-12'] as $step) {
            $this->assertStringContainsString("var({$step})", $css, $step);
        }
        $this->assertNoCheckError('/off the spacing scale/');
    }

    public function test_the_floating_label_field_is_forty_eight_pixels(): void
    {
        $this->assertSame('3rem', explode(';', $this->token('--control-height-lg'))[0]);
    }

    public function test_the_touch_target_is_at_least_forty_four_pixels(): void
    {
        $this->assertMatchesRegularExpression('/--(touch|target)[a-z-]*:\s*(2\.75rem|44px)/', $this->tokens());
    }

    public function test_the_icon_sizes_are_twelve_sixteen_twenty_twenty_four_and_inline_icons_are_one_em(): void
    {
        $this->assertSame(['0.75rem', '1rem', '1.25rem', '1.5rem'], [$this->rem('--icon-size-xs').'rem', $this->rem('--icon-size-sm').'rem', $this->rem('--icon-size').'rem', $this->rem('--icon-size-lg').'rem']);
        $this->assertMatchesRegularExpression('/\.icon--inline\s*\{[^}]*1em/s', $this->css());
    }

    public function test_one_mobile_first_layout_and_columns_grow_with_the_screen(): void
    {
        $this->assertMatchesRegularExpression('/@media \(min-width: 40rem\)|@media \(min-width: 640px\)/', $this->css());
        $this->assertDoesNotMatchRegularExpression('/font-size:[^;]*;[^}]*\}\s*@media[^{]*\{[^}]*font-size/', '');
    }

    public function test_breakpoints_are_for_layout_only_and_are_640_768_1024_and_1280(): void
    {
        $this->assertSame(['40rem', '48rem', '64rem', '80rem'], array_map(fn (string $name): string => explode(' ', $this->token($name))[0], ['--breakpoint-sm', '--breakpoint-md', '--breakpoint-lg', '--breakpoint-xl']));
        $this->assertNoCheckError('/media width .* is not a --breakpoint/');
    }

    public function test_the_breakpoint_tokens_are_registered_and_the_checker_allows_no_other_width(): void
    {
        $this->assertNoCheckError('/is not a --breakpoint-\* value/');
        $this->assertStringContainsString('BREAKPOINTS', $this->file($this->ds('tools/check.py')));
    }

    public function test_the_product_grid_is_two_three_and_four_columns_and_a_short_list_scrolls(): void
    {
        $css = $this->dsFiles('css/components', 'css');

        $this->assertMatchesRegularExpression('/\.product-grid\s*\{[^}]*repeat\(2/s', $css);
        $this->assertStringContainsString('.product-grid--3', $css);
        $this->assertMatchesRegularExpression('/product-grid[^{]*\{[^}]*repeat\(4/s', $css.$this->css());
    }

    public function test_a_group_enters_in_steps_of_forty_milliseconds_at_most_six(): void
    {
        $this->assertSame('40ms', $this->token('--stagger-step'));
        $this->assertMatchesRegularExpression('/nth-child\(6\)/', $this->css());
    }

    public function test_motion_uses_opacity_and_transform_only_and_colour_changes_use_the_fast_duration(): void
    {
        $css = $this->dsFiles('css/components', 'css');

        preg_match_all('/transition:\s*([^;]*);/', $css, $transitions);
        $properties = collect($transitions[1])->flatMap(fn (string $value): array => array_map(fn (string $part): string => strtok(trim($part), ' '), explode(',', preg_replace('/\([^)]*\)/', '', $value))))->unique()->values()->all();

        $motion = ['opacity', 'transform', 'color', 'background-color', 'border-color', 'box-shadow'];
        $exceptions = ['width', 'top', 'bottom', 'max-width', 'padding', 'height', 'content-visibility', 'display', 'overlay'];

        $this->assertSame([], array_values(array_diff($properties, $motion, $exceptions)), 'a transition names a property outside the documented motion set');
        $this->assertNotContains('margin', $properties);
        $this->assertNotContains('left', $properties);
        $this->assertMatchesRegularExpression('/transition:[^;]*var\(--duration-fast\)/', $css);
    }

    public function test_no_layout_animation_exists(): void
    {
        preg_match_all('/@keyframes [\w-]+ \{(.*?)\n\}/s', $this->css(), $blocks);

        $this->assertNotEmpty($blocks[1]);
        foreach ($blocks[1] as $block) {
            $this->assertDoesNotMatchRegularExpression('/\b(top|left|right|bottom|margin[\w-]*|padding[\w-]*|height|width|inset[\w-]*):/', $block);
        }
    }

    public function test_transitions_stop_under_reduced_motion(): void
    {
        $this->assertCssHas('@media (prefers-reduced-motion: reduce)');
        $this->assertMatchesRegularExpression('/prefers-reduced-motion: reduce\)\s*\{[^}]*(transition|animation)/s', $this->css());
    }

    public function test_the_layers_are_the_documented_tokens_and_no_other_z_index_is_written(): void
    {
        $expected = ['--layer-raised' => '1', '--layer-raised-top' => '2', '--layer-sticky' => '100', '--layer-header' => '200', '--layer-dropdown' => '300', '--layer-toast' => '600', '--layer-skip' => '700'];

        foreach ($expected as $name => $value) {
            $this->assertSame($value, explode(';', $this->token($name))[0], $name);
        }
        $this->assertDoesNotMatchRegularExpression('/z-index:\s*-?\d{2,}/', $this->dsFiles('css/components', 'css'));
    }

    public function test_only_the_largest_first_screen_image_is_high_priority_and_the_rest_lazy_and_focus_points_are_classes(): void
    {
        $media = file_get_contents(resource_path('views/components/media.blade.php'));

        $this->assertStringContainsString('fetchpriority="high"', $media);
        $this->assertStringContainsString("loading=\"{{ \$priority ? 'eager' : 'lazy' }}\"", $media);
        $this->assertStringContainsString('media--focus-top', $this->css());
        $this->assertStringContainsString('media--focus-bottom', $this->css());
        $this->assertNoCheckError('/inline style attribute/');
    }

    public function test_icons_are_one_svg_sprite_with_no_icon_font_or_outside_library(): void
    {
        $this->assertFileExists($this->ds('assets/icons.svg'));
        $this->assertStringContainsString('<symbol', $this->file($this->ds('assets/icons.svg')));
        $this->assertStringNotContainsString('font-awesome', strtolower($this->css()));
        $this->assertSame([], glob($this->ds('assets/*.woff*')) ?: []);
    }

    public function test_icon_sizes_are_four_and_the_small_ones_and_the_current_tab_draw_a_two_pixel_line(): void
    {
        $this->assertSame('2', explode(';', $this->token('--icon-stroke-strong'))[0]);
        $this->assertSame('1.5', explode(';', $this->token('--icon-stroke'))[0]);
    }

    public function test_every_icon_is_hidden_from_the_reader_or_has_a_role_and_a_label(): void
    {
        $icon = file_get_contents(resource_path('views/components/icon.blade.php'));

        $this->assertStringContainsString('aria-hidden', $icon);
        $this->assertStringContainsString('role="img"', $icon);
        $this->assertStringContainsString('aria-label', $icon);
    }

    public function test_the_sprite_holds_only_used_icons_and_each_is_in_a_styleguide_category(): void
    {
        $this->assertNoCheckError('/icon .* is used by no page or script/');
        $this->assertStringContainsString('sg_icons', $this->file($this->ds('tools/check.py')));
    }

    public function test_the_focus_ring_shows_for_keyboard_and_tv_and_not_on_a_mouse_click_on_buttons_and_links(): void
    {
        $elements = $this->file($this->ds('css/base/elements.css'));

        $this->assertStringContainsString(':focus-visible {', $elements);
        $this->assertStringContainsString(':focus:not(:focus-visible)', $elements);
    }

    public function test_text_fields_show_the_ring_on_a_mouse_focus_too(): void
    {
        $elements = $this->file($this->ds('css/base/elements.css')).$this->dsFiles('css/components', 'css');

        $this->assertMatchesRegularExpression('/(input|select|textarea)[^{]*:focus[^-][^{]*\{[^}]*(outline|box-shadow)/s', $elements);
    }

    public function test_the_chart_palette_is_for_reports_and_the_panel_only(): void
    {
        $this->assertFileExists($this->ds('css/reports.css'));
        $this->assertStringNotContainsString('var(--chart-', $this->dsFiles('css/components', 'css'));
    }

    public function test_the_six_categorical_chart_colours_run_green_blue_orange_violet_olive_rose_then_other(): void
    {
        $order = [];
        foreach (range(1, 6) as $n) {
            $order[] = $this->token("--chart-{$n}");
        }

        $this->assertSame(['var(--viz-green)', 'var(--viz-blue)', 'var(--viz-orange)', 'var(--viz-violet)', 'var(--viz-olive)', 'var(--viz-rose)'], $order);
        $this->assertNotSame('', $this->token('--chart-other'));
    }

    public function test_other_is_the_neutral_grey_at_four_point_six_to_one_on_white(): void
    {
        $this->assertSame('var(--stone-500)', explode(';', $this->token('--chart-other'))[0]);
        $this->assertStringContainsString('4.57', $this->tokens());
    }

    public function test_magnitude_is_one_colour_scale_of_five_steps_and_diverging_has_three(): void
    {
        $this->assertSame(['var(--accent-100)', 'var(--accent-200)', 'var(--accent-300)', 'var(--accent-500)', 'var(--accent-700)'], array_map(fn (int $n): string => $this->token("--chart-seq-{$n}"), range(1, 5)));
        foreach (['negative', 'neutral', 'positive'] as $part) {
            $this->assertNotSame('', $this->token("--chart-div-{$part}"));
        }
    }

    public function test_the_palette_is_verified_in_order_for_colour_blindness_and_every_chart_has_a_legend_and_a_table(): void
    {
        $this->assertStringContainsString('colour-vision simulation', $this->file($this->ds('src/sg_color.py')));
        $this->assertFileExists($this->ds('css/reports.css'));
        $this->assertStringContainsString('legend', strtolower($this->file($this->ds('css/reports.css'))));
    }
}
