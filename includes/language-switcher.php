<?php

/**
 * Language switcher: HTML generation, shortcode, block and front-end assets.
 *
 * Loaded from ai-translate.php at the place where this code used to be, so hooks register in the same order.
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * What both language switchers (shortcode/block and menu item) start from: the languages to
 * list, the default and current language, and the original page path without language prefix.
 *
 * @return array{languages:string[],default:string,current:string,path:string}|null
 *         Null when no default language is set.
 */
function ai_translate_switcher_state(): ?array
{
    $languages = \AITranslate\AI_Translate_Core::enabled_languages();
    $default = \AITranslate\AI_Translate_Core::default_language();
    if (empty($default)) {
        return null;
    }
    if (!in_array($default, $languages, true)) {
        $languages[] = $default;
    }
    [$current, $path] = ai_translate_split_lang_path(ai_translate_request_path(true), $default);
    return [
        'languages' => $languages,
        'default' => $default,
        'current' => $current,
        'path' => ai_translate_canonical_path($path),
    ];
}

/**
 * Generate language switcher HTML (shared between shortcode and menu)
 */
function ai_translate_generate_switcher_html($type = 'dropdown', $show_flags = true, $show_codes = true, $class = '', $credit = false) {
    $state = ai_translate_switcher_state();
    if ($state === null) {
        return '';
    }
    ['languages' => $enabled_languages, 'default' => $default_language, 'current' => $current_lang, 'path' => $path_no_lang] = $state;
    // Link to the translated slug (same URL as hreflang) instead of the default-language slug.
    $switcher_post_id = ai_translate_switcher_post_id();

    $flags_url = plugin_dir_url(AI_TRANSLATE_PLUGIN_FILE) . 'assets/flags/';

    // The visitor's own language, when translated but not listed here, is added in the
    // browser by language-switcher.js (from the page's hreflang links), so the HTML stays
    // identical for every visitor and can be cached.
    if ($type === 'inline') {
        $output = '<div class="ai-language-switcher-inline ' . esc_attr($class) . '" data-current-lang="' . esc_attr($current_lang) . '" data-ai-trans-skip="1">';
        foreach ($enabled_languages as $lang_code) {
            $lang_code = sanitize_key($lang_code);
            if ($lang_code === $current_lang) continue;

            $lang_label = strtoupper($lang_code);
            $lang_url = esc_url(ai_translate_switcher_href($lang_code, $default_language, $path_no_lang, $switcher_post_id));

            $output .= '<a href="' . $lang_url . '" class="ai-language-item" data-lang="' . esc_attr($lang_code) . '" data-ai-trans-skip="1">';
            if ($show_flags) $output .= '<img src="' . esc_url($flags_url . $lang_code . '.png') . '" alt="' . esc_attr($lang_label) . '" class="ai-language-flag" width="20" height="14" />';
            if ($show_codes) $output .= '<span class="ai-language-code">' . esc_html($lang_label) . '</span>';
            $output .= '</a>';
        }
        $output .= '</div>';
    } else {
        $unique_id = 'ai-trans-' . wp_generate_password(8, false);
        $current_flag = esc_url($flags_url . sanitize_key($current_lang) . '.png');
        $current_label = strtoupper($current_lang);

        $output = '<div class="ai-language-switcher-dropdown ' . esc_attr($class) . '" id="' . esc_attr($unique_id) . '" data-current-lang="' . esc_attr($current_lang) . '" data-ai-trans-skip="1">';
        $output .= '<button type="button" class="ai-language-switcher-btn" aria-haspopup="true" aria-expanded="false" aria-controls="' . esc_attr($unique_id) . '-menu">';
        if ($show_flags) $output .= '<img src="' . $current_flag . '" alt="' . esc_attr($current_lang) . '" class="ai-language-flag" width="20" height="14" />';
        if ($show_codes) $output .= '<span class="ai-language-code">' . esc_html($current_label) . '</span>';
        $output .= '<span class="ai-language-arrow" aria-hidden="true">▼</span></button>';

        $output .= '<div class="ai-language-switcher-menu" id="' . esc_attr($unique_id) . '-menu" role="menu" hidden>';
        foreach ($enabled_languages as $lang_code) {
            $lang_code = sanitize_key($lang_code);
            if ($lang_code === $current_lang) continue;

            $lang_label = strtoupper($lang_code);
            $lang_url = esc_url(ai_translate_switcher_href($lang_code, $default_language, $path_no_lang, $switcher_post_id));

            $output .= '<a href="' . $lang_url . '" class="ai-language-item" role="menuitem" data-lang="' . esc_attr($lang_code) . '" data-ai-trans-skip="1">';
            if ($show_flags) $output .= '<img src="' . esc_url($flags_url . $lang_code . '.png') . '" alt="' . esc_attr($lang_label) . '" class="ai-language-flag" width="20" height="14" />';
            if ($show_codes) $output .= '<span class="ai-language-code">' . esc_html($lang_label) . '</span>';
            $output .= '</a>';
        }
        if ($credit) {
            $output .= '<div class="ai-language-credit" role="none"><a href="' . esc_url('https://netcare.nl/product/ai-translate-voor-wordpress/') . '" target="_blank" rel="noopener" tabindex="-1">AI Translate</a></div>';
        }
        $output .= '</div></div>';
    }

    return $output;
}

