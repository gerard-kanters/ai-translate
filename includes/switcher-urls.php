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

/**
 * Plugin page on netcare.nl for the credit link, in the language of the page it sits on.
 *
 * netcare.nl sends a visitor of its unprefixed (Dutch) URL to the browser language (302) and
 * an old slug to the current one (301). A prefixed URL with the current slug is served as is,
 * so linking per language costs no redirect. A language netcare.nl lacks gets the English page.
 *
 * @param string $lang Language code of the current page.
 */
function ai_translate_credit_url(string $lang): string
{
    static $paths = [
        'nl' => 'product/ai-translate-voor-wordpress/',
        'en' => 'en/product/ai-translate-go-international/',
        'de' => 'de/product/ki-%C3%BCbersetzung-international-expandieren/',
        'fr' => 'fr/product/traduction-ia-visez-linternational/',
        'es' => 'es/product/traducci%C3%B3n-ia-expansi%C3%B3n-internacional/',
        'it' => 'it/product/traduzione-ai-espandi-a-livello-internazionale/',
        'pt' => 'pt/product/tradu%C3%A7%C3%A3o-ia-expanda-internacionalmente/',
        'pl' => 'pl/product/t%C5%82umaczenia-ai-wejd%C5%BA-na-rynek-mi%C4%99dzynarodowy/',
        'cs' => 'cs/product/ai-p%C5%99eklad-expandujte-do-zahrani%C4%8D%C3%AD/',
        'da' => 'da/product/ai-overs%C3%A6ttelse-g%C3%A5-internationalt/',
        'fi' => 'fi/product/ai-k%C3%A4%C3%A4nn%C3%B6s-kansainv%C3%A4listy/',
        'sv' => 'sv/product/ai-%C3%B6vers%C3%A4ttning-g%C3%A5-internationellt/',
        'no' => 'no/product/ai-oversettelse-g%C3%A5-internasjonalt/',
        'ro' => 'ro/product/traducere-ai-extinde%C8%9Bi-v%C4%83-la-nivel-interna%C8%9Bional/',
        'ru' => 'ru/product/ai-%D0%BF%D0%B5%D1%80%D0%B5%D0%B2%D0%BE%D0%B4-%D0%B2%D1%8B%D1%85%D0%BE%D0%B4-%D0%BD%D0%B0-%D0%BC%D0%B5%D0%B6%D0%B4%D1%83%D0%BD%D0%B0%D1%80%D0%BE%D0%B4%D0%BD%D1%8B%D0%B9-%D1%80%D1%8B%D0%BD%D0%BE%D0%BA/',
        'uk' => 'uk/product/ai-%D0%BF%D0%B5%D1%80%D0%B5%D0%BA%D0%BB%D0%B0%D0%B4-%D0%B2%D0%B8%D1%85%D1%96%D0%B4-%D0%BD%D0%B0-%D0%BC%D1%96%D0%B6%D0%BD%D0%B0%D1%80%D0%BE%D0%B4%D0%BD%D0%B8%D0%B9-%D1%80%D1%96%D0%B2%D0%B5%D0%BD%D1%8C/',
        'tr' => 'tr/product/ai-%C3%A7eviri-uluslararas%C4%B1la%C5%9F%C4%B1n/',
        'el' => 'el/product/%CE%BC%CE%B5%CF%84%CE%AC%CF%86%CF%81%CE%B1%CF%83%CE%B7-ai-%CE%B4%CE%B9%CE%B5%CE%B8%CE%BD%CE%BF%CF%80%CE%BF%CE%AF%CE%B7%CF%83%CE%B7/',
        'hu' => 'hu/product/ai-ford%C3%ADt%C3%A1s-l%C3%A9pjen-nemzetk%C3%B6zi-szintre/',
        'bg' => 'bg/product/ai-%D0%BF%D1%80%D0%B5%D0%B2%D0%BE%D0%B4-%D1%81%D1%82%D0%B0%D0%BD%D0%B5%D1%82%D0%B5-%D0%BC%D0%B5%D0%B6%D0%B4%D1%83%D0%BD%D0%B0%D1%80%D0%BE%D0%B4%D0%BD%D0%B8/',
        'ar' => 'ar/product/%D8%AA%D8%B1%D8%AC%D9%85%D8%A9-%D8%A7%D9%84%D8%B0%D9%83%D8%A7%D8%A1-%D8%A7%D9%84%D8%A7%D8%B5%D8%B7%D9%86%D8%A7%D8%B9%D9%8A-%D8%A7%D9%86%D8%B7%D9%84%D9%82-%D8%B9%D8%A7%D9%84%D9%85%D9%8A%D8%A7/',
        'he' => 'he/product/%D7%AA%D7%A8%D7%92%D7%95%D7%9D-%D7%91%D7%99%D7%A0%D7%94-%D7%9E%D7%9C%D7%90%D7%9B%D7%95%D7%AA%D7%99%D7%AA-%D7%94%D7%AA%D7%A8%D7%97%D7%91%D7%95%D7%AA-%D7%91%D7%99%D7%A0%D7%9C%D7%90%D7%95%D7%9E%D7%99%D7%AA/',
        'hi' => 'hi/product/%E0%A4%8F%E0%A4%86%E0%A4%88-%E0%A4%85%E0%A4%A8%E0%A4%B5%E0%A4%A6-%E0%A4%85%E0%A4%A4%E0%A4%B0%E0%A4%B0%E0%A4%B7%E0%A4%9F%E0%A4%B0%E0%A4%AF-%E0%A4%AC%E0%A4%A8/',
        'th' => 'th/product/ai-translate-%E0%B8%81%E0%B8%B2%E0%B8%A7%E0%B8%AA%E0%B8%A3%E0%B8%B0%E0%B8%94%E0%B8%9A%E0%B8%AA%E0%B8%B2%E0%B8%81%E0%B8%A5/',
        'zh' => 'zh/product/ai%E7%BF%BB%E8%AF%91-%E8%B5%B0%E5%90%91%E5%9B%BD%E9%99%85/',
        'ja' => 'ja/product/ai%E7%BF%BB%E8%A8%B3-%E3%82%B0%E3%83%AD%E3%83%BC%E3%83%90%E3%83%AB%E5%B1%95%E9%96%8B/',
        'ko' => 'ko/product/ai-%EB%B2%88%EC%97%AD-%EA%B8%80%EB%A1%9C%EB%B2%8C-%EC%A7%84%EC%B6%9C/',
        'ka' => 'ka/product/ai-%E1%83%97%E1%83%90%E1%83%A0%E1%83%92%E1%83%9B%E1%83%90%E1%83%9C%E1%83%98-%E1%83%92%E1%83%90%E1%83%93%E1%83%98%E1%83%97-%E1%83%A1%E1%83%90%E1%83%94%E1%83%A0%E1%83%97%E1%83%90%E1%83%A8%E1%83%9D%E1%83%A0%E1%83%98%E1%83%A1%E1%83%9D-%E1%83%91%E1%83%90%E1%83%96%E1%83%90%E1%83%A0%E1%83%96%E1%83%94/',
        'kk' => 'kk/product/ai-%D0%B0%D1%83%D0%B4%D0%B0%D1%80%D0%BC%D0%B0-%D1%85%D0%B0%D0%BB%D1%8B%D2%9B%D0%B0%D1%80%D0%B0%D0%BB%D1%8B%D2%9B-%D0%B4%D0%B5%D2%A3%D0%B3%D0%B5%D0%B9%D0%B3%D0%B5-%D1%88%D1%8B%D2%93%D1%8B%D2%A3%D1%8B%D0%B7/',
        'et' => 'et/product/ai-t%C3%B5lge-mine-rahvusvaheliseks/',
        'ga' => 'ga/product/aistri%C3%BAch%C3%A1n-ai-t%C3%A9igh-go-hidirn%C3%A1isi%C3%BAnta/',
        'hr' => 'hr/product/ai-prijevod-izlazak-na-me%C4%91unarodno-tr%C5%BEi%C5%A1te/',
        'lv' => 'lv/product/ai-tulko%C5%A1ana-dodieties-starptautisk%C4%81-l%C4%ABmen%C4%AB/',
        'lt' => 'lt/product/ai-vertimas-eikite-%C4%AF-tarptautin%C4%99-rink%C4%85/',
        'mt' => 'mt/product/traduzzjoni-bl-ai-mur-internazzjonali/',
        'sl' => 'sl/product/ai-prevajanje-pojdite-v-svet/',
        'sk' => 'sk/product/ai-preklad-expandujte-medzin%C3%A1rodne/',
        'id' => 'id/product/terjemahan-ai-go-international/',
    ];
    return 'https://netcare.nl/' . ($paths[strtolower($lang)] ?? $paths['en']);
}
