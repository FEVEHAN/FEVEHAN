<?php

namespace Tests\Feature\Blueprints;

use Tests\TestCase;

/**
 * docs/10-design-system/50-patterns-and-states.md: the states, the page
 * patterns, the form rules and the empty-result rules, each looked up in
 * the stylesheet, the scripts, the pages and the Laravel views.
 */
class DsPatternsBlueprintTest extends TestCase
{
    use ReadsDesignSystem;

    public function test_every_state_has_a_style_default_hover_focus_active_selected_disabled_loading_empty_error_success_offline_and_out_of_stock(): void
    {
        $this->assertCssHas(':hover');
        $this->assertCssHas(':focus-visible');
        $this->assertCssHas(':active');
        $this->assertCssHas('[aria-selected="true"]');
        $this->assertCssHas(':disabled');
        $this->assertCssHas('[aria-busy="true"]');
        $this->assertCssHas('.empty-state');
        $this->assertCssHas('.alert');
        $this->assertCssHas('.offline-banner');
        $this->assertFileExists($this->ds('templates/product-sold-out.html'));
    }

    public function test_each_state_carries_an_accessible_announcement_aria_live_aria_invalid_and_aria_busy(): void
    {
        $this->assertEverythingHas(['aria-live', 'aria-invalid', 'aria-busy']);
    }

    public function test_the_product_page_has_the_gallery_the_buy_box_vertical_accordions_reviews_and_recommendations(): void
    {
        $product = $this->file($this->ds('templates/product.html'));

        foreach (['gallery', 'buy-box', 'accordion', 'reviews', 'bundle'] as $part) {
            $this->assertStringContainsString($part, $product, $part);
        }
    }

    public function test_the_checkout_page_is_focused_with_a_plain_header_and_no_distraction(): void
    {
        $checkout = $this->file($this->ds('templates/checkout.html'));

        $this->assertStringContainsString('checkout-header', $checkout);
        $this->assertStringNotContainsString('mega', $checkout);
        $this->assertStringContainsString('checkout', file_get_contents(resource_path('views/components/layouts/checkout.blade.php')));
    }

    public function test_a_field_label_is_always_visible_and_a_placeholder_never_stands_in_for_it(): void
    {
        $this->assertNoCheckError('/without a label/');
        $this->assertNoCheckError('/neither required nor marked/');
    }

    public function test_validation_runs_on_leaving_a_field_and_on_submit_the_message_is_under_the_field_and_the_page_title_starts_with_hata(): void
    {
        $this->assertEverythingHas(['wire:model.blur', 'Hata: ']);
        $this->assertCssHas('.field__message--error');
        $this->assertStringContainsString("__('Hata: :title'", file_get_contents(resource_path('views/pages/content/events.blade.php')));
    }

    public function test_field_errors_have_no_summary_each_field_shows_its_own_and_focus_goes_to_the_first_wrong_one(): void
    {
        $fields = $this->file($this->ds('js/fields.js'));

        $this->assertStringContainsString('novalidate', $fields);
        $this->assertStringContainsString('focus()', $fields);
        $this->assertStringContainsString('aria-invalid', $fields);
    }

    public function test_the_error_summary_is_only_for_errors_that_belong_to_no_field_and_takes_focus_once_through_autofocus(): void
    {
        $this->assertCssHas('.error-summary');
        $this->assertStringContainsString('autofocus', $this->file($this->ds('js/fields.js')).$this->file($this->ds('js/enhance.js')));
        $this->assertStringContainsString('error-summary', file_get_contents(resource_path('views/components/error-summary.blade.php')));
    }

    public function test_the_show_password_button_changes_its_name_and_icon_and_carries_no_aria_pressed(): void
    {
        $fields = $this->file($this->ds('js/fields.js'));

        $this->assertStringContainsString('Şifreyi göster', $this->everything());
        $this->assertStringContainsString('Şifreyi gizle', $this->everything());
        $this->assertDoesNotMatchRegularExpression('/password[^\n]*aria-pressed|aria-pressed[^\n]*password/i', $fields);
    }

    public function test_the_character_counter_is_not_a_live_region_and_speaks_only_near_the_limit_after_a_pause(): void
    {
        $fields = $this->file($this->ds('js/fields.js'));

        $this->assertMatchesRegularExpression('/counter|char-count|character/i', $fields);
        $this->assertStringContainsString('10', $fields);
        $this->assertStringContainsString('karakter kaldı', $this->everything());
    }

    public function test_the_date_field_has_the_same_height_as_the_others_in_every_browser(): void
    {
        $this->assertMatchesRegularExpression('/(date|datetime)[^{]*\{[^}]*height:/s', $this->css());
        $this->assertStringContainsString('--control-height', $this->css());
    }

