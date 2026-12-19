<?php

/**
 * Link targets of the language switcher (no hooks).
 *
 * The switcher links to the same URL as the hreflang tags: the translated slug of the page,
 * so a visitor and a crawler land on the page itself instead of a 301 from the slug in the
 * default language (/de/contact/ -> /de/kontakt/).
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Which post the switcher links by on the current view.
 *
 * @return int|null 0 for the front page, the post id for a singular view or a separate posts
 *                  page, null when the URL has no per-post equivalent (archive, search, 404).
 */
function ai_translate_switcher_post_id(): ?int
{
    if (is_front_page()) {
        return 0;
    }
    if (is_404() || is_search()) {
        return null;
    }
    if (is_singular() || is_home()) {
        $id = (int) get_queried_object_id();
        return $id > 0 ? $id : null;
    }
    return null;
}

/**
 * Split a request path into its language and the rest: '/de/kontakt/' gives ['de', '/kontakt/'].
 * A path without a language prefix belongs to the default language.
 *
 * @param string $path    Request path without the WordPress sub-directory.
 * @param string $default Default language code.
 * @return array{0:string,1:string} Language code and the path without prefix (at least '/').
 */
function ai_translate_split_lang_path(string $path, string $default): array
{
    $lang = ai_translate_lang_in_path($path);
    $rest = $lang === null ? $path : (string) substr($path, 3);
    return [$lang ?? $default, $rest === '' ? '/' : $rest];
}

/**
 * Root-relative href (including the WordPress sub-directory) for one switcher link.
 *
 * @param string   $lang         Target language code.
 * @param string   $default      Default language code.
 * @param string   $path_no_lang Original path without language prefix and sub-directory, e.g. '/contact/'
 *                               (the result of ai_translate_canonical_path()).
 * @param int|null $post_id      From ai_translate_switcher_post_id(); null = language prefix + path.
 * @return string Unescaped href, e.g. '/de/kontakt/' or '/moretti/de/kontakt/'.
 */
function ai_translate_switcher_href(string $lang, string $default, string $path_no_lang, ?int $post_id): string
{
    $sub = ai_translate_site_path();
    // The default language needs no lookup: $path_no_lang is the original permalink path
    // (ai_translate_canonical_path), also on a translated page (/de/kontakt/ -> /contact/),
    // and keeps parent/child paths that the slug map (leaf only) does not know.
    if (strtolower($lang) === strtolower($default)) {
        return $sub . $path_no_lang;
    }
    $fallback = $sub . '/' . $lang . $path_no_lang;
    if ($post_id === null) {
        return $fallback;
    }

    // Same URL as hreflang. A slug that does not exist yet is translated here, exactly as
    // hreflang does later in this request (AI_SEO::inject runs on every page, also in the
    // default language); otherwise a page cached on its first visit would keep the old link.
    $url = \AITranslate\AI_SEO::get_translated_url($post_id, $lang);
    if (!is_string($url) || $url === '') {
        return $fallback;
    }
    $path = (string) wp_parse_url($url, PHP_URL_PATH);
    if ($path === '') {
        return $fallback;
    }
    return $path;
}
