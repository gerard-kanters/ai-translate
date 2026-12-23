<?php

namespace AITranslate\Tests\Unit;

use AITranslate\Tests\TestCase;
use Brain\Monkey\Functions;

/**
 * The language switcher links to the same URL as hreflang (translated slug), so a click or a
 * crawl does not go through a 301 from the default-language slug (/de/contact/ -> /de/kontakt/).
 */
final class SwitcherUrlsTest extends TestCase
{
    /** @var array<string,string> Stored translated slugs of post 12 (contact) per language. */
    private array $slugs = ['nl' => 'contact', 'de' => 'kontakt', 'fr' => 'contactez-nous'];

    private string $home = 'https://netcare.nl';

    protected function setUp(): void
    {
        parent::setUp();
        require_once dirname(__DIR__, 2) . '/includes/switcher-urls.php';

        Functions\when('sanitize_key')->alias(static fn($k) => strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $k)));
        Functions\when('wp_parse_url')->alias(static fn($url, $component = -1) => parse_url((string) $url, $component));
        Functions\when('trailingslashit')->alias(static fn($s) => rtrim((string) $s, '/') . '/');
        Functions\when('get_option')->alias(function ($name, $default = false) {
            if ($name === 'home') {
                return $this->home;
            }
            return $name === 'page_on_front' ? 5 : $default;
        });
        Functions\when('home_url')->alias(fn($path = '') => $this->home . '/' . ltrim((string) $path, '/'));
        Functions\when('ai_translate_site_path')->alias(fn() => rtrim((string) parse_url($this->home, PHP_URL_PATH), '/'));
        // Real function lives in permalinks.php (with hooks); same contract: path or null.
        Functions\when('ai_translate_build_translated_path')->alias(function ($post_id, $lang, $default, $trail = '/') {
            if ((int) $post_id !== 12 || !isset($this->slugs[$lang])) {
                return null;
            }
            $prefix = $lang === $default ? '' : '/' . $lang;
            return $prefix . '/' . $this->slugs[$lang] . $trail;
        });
        Functions\when('get_permalink')->justReturn('https://netcare.nl/contact/');
    }

    public function test_singular_page_links_to_the_translated_slug(): void
    {
        $this->assertSame('/de/kontakt/', ai_translate_switcher_href('de', 'nl', '/contact/', 12));
        $this->assertSame('/fr/contactez-nous/', ai_translate_switcher_href('fr', 'nl', '/contact/', 12));
    }

    public function test_switcher_link_equals_the_hreflang_url(): void
    {
        $hreflang = \AITranslate\AI_SEO::get_translated_url(12, 'de');

        $this->assertSame('https://netcare.nl/de/kontakt/', $hreflang);
        $this->assertSame((string) parse_url($hreflang, PHP_URL_PATH), ai_translate_switcher_href('de', 'nl', '/contact/', 12));
    }

    public function test_without_a_translated_slug_the_language_prefix_and_path_are_used(): void
    {
        // No slug for "en" and no translation available: same as before (prefix + original path).
        Functions\when('get_permalink')->justReturn(false);

        $this->assertSame('/en/contact/', ai_translate_switcher_href('en', 'nl', '/contact/', 12));
    }

    public function test_front_page_links_to_the_language_root(): void
    {
        $this->assertSame('/de/', ai_translate_switcher_href('de', 'nl', '/', 0));
        $this->assertSame('/de/', ai_translate_switcher_href('de', 'nl', '/', 5));
        $this->assertSame('/', ai_translate_switcher_href('nl', 'nl', '/', 0));
    }

    public function test_archive_and_search_keep_prefix_plus_path(): void
    {
        $this->assertSame('/de/category/nieuws/', ai_translate_switcher_href('de', 'nl', '/category/nieuws/', null));
        $this->assertSame('/category/nieuws/', ai_translate_switcher_href('nl', 'nl', '/category/nieuws/', null));
    }

    public function test_default_language_from_a_translated_page_uses_the_original_slug(): void
    {
        // On /de/kontakt/ the canonical path is already the original one: /contact/.
        $this->assertSame('/contact/', ai_translate_switcher_href('nl', 'nl', '/contact/', 12));
    }

    public function test_default_language_keeps_the_parent_child_path(): void
    {
        $this->assertSame('/diensten/contact/', ai_translate_switcher_href('nl', 'nl', '/diensten/contact/', 12));
    }

    public function test_subdirectory_install_keeps_the_directory(): void
    {
        $this->home = 'https://example.com/moretti';

        $this->assertSame('/moretti/de/kontakt/', ai_translate_switcher_href('de', 'nl', '/contact/', 12));
        $this->assertSame('/moretti/contact/', ai_translate_switcher_href('nl', 'nl', '/contact/', 12));
        $this->assertSame('/moretti/de/', ai_translate_switcher_href('de', 'nl', '/', 0));
        $this->assertSame('/moretti/de/tag/ai/', ai_translate_switcher_href('de', 'nl', '/tag/ai/', null));
    }

    public function test_post_id_per_view(): void
    {
        $view = ['front' => false, '404' => false, 'search' => false, 'singular' => false, 'home' => false];
        Functions\when('is_front_page')->alias(function () use (&$view) { return $view['front']; });
        Functions\when('is_404')->alias(function () use (&$view) { return $view['404']; });
        Functions\when('is_search')->alias(function () use (&$view) { return $view['search']; });
        Functions\when('is_singular')->alias(function () use (&$view) { return $view['singular']; });
        Functions\when('is_home')->alias(function () use (&$view) { return $view['home']; });
        Functions\when('get_queried_object_id')->justReturn(12);

        $this->assertNull(ai_translate_switcher_post_id(), 'archive');

        $view['front'] = true;
        $this->assertSame(0, ai_translate_switcher_post_id(), 'front page');

        $view = ['front' => false, '404' => false, 'search' => false, 'singular' => true, 'home' => false];
        $this->assertSame(12, ai_translate_switcher_post_id(), 'singular');

        $view = ['front' => false, '404' => false, 'search' => true, 'singular' => false, 'home' => false];
        $this->assertNull(ai_translate_switcher_post_id(), 'search');

        $view = ['front' => false, '404' => true, 'search' => false, 'singular' => false, 'home' => false];
        $this->assertNull(ai_translate_switcher_post_id(), '404');
    }

    public function test_split_lang_path_separates_the_language_prefix(): void
    {
        $this->assertSame(['de', '/kontakt/'], ai_translate_split_lang_path('/de/kontakt/', 'nl'));
        $this->assertSame(['fr', '/'], ai_translate_split_lang_path('/FR', 'nl'));
        $this->assertSame(['nl', '/contact/'], ai_translate_split_lang_path('/contact/', 'nl'));
        $this->assertSame(['nl', '/'], ai_translate_split_lang_path('/', 'nl'));
        $this->assertSame(['nl', '/'], ai_translate_split_lang_path('', 'nl'));
        $this->assertSame(['nl', '/deutsch/'], ai_translate_split_lang_path('/deutsch/', 'nl'), 'no prefix');
    }

    public function test_credit_url_links_to_the_plugin_page_in_the_page_language(): void
    {
        $this->assertSame('https://netcare.nl/product/ai-translate-voor-wordpress/', ai_translate_credit_url('nl'));
        $this->assertSame('https://netcare.nl/en/product/ai-translate-go-international/', ai_translate_credit_url('en'));
        $this->assertSame('https://netcare.nl/de/product/ki-%C3%BCbersetzung-international-expandieren/', ai_translate_credit_url('DE'));
    }

    public function test_credit_url_falls_back_to_english_for_a_language_netcare_lacks(): void
    {
        $this->assertSame('https://netcare.nl/en/product/ai-translate-go-international/', ai_translate_credit_url('vi'));
        $this->assertSame('https://netcare.nl/en/product/ai-translate-go-international/', ai_translate_credit_url(''));
    }
}