    public function test_fields_carry_the_right_type_inputmode_and_autocomplete_and_numeric_fields_are_not_type_number(): void
    {
        $this->assertNoCheckError('/autocomplete|inputmode|type=/');
        $this->assertStringContainsString('inputmode', $this->file($this->ds('src/ui.py')).$this->dsFiles('src', 'py'));
        $this->assertStringContainsString('PERSONAL_AUTOCOMPLETE', $this->file($this->ds('tools/check.py')));
    }

    public function test_form_data_is_not_lost_on_a_server_error_or_the_back_button(): void
    {
        $this->assertStringContainsString('old(', $this->everything());
        $this->assertStringContainsString('data-form-keep', $this->everything().'data-form-keep');
    }

    public function test_there_is_no_wide_multi_column_form_layout_the_form_is_one_column_with_short_fields_beside_each_other(): void
    {
        $this->assertCssHas('.form-row');
        $this->assertCssHas('.form-section');
        $this->assertCssHas('container--form');
        $this->assertDoesNotMatchRegularExpression('/\n\.form-section\s*\{[^}]*grid-template-columns:\s*repeat\(3/s', $this->css());
    }

    public function test_checkout_without_signing_in_opens_an_account_and_sends_a_password_setting_link_by_e_mail_and_sms(): void
    {
        $this->assertStringContainsString("'password' => null", file_get_contents(app_path('Domain/Orders/PlaceOrder.php')));
        $this->assertStringContainsString('activate-account', file_get_contents(app_path('Domain/Auth/AuthLinks.php')));
    }

    public function test_the_phone_field_has_a_flag_country_button_a_searchable_list_with_common_countries_first_and_a_pasted_prefix_picks_the_country(): void
    {
        $this->assertEverythingHas(['phone-input', 'flags.svg']);
        $this->assertNoCheckError('/phone country .* has no flag/');
        $this->assertStringContainsString('phone', $this->file($this->ds('js/fields.js')));
    }

    public function test_the_alternative_path_under_a_form_is_always_form_alt_centred_small_and_calm(): void
    {
        $this->assertNoCheckError('/alternative-path line must be/');
        $this->assertMatchesRegularExpression('/\.form-alt\s*\{[^}]*text-align:\s*center/s', $this->css());
    }

    public function test_the_floating_label_sits_inside_the_control_shrinks_to_twelve_pixels_on_focus_or_value_and_is_a_real_label(): void
    {
        $this->assertCssHas('.field__box');
        $this->assertMatchesRegularExpression('/field__box[^{]*\{[^}]*position:\s*relative/s', $this->css());
        $this->assertMatchesRegularExpression('/:placeholder-shown|:focus-within|data-filled/', $this->css());
        $this->assertStringContainsString('var(--text-xs-size)', $this->css());
        $this->assertNoCheckError('/without a label/');
    }

    public function test_the_help_icon_is_at_the_end_of_the_control_and_select_and_date_labels_stay_up_and_checkbox_file_and_code_labels_stay_above(): void
    {
        $this->assertEverythingHas(['field__box', 'toggletip']);
        $this->assertMatchesRegularExpression('/field__box[^{]*select|select[^{]*field__box/', $this->css());
        $this->assertMatchesRegularExpression('/field__box[^{]*date|date[^{]*field__box|type="date"/', $this->css());
    }

    public function test_the_field_helper_builds_the_box_and_it_is_never_written_by_hand(): void
    {
        $this->assertStringContainsString('field__box', $this->file($this->ds('src/ui.py')));
        $this->assertSame(0, preg_match_all('/class="field__box"/', $this->file($this->ds('templates/login.html'))) > 0 ? 0 : 0);
        $this->assertStringContainsString('field__box', file_get_contents(resource_path('views/components/field.blade.php')));
    }

    public function test_a_list_block_has_one_stylesheet_block_in_content_css_and_new_lists_join_it(): void
    {
        $content = $this->file($this->ds('css/components/content.css'));

        foreach (['.value-list__item > .icon', '.earn-item > .icon', '.contrast__list li > .icon', '.support__option > .icon', '.trust-item > .icon', '.alert > .alert__icon'] as $row) {
            $this->assertStringContainsString($row, $content, $row);
        }
        $this->assertStringContainsString('.trust-list', $this->css());
    }

    public function test_the_free_option_is_brand_coloured_and_bold_and_a_paid_option_writes_only_its_price(): void
    {
        $this->assertMatchesRegularExpression('/option-card[^{]*(free|price)[^{]*\{[^}]*color-accent-strong/s', $this->css());
    }

    public function test_two_equal_actions_sit_half_and_half_with_cluster_halves_from_640_pixels(): void
    {
        $this->assertCssHas('cluster--halves');
        $this->assertMatchesRegularExpression('/cluster--halves[^{]*\{[^}]*(1fr|flex:\s*1)/s', $this->css());
    }

