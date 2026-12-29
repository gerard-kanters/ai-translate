<?php

/**
 * Pure decisions behind the language redirects on template_redirect: which path to send a visitor to,
 * which language a page is served in, and which language/path combinations are refused.
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Case-insensitive language code comparison.
 */
function ai_translate_same_lang(string $a, string $b): bool
{
    return strtolower($a) === strtolower($b);
}

/**
 * The same path in another language: "/" becomes "/{lang}/", "/over-ons/" becomes "/{lang}/over-ons/".
 *
 * @param string $lang Language code.
 * @param string $path Request path, starting with "/".
 */
function ai_translate_lang_prefixed_path(string $lang, string $path): string
{
    return $path === '/' ? '/' . $lang . '/' : '/' . $lang . $path;
}

/**
 * Append a query string to a redirect target, after the path (and before any #fragment).
 * Parameters only the plugin uses itself (lang, switch_lang, ...) are dropped, so a redirect
 * never loops on them. Without this, /?nc=a1 with a language cookie went to /en/ and lost ?nc=a1.
 *
 * @param string   $url   Redirect target (absolute URL or path), may already have a query.
 * @param string   $query Raw query string of the request, without "?".
 * @param string[] $drop  Parameter names to leave out.
 */
function ai_translate_append_query(string $url, string $query, array $drop = ['lang', 'switch_lang', '_lang_switch', 'full_reset']): string
{
    $query = ltrim($query, '?');
    if ($query === '') {
        return $url;
    }
    $kept = [];
    foreach (explode('&', $query) as $pair) {
        if ($pair === '') {
            continue;
        }
        $name = urldecode((string) strstr($pair . '=', '=', true));
        $base = (string) preg_replace('/\[.*$/', '', $name);
        if (in_array(strtolower($base), $drop, true)) {
            continue;
        }
        $kept[] = $pair;
    }
    if ($kept === []) {
        return $url;
    }
    $fragment = '';
    $hashPos = strpos($url, '#');
    if ($hashPos !== false) {
        $fragment = substr($url, $hashPos);
        $url = substr($url, 0, $hashPos);
    }
    $sep = strpos($url, '?') === false ? '?' : '&';
    return $url . $sep . implode('&', $kept) . $fragment;
}

/**
 * A redirect target with the query string of the current request appended.
 */
function ai_translate_redirect_target(string $url): string
{
    return ai_translate_append_query($url, (string) wp_parse_url(ai_translate_request_uri(), PHP_URL_QUERY));
}

/**
 * The visitor's language preference from the cookie, or '' without a usable one. The cookie lives
 * for a year, so it can name a language the site no longer offers; following it would send the
 * visitor to a 404 on every page.
 */
function ai_translate_cookie_lang(): string
{
    $lang = isset($_COOKIE['ai_translate_lang']) ? strtolower(sanitize_key((string) $_COOKIE['ai_translate_lang'])) : '';
    return \AITranslate\lang_is_offered($lang) ? $lang : '';
}

/**
 * Crawlers that are never redirected to another language, by the server or by the script below:
 * search engines, AI assistants, link previews and SEO tools. Names in full, because a bare "bot"
 * also matches visitors (CUBOT phones). The script uses it as a JavaScript regex too: no "/".
 */
const AI_TRANSLATE_BOT_UA_PATTERN = 'googlebot|googleother|google-inspectiontool|adsbot-google|storebot-google|mediapartners-google'
    . '|bingbot|yandexbot|baiduspider|duckduckbot|slurp|applebot|amazonbot|petalbot|ia_archiver'
    . '|gptbot|oai-searchbot|chatgpt-user|claudebot|claude-user|claude-searchbot|perplexitybot|perplexity-user|ccbot|bytespider'
    . '|facebot|facebookexternalhit|meta-externalagent|linkedinbot|twitterbot|pinterestbot'
    . '|ahrefsbot|semrushbot|mj12bot|dotbot';

