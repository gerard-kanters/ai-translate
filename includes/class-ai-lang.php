<?php

namespace AITranslate;

/**
 * Language detection and helpers.
 */
final class AI_Lang
{
    /** How long the language preference cookie lives, in seconds. */
    public const COOKIE_LIFETIME = 365 * DAY_IN_SECONDS;

    /** @var string|null */
    private static $current;

    /**
     * Detect current language from URL rewrite tag, cookie, or default setting.
     *
     * @return string|null
     */
    public static function detect()
    {
        if (self::$current !== null) {
            return self::$current;
        }

        $default = AI_Translate_Core::default_language();
        $enabled = array_map('strval', AI_Translate_Core::enabled_languages());
        $detectable = array_map('strval', AI_Translate_Core::detectable_languages());
        // Only languages the site owner has explicitly enabled (switcher) or marked as
        // detectable (auto via browser) are eligible. The default language is always allowed.
        // The plugin's full list of supported languages is intentionally NOT used here:
        // a browser preference for a language that is not enabled/detectable must fall back
        // to the default language and NOT trigger a redirect to /{lang}/ (which would 404
        // via the security check in template_redirect).
        $allowed = array_values(array_unique(array_filter(array_merge($enabled, $detectable, $default !== '' ? [$default] : []))));
        // Normalize to lowercase to avoid case-mismatch (e.g., 'IT' vs 'it')
        $allowed = array_map(function ($v) { return strtolower(sanitize_key((string) $v)); }, $allowed);

        $lang = null;
        $hasLangInUrl = false;

        // Try both 'lang' (used by rewrite rules) and 'ai_lang' (legacy)
        $q_lang = get_query_var('lang');
        if (!is_string($q_lang) || $q_lang === '') {
            $q_lang = get_query_var('ai_lang');
        }
        if (is_string($q_lang) && $q_lang !== '') {
            $lang = strtolower(sanitize_key($q_lang));
            $hasLangInUrl = true;
        } else {
            // Fallback: parse leading /xx/ from request URI if present
            $req = ai_translate_request_uri();
            if ($req !== '') {
                if (preg_match('#^/([a-z]{2})(?:/|$)#i', $req, $m)) {
                    $lang = strtolower($m[1]);
                    $hasLangInUrl = true;
                }
            }
        }
        // When URL has no language prefix, fall back to browser language only (not cookie)
        // Cookie is only used for redirects from root, not for language detection
        if ($lang === null || $lang === '') {
            // 1) Browser Accept-Language (first 2-letter match)
            $browser = isset($_SERVER['HTTP_ACCEPT_LANGUAGE']) ? sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_ACCEPT_LANGUAGE'])) : '';
            $picked = '';
            if ($browser !== '') {
                $parts = explode(',', $browser);
                foreach ($parts as $p) {
                    $p = trim((string) $p);
                    if ($p === '') { continue; }
                    $code = strtolower(substr($p, 0, 2));
                    if ($code !== '' && (empty($allowed) || in_array($code, $allowed, true))) {
                        $picked = $code;
                        break;
                    }
                }
            }
            if ($picked !== '') {
                // Mark this request as a first-visit browser-language selection so
                // template_redirect can still redirect from root to /{lang}/ even though
                // the cookie is now present within this same request lifecycle.
                $GLOBALS['ai_translate_first_visit_lang'] = $picked;
                self::$current = $picked;
                self::sync_wp_text_direction(self::$current);
                return self::$current;
            }
            // 2) Default as last resort
            $normalizedDefault = $default !== '' ? strtolower(sanitize_key($default)) : '';
            if ($normalizedDefault !== '') {
                self::$current = $normalizedDefault;
                self::sync_wp_text_direction(self::$current);
                return self::$current;
            }
            self::$current = null;
            return self::$current;
        }

        if (!empty($allowed) && !in_array(strtolower($lang), $allowed, true)) {
            // Not in allowed set; fall back to default if present.
            self::$current = $default !== '' ? $default : null;
            self::sync_wp_text_direction(self::$current);
            return self::$current;
        }

        self::$current = $lang;
        self::sync_wp_text_direction(self::$current);
        return self::$current;
    }

