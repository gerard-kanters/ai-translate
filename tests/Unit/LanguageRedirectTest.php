<?php

namespace AITranslate\Tests\Unit;

use AITranslate\Tests\TestCase;
use Brain\Monkey\Functions;

/**
 * The decisions behind the language redirects: where a visitor is sent, in which language a page is
 * served and which language/path combinations are refused.
 */
final class LanguageRedirectTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_COOKIE['ai_translate_lang']);
        parent::tearDown();
    }

    public function test_the_language_cookie_only_counts_for_offered_languages(): void
    {
        Functions\when('sanitize_key')->returnArg();
        $this->assertSame('', ai_translate_cookie_lang());
        $_COOKIE['ai_translate_lang'] = 'DE';
        $this->assertSame('de', ai_translate_cookie_lang());
        $_COOKIE['ai_translate_lang'] = 'sr';
        $this->assertSame('', ai_translate_cookie_lang(), 'switched off since the cookie was set');
    }

    public function test_the_redirect_script_knows_the_offered_languages_and_the_subfolder(): void
    {
        $script = ai_translate_cookie_redirect_script(['de', 'fr'], '/moretti', 'NL');
        $this->assertStringContainsString('langs=["de","fr"],base="/moretti"', $script);
        $this->assertStringContainsString('location.search+location.hash', $script);
        $this->assertStringContainsString('sessionStorage.setItem("ai_translate_referrer",ref)', $script, 'external referrer survives the redirect');
        $this->assertStringContainsString('lang="nl"||lang', $script, 'a search result keeps its own language');
        $this->assertSame('', ai_translate_cookie_redirect_script([], '', 'nl'));
    }

    public function test_a_click_on_a_search_result_keeps_the_language_of_that_result(): void
    {
        $search = [
            'https://www.google.com/', 'https://www.google.co.uk/', 'https://google.nl/search?q=x', 'https://www.bing.com/',
            'https://duckduckgo.com/', 'https://nl.search.yahoo.com/', 'https://search.brave.com/', 'https://yandex.ru/',
            'android-app://com.google.android.googlequicksearchbox/',
        ];
        foreach ($search as $referrer) {
            $this->assertTrue(ai_translate_keeps_search_result_lang($referrer, '/contact/', null), $referrer);
        }
        foreach (['', 'https://mail.google.com/', 'https://docs.google.com/', 'https://notgoogle.com/', 'https://example.com/?u=www.google.com'] as $referrer) {
            $this->assertFalse(ai_translate_keeps_search_result_lang($referrer, '/contact/', null), $referrer);
        }
        $this->assertFalse(ai_translate_keeps_search_result_lang('https://www.google.com/', '/', null), 'homepage follows the visitor');
        $this->assertFalse(ai_translate_keeps_search_result_lang('https://www.google.com/', '/de/kontakt/', 'de'), 'URL already has a language');
    }

    public function test_crawlers_are_recognized_and_visitors_are_not(): void
    {
        $pattern = '/' . AI_TRANSLATE_BOT_UA_PATTERN . '/i';
        $crawlers = [
            'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
            'Mozilla/5.0 (compatible; Google-InspectionTool/1.0;)',
            'AdsBot-Google (+http://www.google.com/adsbot.html)',
            'Mozilla/5.0 (compatible; GPTBot/1.2; +https://openai.com/gptbot)',
            'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)',
        ];
        foreach ($crawlers as $ua) {
            $this->assertSame(1, preg_match($pattern, $ua), $ua);
        }
        $visitors = [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36',
            'Mozilla/5.0 (Linux; Android 11; CUBOT KINGKONG) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Mobile Safari/537.36',
            'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 [FBAN/FBIOS;FBAV/480.0]',
            'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 [LinkedInApp]',
        ];
        foreach ($visitors as $ua) {
            $this->assertSame(0, preg_match($pattern, $ua), $ua);
        }
    }

    public function test_languages_are_compared_case_insensitively(): void
    {
        $this->assertTrue(ai_translate_same_lang('NL', 'nl'));
        $this->assertFalse(ai_translate_same_lang('nl', 'de'));
    }

    public function test_the_root_gets_a_language_root_and_other_paths_keep_their_path(): void
    {
        $this->assertSame('/de/', ai_translate_lang_prefixed_path('de', '/'));
        $this->assertSame('/de/over-ons/', ai_translate_lang_prefixed_path('de', '/over-ons/'));
    }

    public function test_stripping_a_language_prefix_keeps_the_rest_with_a_trailing_slash(): void
    {
        $this->assertSame('/', ai_translate_strip_lang_prefix('/nl', 'nl'));
        $this->assertSame('/', ai_translate_strip_lang_prefix('/nl/', 'nl'));
        $this->assertSame('/product/x/', ai_translate_strip_lang_prefix('/nl/product/x', 'nl'));
        $this->assertSame('/product/x/', ai_translate_strip_lang_prefix('/NL/product/x/', 'nl'));
    }

    public function test_only_the_whole_first_segment_is_stripped(): void
    {
        // "/nld/..." does not start with the segment "nl"
        $this->assertSame('/nld/x/', ai_translate_strip_lang_prefix('/nld/x', 'nl'));
        $this->assertSame('/over/nl/', ai_translate_strip_lang_prefix('/over/nl', 'nl'));
    }

    public function test_a_lang_parameter_on_a_prefixed_path_keeps_that_path(): void
    {
        $this->assertSame('/es/', ai_translate_lang_param_target_path('/es', 'es', 'fr', 'nl'));
        $this->assertSame('/es/over/', ai_translate_lang_param_target_path('/es/over/', 'es', 'fr', 'nl'));
    }

    public function test_a_lang_parameter_without_a_prefix_builds_the_language_path(): void
    {
        $this->assertSame('/es/', ai_translate_lang_param_target_path('/', null, 'ES', 'nl'));
    }

    public function test_the_default_language_parameter_goes_to_the_unprefixed_path(): void
    {
        $this->assertSame('/', ai_translate_lang_param_target_path('/', null, 'nl', 'nl'));
        $this->assertSame('/over-ons/', ai_translate_lang_param_target_path('/over-ons', null, 'NL', 'nl'));
    }

    public function test_a_blank_lang_parameter_changes_nothing_but_the_trailing_slash(): void
    {
        $this->assertSame('/over/', ai_translate_lang_param_target_path('/over', null, '', 'nl'));
    }

    public function test_the_language_in_the_url_decides_the_served_language(): void
    {
        Functions\when('sanitize_key')->alias(static fn($k) => strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $k)));

        $this->assertSame('de', ai_translate_served_lang(null, 'de', 'nl'));
    }

    public function test_without_a_url_language_the_default_is_served(): void
    {
        Functions\when('sanitize_key')->alias(static fn($k) => strtolower((string) $k));

        $this->assertSame('nl', ai_translate_served_lang(null, null, 'nl'));
    }

    public function test_a_language_decided_earlier_beats_the_url(): void
    {
        Functions\when('sanitize_key')->alias(static fn($k) => strtolower((string) $k));

        $this->assertSame('fr', ai_translate_served_lang('FR', 'de', 'nl'));
    }

    public function test_an_empty_decided_language_falls_back_to_the_default(): void
    {
        Functions\when('sanitize_key')->alias(static fn($k) => strtolower((string) $k));

        $this->assertSame('nl', ai_translate_served_lang('', 'de', 'nl'));
    }

    public function test_non_latin_scripts_are_recognised_after_decoding(): void
    {
        $this->assertTrue(ai_translate_path_has_non_latin_script('/ru/' . rawurlencode('привет') . '/'));
        $this->assertTrue(ai_translate_path_has_non_latin_script('/ja/ほん/'));
        $this->assertTrue(ai_translate_path_has_non_latin_script('/el/γειά/'));
    }

    public function test_latin_extended_is_not_a_foreign_script(): void
    {
        $this->assertFalse(ai_translate_path_has_non_latin_script('/mt/' . rawurlencode('ħobż') . '/'));
        $this->assertFalse(ai_translate_path_has_non_latin_script('/fr/café/'));
    }

    public function test_a_path_without_language_segment_is_not_judged(): void
    {
        $this->assertFalse(ai_translate_path_has_non_latin_script('/привет/'));
        $this->assertFalse(ai_translate_path_has_non_latin_script('/'));
    }

    public function test_an_unknown_language_is_refused(): void
    {
        $this->assertTrue(ai_translate_lang_request_refused('xx', '/xx/a/', ['de'], ['fr'], false));
    }

    public function test_an_enabled_or_detectable_language_is_allowed(): void
    {
        $this->assertFalse(ai_translate_lang_request_refused('DE', '/de/a/', ['de'], [], false));
        $this->assertFalse(ai_translate_lang_request_refused('fr', '/fr/a/', [], ['FR'], false));
    }

    public function test_a_foreign_script_is_refused_for_a_latin_language_only(): void
    {
        $this->assertTrue(ai_translate_lang_request_refused('de', '/de/привет/', ['de'], [], false));
        $this->assertFalse(ai_translate_lang_request_refused('ru', '/ru/привет/', ['ru'], [], true));
    }

    public function test_the_locale_filter_maps_language_to_locale(): void
    {
        $filter = null;
        Functions\when('add_filter')->alias(function ($hook, $cb) use (&$filter) {
            $filter = $cb;
        });

        ai_translate_use_locale_of('de');
        $this->assertSame('de_DE', $filter('en_US'));

        ai_translate_use_locale_of('');
        $this->assertSame('en_US', $filter('en_US'));
    }

    public function test_the_query_string_is_kept_after_the_language_path(): void
    {
        // Cookie redirect from /?nc=a1 went to /en/ without the query string.
        $this->assertSame('https://example.com/en/?nc=a1', ai_translate_append_query('https://example.com/en/', 'nc=a1'));
        // The language code must never end up behind the query string (/?psi=2en/).
        $this->assertSame('/en/?psi=2', ai_translate_append_query(ai_translate_lang_prefixed_path('en', '/'), 'psi=2'));
        $this->assertSame('/en/over-ons/?a=1&b%5B%5D=2', ai_translate_append_query('/en/over-ons/', '?a=1&b%5B%5D=2'));
    }

    public function test_an_existing_query_and_fragment_are_respected(): void
    {
        $this->assertSame('/en/?x=1&nc=a1', ai_translate_append_query('/en/?x=1', 'nc=a1'));
        $this->assertSame('/en/?nc=a1#top', ai_translate_append_query('/en/#top', 'nc=a1'));
        $this->assertSame('/en/', ai_translate_append_query('/en/', ''));
    }

    public function test_internal_language_parameters_are_dropped(): void
    {
        $this->assertSame('/en/?utm_source=x', ai_translate_append_query('/en/', 'lang=en&utm_source=x&switch_lang=en&_lang_switch=1'));
        $this->assertSame('/en/', ai_translate_append_query('/en/', 'LANG=en'));
        $this->assertSame('/en/?language=en', ai_translate_append_query('/en/', 'language=en'), 'only exact names');
    }

    public function test_redirect_target_uses_the_query_of_the_current_request(): void
    {
        $_SERVER['REQUEST_URI'] = '/?nc=a1';
        Functions\when('esc_url_raw')->returnArg();
        Functions\when('wp_unslash')->returnArg();
        Functions\when('wp_parse_url')->alias(static fn ($url, $c = -1) => parse_url($url, $c));
        try {
            $this->assertSame('https://example.com/en/?nc=a1', ai_translate_redirect_target('https://example.com/en/'));
        } finally {
            unset($_SERVER['REQUEST_URI']);
        }
    }
}