/**
 * Hosts of search engine result pages. Not every Google host: a link in Gmail or Google Docs is not a
 * search result. The script below uses it as a JavaScript regex too: no "/".
 */
const AI_TRANSLATE_SEARCH_HOST_PATTERN = '^((www|m|cn|search|html|lite)\.)?(google|bing|duckduckgo|ecosia|qwant|startpage|yandex|baidu|naver|sogou|seznam)\.[a-z.]{2,7}$'
    . '|^search\.brave\.com$|^([a-z]{1,2}\.)?search\.yahoo\.[a-z.]{2,6}$|^com\.google\.android\.googlequicksearchbox$';

/**
 * Whether a visitor who clicked a search result keeps the language of that result: a page without a
 * language prefix is in the default language, whatever the cookie or the browser prefers. The homepage
 * is excepted, because search engines show it to visitors of every language.
 *
 * @param string      $referrer     Referer header.
 * @param string      $path         Request path.
 * @param string|null $lang_in_path Language the path starts with.
 */
function ai_translate_keeps_search_result_lang(string $referrer, string $path, ?string $lang_in_path): bool
{
    if ($lang_in_path !== null || $path === '/') {
        return false;
    }
    return (bool) preg_match('/' . AI_TRANSLATE_SEARCH_HOST_PATTERN . '/i', (string) wp_parse_url($referrer, PHP_URL_HOST));
}

/**
 * Inline script that follows the language cookie when a full-page cache served the page and PHP did
 * not run. Does the same as the server: only offered languages, below the WordPress sub-directory,
 * with query string and fragment. A script redirect replaces document.referrer by this site, so the
 * external referrer is kept in sessionStorage (ai_translate_referrer) for analytics to read.
 *
 * @param string[] $langs     Offered languages without the default language, lowercase.
 * @param string   $site_path WordPress sub-directory ("/moretti"), or ''.
 * @param string   $default   Default language. A click on a search result goes to /{default}/..., where
 *                            the server saves that language and strips the prefix.
 */
function ai_translate_cookie_redirect_script(array $langs, string $site_path, string $default = ''): string
{
    if ($langs === []) {
        return '';
    }
    $langs_json = json_encode($langs, JSON_HEX_TAG);
    $base_json = json_encode($site_path, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES);
    $default_json = json_encode(strtolower($default), JSON_HEX_TAG);
    return '<script>
(function(){
  var langs=' . $langs_json . ',base=' . $base_json . ';
  var c=document.cookie.match(/(?:^|; )ai_translate_lang=([^;]+)/);
  if(!c)return;
  var lang=decodeURIComponent(c[1]).toLowerCase();
  if(langs.indexOf(lang)<0)return;
  var path=location.pathname;
  if(base&&(path+"/").indexOf(base+"/")===0)path=path.slice(base.length)||"/";
  if(/^\/([a-z]{2})(?:\/|$)/i.test(path))return;
  var ua=navigator.userAgent||"";
  if(/' . AI_TRANSLATE_BOT_UA_PATTERN . '/i.test(ua))return;
  try{
    var ref=document.referrer,host=ref?new URL(ref).host:"";
    if(path!=="/"&&/' . AI_TRANSLATE_SEARCH_HOST_PATTERN . '/i.test(host))lang=' . $default_json . '||lang;
    if(host&&host!==location.host)sessionStorage.setItem("ai_translate_referrer",ref);
  }catch(e){}
  location.replace(location.origin+base+"/"+lang+path+location.search+location.hash);
})();
</script>
';
}

/**
 * The path without its leading language segment, with a trailing slash ("/nl/over-ons" gives "/over-ons/").
 * Only the segment equal to $lang is removed; the root gives "/".
 */
function ai_translate_strip_lang_prefix(string $path, string $lang): string
{
    $stripped = preg_replace('#^/' . preg_quote($lang, '#') . '(?=/|$)#i', '', $path);
    if (!is_string($stripped) || $stripped === '') {
        return '/';
    }
    return substr($stripped, -1) === '/' ? $stripped : $stripped . '/';
}