    /**
     * Set language cookie with consistent attributes.
     *
     * @param string $lang
     * @return void
     */
    public static function set_cookie($lang)
    {
        $lang = strtolower(sanitize_key((string) $lang));
        if ($lang === '') {
            return;
        }

        $file = '';
        $line = 0;
        if (headers_sent($file, $line)) {
            return;
        }

        // Send the cookie at most once per response. Several code paths may ask for it
        // (URL sync, served-language sync, switch_lang); duplicates only add noise.
        static $sentLang = null;
        if ($sentLang === $lang) {
            $_COOKIE['ai_translate_lang'] = $lang;
            return;
        }
        if ($sentLang !== null) {
            // A different value was already queued: drop it so only the latest remains.
            $kept = [];
            foreach (headers_list() as $h) {
                if (stripos($h, 'Set-Cookie: ai_translate_lang=') !== 0) {
                    $kept[] = $h;
                }
            }
            $cookies = [];
            foreach ($kept as $h) {
                if (stripos($h, 'Set-Cookie:') === 0) {
                    $cookies[] = $h;
                }
            }
            header_remove('Set-Cookie');
            foreach ($cookies as $h) {
                header($h, false);
            }
        }
        $sentLang = $lang;

        $secure = is_ssl();
        $expire = time() + self::COOKIE_LIFETIME;
        
        // Determine domain - use COOKIE_DOMAIN if set, otherwise derive from HTTP_HOST
        $domain = '';
        if (defined('COOKIE_DOMAIN') && COOKIE_DOMAIN !== '') {
            $domain = COOKIE_DOMAIN;
        } else {
            $host = isset($_SERVER['HTTP_HOST']) ? sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_HOST'])) : '';
            if ($host !== '') {
                // Remove port if present
                if (strpos($host, ':') !== false) {
                    $host = strtok($host, ':');
                }
                // For domains with dots, set cookie for parent domain (.example.com)
                // For localhost or IP, don't set domain
                if (strpos($host, '.') !== false && !filter_var($host, FILTER_VALIDATE_IP)) {
                    $domain = '.' . $host;
                }
            }
        }

        // Set cookie with domain attribute (critical for multi-page cookie persistence)
        // Only set ONE cookie to avoid the second call overwriting the first
        $setCookieResult = false;
        
        if (PHP_VERSION_ID >= 70300) {
            $setCookieResult = setcookie('ai_translate_lang', $lang, [
                'expires' => $expire,
                'path' => '/',
                'domain' => $domain, // Always set domain (even if empty) for consistency
                'secure' => $secure,
                'httponly' => false, // Allow JavaScript to read cookie as fallback
                'samesite' => 'Lax', // Lax works better with redirects than None
            ]);
            // Fallback: if domain attribute failed (some browsers reject), try without domain
            if (!$setCookieResult) {
                $setCookieResult = setcookie('ai_translate_lang', $lang, [
                    'expires' => $expire,
                    'path' => '/',
                    'secure' => $secure,
                    'httponly' => false,
                    'samesite' => 'Lax',
                ]);
            }
        } else {
            $setCookieResult = setcookie('ai_translate_lang', $lang, $expire, '/', $domain, $secure, false);
            if (!$setCookieResult) {
                $setCookieResult = setcookie('ai_translate_lang', $lang, $expire, '/', '', $secure, false);
            }
        }
        
        // Always update $_COOKIE immediately so it's available for the rest of the request
        $_COOKIE['ai_translate_lang'] = $lang;
    }

    /**
     * Current language (cached).
     *
     * @return string|null
     */
    public static function current()
    {
        return self::detect();
    }

    /**
     * Reset cached language detection (force re-detection on next call).
     */
    public static function reset()
    {
        self::$current = null;
    }

    /**
     * Explicitly set the current language (bypass detection).
     *
     * Also syncs WordPress text direction so is_rtl() / body_class('rtl') /
     * language_attributes() and theme rtl.css loading work for ar/he.
     *
     * @param string|null $lang
     * @return string|null
     */
    public static function set_current($lang)
    {
        self::$current = $lang !== null ? strtolower(sanitize_key((string) $lang)) : null;
        self::sync_wp_text_direction(self::$current);
        return self::$current;
    }

