<?php

namespace AITranslate\Tests\Unit;

use AITranslate\AI_OB;
use AITranslate\Tests\TestCase;

/**
 * A cached page keeps switcher links from when it was cached (/de/contact/, a 301). On a
 * cache hit they get the hrefs of the current render (/de/kontakt/), matched by data-lang.
 */
#[\PHPUnit\Framework\Attributes\CoversClass(AI_OB::class)]
final class AI_CachedSwitcherLinksTest extends TestCase
{
    private function refresh(string $cached, string $source): string
    {
        return (new \ReflectionMethod(AI_OB::class, 'refresh_cached_switcher_links'))->invoke(null, $cached, $source);
    }

    private function link(string $href, string $lang, string $label): string
    {
        return '<a href="' . $href . '" class="ai-language-item" role="menuitem" data-lang="' . $lang . '" data-ai-trans-skip="1"><span class="ai-language-code">' . $label . '</span></a>';
    }

    public function test_switcher_links_get_the_current_hrefs_per_language(): void
    {
        $cached = '<body><nav><a href="/pt/contacto/">Contactos</a></nav>'
            . $this->link('/de/contact/', 'de', 'DE') . $this->link('/es/contact/', 'es', 'ES')
            . $this->link('/contact/', 'nl', 'NL') . '</body>';
        $source = '<body><nav><a href="/contact/">Contact</a></nav>'
            . $this->link('/de/kontakt/', 'de', 'DE') . $this->link('/es/contacto/', 'es', 'ES')
            . $this->link('/contact/', 'nl', 'NL') . '</body>';

        $result = $this->refresh($cached, $source);

        $this->assertStringContainsString($this->link('/de/kontakt/', 'de', 'DE'), $result);
        $this->assertStringContainsString($this->link('/es/contacto/', 'es', 'ES'), $result);
        $this->assertStringContainsString($this->link('/contact/', 'nl', 'NL'), $result);
        // Translated content and other links stay as cached.
        $this->assertStringContainsString('<a href="/pt/contacto/">Contactos</a>', $result);
        $this->assertSame($result, $this->refresh($result, $source));
    }

    public function test_every_switcher_on_the_page_is_updated(): void
    {
        // Menu switcher and floating switcher both contain a DE link.
        $cached = $this->link('/de/contact/', 'de', 'DE') . '<footer>' . $this->link('/de/contact/', 'de', 'DE') . '</footer>';
        $source = $this->link('/de/kontakt/', 'de', 'DE');

        $this->assertSame(2, substr_count($this->refresh($cached, $source), 'href="/de/kontakt/"'));
    }

    public function test_language_missing_from_the_current_render_is_left_alone(): void
    {
        $cached = $this->link('/it/contact/', 'it', 'IT');
        $source = $this->link('/de/kontakt/', 'de', 'DE');

        $this->assertSame($cached, $this->refresh($cached, $source));
    }

    public function test_without_a_switcher_in_either_page_nothing_changes(): void
    {
        $cached = '<body>' . $this->link('/de/contact/', 'de', 'DE') . '</body>';
        $this->assertSame($cached, $this->refresh($cached, '<body>geen kiezer</body>'));
        $this->assertSame('<body>Inhalt</body>', $this->refresh('<body>Inhalt</body>', $cached));
    }

    public function test_special_characters_in_the_href_are_copied_literally(): void
    {
        $cached = $this->link('/ru/contact/', 'ru', 'RU');
        $source = $this->link('/ru/%d0%ba%d0%be%d0%bd%d1%82%d0%b0%d0%ba%d1%82/$1', 'ru', 'RU');

        $this->assertStringContainsString('href="/ru/%d0%ba%d0%be%d0%bd%d1%82%d0%b0%d0%ba%d1%82/$1"', $this->refresh($cached, $source));
    }
}