/**
 * Path a request with an explicit ?lang= parameter is redirected to.
 * A language in the path wins; without one the parameter decides, and the default language has no prefix.
 *
 * @param string      $path         Request path.
 * @param string|null $lang_in_path Language the path starts with.
 * @param string      $lang_param   Sanitized value of ?lang=.
 * @param string      $default      Default language.
 */
function ai_translate_lang_param_target_path(string $path, ?string $lang_in_path, string $lang_param, string $default): string
{
    if ($lang_in_path === null) {
        $lang_param = strtolower($lang_param);
        if ($lang_param !== '' && $default !== '' && !ai_translate_same_lang($lang_param, $default)) {
            $path = '/' . $lang_param . '/';
        }
    }
    if ($path !== '/' && substr($path, -1) !== '/') {
        $path .= '/';
    }
    return $path;
}

/**
 * The language a page is served in. A language in the URL wins; the cookie is deliberately ignored
 * here (it only matters on the root, which the caller resolves first).
 *
 * @param string|null $resolved     Language already decided by the caller (browser detection, cookie on root).
 * @param string|null $lang_in_path Language the path starts with.
 * @param string      $default      Default language.
 */
function ai_translate_served_lang(?string $resolved, ?string $lang_in_path, string $default): string
{
    $lang = $resolved ?? $lang_in_path ?? $default;
    if ($lang === '') {
        $lang = $default;
    }
    return strtolower(sanitize_key($lang));
}

/**
 * Whether a path (after its language segment) contains a non-Latin script such as Cyrillic, Greek,
 * Arabic, Hebrew, Indic, Thai, Georgian or CJK. Latin Extended (ħ, é) does not count.
 *
 * @param string $path Request path including the language segment.
 */
function ai_translate_path_has_non_latin_script(string $path): bool
{
    $without_lang = preg_replace('#^/([a-z]{2})/#i', '/', $path);
    if ($without_lang === $path) {
        return false;
    }
    return (bool) preg_match(
        '/[\x{0370}-\x{03FF}\x{0400}-\x{052F}\x{0590}-\x{05FF}\x{0600}-\x{06FF}\x{0900}-\x{097F}\x{0E00}-\x{0E7F}\x{10A0}-\x{10FF}\x{3040}-\x{30FF}\x{4E00}-\x{9FFF}\x{AC00}-\x{D7AF}]/u',
        rawurldecode((string) $without_lang)
    );
}

/**
 * Whether a request in this language must be refused with a 404: the language is neither enabled nor
 * detectable (no translation on demand for arbitrary codes), or the path uses a script the language does not.
 *
 * @param string   $lang       Language in the path.
 * @param string   $path       Request path.
 * @param string[] $enabled    Enabled languages.
 * @param string[] $detectable Detectable languages.
 * @param bool     $non_latin  Whether $lang is a non-Latin language.
 */
function ai_translate_lang_request_refused(string $lang, string $path, array $enabled, array $detectable, bool $non_latin): bool
{
    $lang = strtolower($lang);
    $offered = in_array($lang, array_map('strtolower', $enabled), true)
        || in_array($lang, array_map('strtolower', $detectable), true);
    if (!$offered) {
        return true;
    }
    return ai_translate_path_has_non_latin_script($path) && !$non_latin;
}

/**
 * Turn the current request into a 404 response.
 */
function ai_translate_serve_404(): void
{
    global $wp_query;
    $wp_query->set_404();
    status_header(404);
    nocache_headers();
}

/**
 * Filter the WordPress locale to the language served ("de" gives "de_DE").
 */
function ai_translate_use_locale_of(string $lang): void
{
    add_filter('locale', static function ($locale) use ($lang) {
        return $lang !== '' ? strtolower($lang) . '_' . strtoupper($lang) : $locale;
    });
}