    /**
     * Force WP_Locale text_direction to match the active AI Translate language.
     *
     * Filtering `locale` alone is not enough: without an installed language pack
     * `_x( 'ltr', 'text direction' )` stays LTR, so is_rtl() remains false and
     * themes never load rtl.css / never get body.rtl — leaving only a bare
     * dir="rtl" on <html> from the output buffer (half-applied RTL).
     *
     * Also syncs WP_Styles::$text_direction: that object is constructed early
     * (before the URL language is known) and wp_print_styles() uses *its* copy,
     * not is_rtl(), to decide whether to print style-rtl.css / bootstrap-rtl.css.
     *
     * @param string|null $lang Language code.
     * @return void
     */
    public static function sync_wp_text_direction($lang)
    {
        $dir = self::is_rtl($lang) ? 'rtl' : 'ltr';
        $GLOBALS['text_direction'] = $dir;

        global $wp_locale;
        if (isset($wp_locale) && is_object($wp_locale) && property_exists($wp_locale, 'text_direction')) {
            $wp_locale->text_direction = $dir;
        }

        // Keep the style queueer's direction in sync so rtl "replace" stylesheets print.
        if (function_exists('wp_styles')) {
            $styles = wp_styles();
            if (is_object($styles) && property_exists($styles, 'text_direction')) {
                $styles->text_direction = $dir;
            }
        }
    }

    /**
     * Default language.
     *
     * Falls back to WordPress site language and persists the choice
     * so the plugin works immediately after activation.
     *
     * @return string
     */
    public static function default()
    {
        $default = AI_Translate_Core::default_language();

        if ($default !== '') {
            return $default;
        }

        $locale = get_locale();
        $default = substr($locale, 0, 2);

        $settings = AI_Translate_Core::settings();
        if (!is_array($settings)) {
            $settings = [];
        }
        $settings['default_language'] = $default;
        update_option('ai_translate_settings', $settings);

        return $default;
    }

    /**
     * Whether a language code is written right-to-left.
     * Covers the RTL languages offered by AI_Translate_Core::get_available_languages()
     * (currently Arabic and Hebrew); extend when a new RTL language is added there.
     *
     * @param string|null $lang Language code (e.g. 'ar', 'he').
     * @return bool
     */
    public static function is_rtl($lang)
    {
        return in_array(strtolower(trim((string) $lang)), ['ar', 'he'], true);
    }

    /**
     * Language codes that use a non-Latin script.
     * Single source of truth for cache validation, retry detection, and content checks.
     * Keep in sync when adding a non-Latin language to get_available_languages().
     *
     * @return array<int, string>
     */
    public static function non_latin_codes(): array
    {
        return ['zh', 'ja', 'ko', 'ar', 'he', 'th', 'ka', 'bg', 'el', 'hi', 'uk', 'ru', 'kk', 'mk', 'sr'];
    }

    /**
     * Whether a language code uses a non-Latin script.
     *
     * @param string|null $lang
     * @return bool
     */
    public static function is_non_latin($lang): bool
    {
        return in_array(strtolower(trim((string) $lang)), self::non_latin_codes(), true);
    }

    /**
     * Determine whether current request must be exempt from translation and URL rewriting.
     * Rules: skip admin/AJAX/REST/feeds and skip when current language equals default.
     *
     * @return bool
     */
    public static function is_exempt_request()
    {
        if (is_admin() || wp_doing_ajax() || wp_is_json_request() || is_feed()) {
            return true;
        }
        $lang = self::current();
        $default = self::default();
        if ($lang === null || $default === null) {
            return true;
        }
        return strtolower($lang) === strtolower($default);
    }

    /**
     * Should translate into the given language?
     * Only translates if language is enabled OR detectable (to prevent unauthorized translation).
     *
     * @param string|null $lang
     * @return bool
     */
    public static function should_translate($lang)
    {
        $default = self::default();
        if ($lang === null || $default === null) {
            return false;
        }
        // Don't translate default language
        if (strtolower($lang) === strtolower($default)) {
            return false;
        }
        // Only translate if language is enabled OR detectable (prevent unauthorized translation)
        $enabled = self::enabled();
        $detectable = self::detectable();
        $langLower = strtolower($lang);
        $isEnabled = in_array($langLower, array_map('strtolower', $enabled), true);
        $isDetectable = in_array($langLower, array_map('strtolower', $detectable), true);
        // Only translate if language is explicitly enabled or detectable
        return $isEnabled || $isDetectable;
    }

    /**
     * Enabled languages for switcher.
     *
     * @return string[]
     */
    public static function enabled()
    {
        return array_values(array_unique(array_map('strval', AI_Translate_Core::enabled_languages())));
    }

    /**
     * Detectable languages for auto-detection.
     *
     * @return string[]
     */
    public static function detectable()
    {
        return array_values(array_unique(array_map('strval', AI_Translate_Core::detectable_languages())));
    }
}