/**
 * Shortcode callback for [ai_translate_language_switcher] (and the older [ai_language_switcher]).
 *
 * @param array|string $atts Shortcode attributes.
 * @return string
 */
function ai_translate_language_switcher_shortcode($atts = [])
{
    $atts = shortcode_atts([
        'type' => 'dropdown',
        'show_flags' => 'true',
        'show_codes' => 'true',
        'class' => '',
    ], $atts, 'ai_language_switcher');

    $type = (isset($atts['type']) && $atts['type'] === 'inline') ? 'inline' : 'dropdown';
    $falsey = ['false', '0', 'no', 'off'];
    $show_flags = !in_array(strtolower((string) $atts['show_flags']), $falsey, true);
    $show_codes = !in_array(strtolower((string) $atts['show_codes']), $falsey, true);
    $class = sanitize_text_field((string) $atts['class']);

    return ai_translate_generate_switcher_html($type, $show_flags, $show_codes, $class);
}
// The older tag stays registered for pages that already use it.
foreach (['ai_translate_language_switcher', 'ai_language_switcher'] as $ai_translate_shortcode_tag) {
    add_shortcode($ai_translate_shortcode_tag, 'ai_translate_language_switcher_shortcode');
}

/**
 * Register the AI Language Switcher block for block themes (FSE) and the block editor.
 * Block themes have no Appearance → Menus screen, so the menu meta box integration is
 * unreachable there. Server-rendered via the same shared renderer as the shortcode.
 */
add_action('init', function () {
    if (!function_exists('register_block_type')) {
        return;
    }
    wp_register_script(
        'ai-translate-block-editor',
        plugin_dir_url(AI_TRANSLATE_PLUGIN_FILE) . 'assets/ai-translate-block.js',
        ['wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n'],
        filemtime(plugin_dir_path(AI_TRANSLATE_PLUGIN_FILE) . 'assets/ai-translate-block.js'),
        true
    );
    register_block_type('ai-translate/language-switcher', [
        'editor_script' => 'ai-translate-block-editor',
        'attributes' => [
            'type' => ['type' => 'string', 'default' => 'dropdown'],
            'showFlags' => ['type' => 'boolean', 'default' => true],
            'showCodes' => ['type' => 'boolean', 'default' => true],
        ],
        'render_callback' => function ($attributes) {
            $type = isset($attributes['type']) && $attributes['type'] === 'inline' ? 'inline' : 'dropdown';
            $show_flags = !isset($attributes['showFlags']) || (bool) $attributes['showFlags'];
            $show_codes = !isset($attributes['showCodes']) || (bool) $attributes['showCodes'];
            return ai_translate_generate_switcher_html($type, $show_flags, $show_codes);
        },
    ]);
});

/**
 * Enqueue CSS and JavaScript for the language switcher shortcode
 */
add_action('wp_enqueue_scripts', function() {
    // Always enqueue for frontend (needed for menu integration)
    if (!is_admin()) {
        wp_enqueue_style(
            'ai-language-switcher',
            plugin_dir_url(AI_TRANSLATE_PLUGIN_FILE) . 'assets/language-switcher.css',
            array(),
            filemtime(plugin_dir_path(AI_TRANSLATE_PLUGIN_FILE) . 'assets/language-switcher.css')
        );

        wp_enqueue_script(
            'ai-language-switcher',
            plugin_dir_url(AI_TRANSLATE_PLUGIN_FILE) . 'assets/language-switcher.js',
            array(),
            filemtime(plugin_dir_path(AI_TRANSLATE_PLUGIN_FILE) . 'assets/language-switcher.js'),
            true
        );
    }
});