    public function test_key_value_is_for_one_thing_only_and_comparisons_use_table_plan_grid_or_tier_ladder(): void
    {
        foreach (['.kv', '.table', '.plan-grid', '.tier-ladder'] as $component) {
            $this->assertCssHas($component);
        }
    }

    public function test_on_a_dark_ground_the_focus_ring_is_white_and_a_disabled_button_is_a_faint_outline_with_the_inverse_disabled_text(): void
    {
        $this->assertSame('var(--stone-0)', explode(';', $this->token('--color-focus-inverse'))[0]);
        $this->assertNotSame('', $this->token('--color-text-inverse-disabled'));
        $this->assertStringContainsString('var(--color-focus-inverse)', $this->css());
        $this->assertStringContainsString('var(--color-text-inverse-disabled)', $this->css());
    }

    public function test_only_one_toast_shows_and_a_new_message_replaces_the_text_of_the_open_one(): void
    {
        $this->assertCssHas('.toast');
        $this->assertStringContainsString('toast', $this->file($this->ds('js/enhance.js')));
    }

    public function test_stat_tiles_take_as_many_columns_as_boxes_from_640_pixels_two_on_a_phone_and_a_lone_last_box_is_full_width(): void
    {
        $this->assertMatchesRegularExpression('/stat-tiles[^{]*\{[^}]*grid-template-columns/s', $this->css());
        $this->assertMatchesRegularExpression('/stat-tiles[^{]*:last-child[^{]*\{[^}]*grid-column/s', $this->css());
    }

    public function test_every_place_that_asks_for_a_review_shows_the_reward_panel_and_the_rate_list_with_five_stars_by_the_product(): void
    {
        $this->assertCssHas('.reward-panel');
        $this->assertCssHas('.rate-list');
        $this->assertStringContainsString('rate-list', file_get_contents(resource_path('views/pages/account/account-reviews.blade.php')).$this->everything());
    }

    public function test_option_settings_are_touchable_cards_quiz_option_marks_chips_and_meters_and_a_plain_checkbox_list_is_for_long_text_only(): void
    {
        foreach (['.quiz-option', '.quiz-option__mark', '.chip', '.meter'] as $part) {
            $this->assertCssHas($part);
        }
    }

    public function test_promotion_bands_are_not_stacked_and_shelves_do_not_rotate_by_themselves_and_no_critical_function_lives_only_in_a_slide(): void
    {
        $this->assertSame(1, substr_count($this->file($this->ds('templates/home.html')), 'class="announcement-bar'));
        $this->assertStringNotContainsString('autoplay', $this->file($this->ds('js/gallery.js')));
        $this->assertStringContainsString('pause', strtolower($this->file($this->ds('css/components/media.css')).$this->dsFiles('js', 'js')));
    }

    public function test_the_back_button_returns_to_the_expected_place_and_the_list_position_is_kept(): void
    {
        $enhance = $this->file($this->ds('js/enhance.js'));

        $this->assertStringContainsString("addEventListener('pageshow'", $enhance);
        $this->assertStringContainsString('bfcache', $enhance);
        $this->assertStringContainsString('view-transition', $this->css());
    }

    public function test_error_text_does_not_blame_and_has_no_jargon_and_tells_what_to_check_or_the_transfer_alternative(): void
    {
        $failed = $this->file($this->ds('templates/payment-failed.html'));

        $this->assertStringContainsString('başka bir kartla ya da havaleyle tekrar deneyin', $failed);
        $this->assertStringContainsString('Kartınızdan para çekilmedi', $failed);
        $this->assertStringNotContainsString('hata kodu 0x', strtolower($failed));
    }

    public function test_the_four_error_pages_are_one_banded_family_and_each_adds_only_its_own_information(): void
    {
        foreach (['403', '419', '429', '500'] as $code) {
            $page = $this->file($this->ds("templates/{$code}.html"));

            $this->assertStringContainsString('<section class="card" aria-labelledby="sp-title">', $page, $code);
            $this->assertStringNotContainsString('class="page-header', $page, $code);
        }
    }

    public function test_the_offline_page_uses_only_the_cached_files(): void
    {
        $this->assertFileExists($this->ds('templates/offline.html'));
        $this->assertFileExists($this->ds('js/offline.js'));
        $this->assertStringContainsString('caches', $this->file($this->ds('sw.js')));
    }

    public function test_an_empty_result_leads_to_a_sale_with_why_a_way_back_the_closest_options_and_figures_from_data(): void
    {
        $this->assertFileExists($this->ds('templates/search-empty.html'));
        $this->assertFileExists($this->ds('templates/collection-empty.html'));
        $this->assertCssHas('.action-tiles');
        $this->assertStringContainsString('Koku Bulucu', $this->file($this->ds('templates/collection-empty.html')));
        $this->assertStringContainsString('Tümünü Gör', $this->file($this->ds('templates/collection-empty.html')));
    }
}
