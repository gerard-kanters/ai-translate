<?php

namespace AITranslate\Tests\Unit;

use AITranslate\AI_SVG;
use AITranslate\Tests\TestCase;
use Brain\Monkey\Functions;

#[\PHPUnit\Framework\Attributes\CoversClass(\AITranslate\AI_SVG::class)]
final class AI_SVGTest extends TestCase
{
    private const SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 960 440">'
        . '<text x="480" y="45" font-size="22">De Drie Golven</text>'
        . '<text x="10" y="90" font-size="13"><tspan>DREIGING</tspan> <tspan> Legacy-code scans </tspan></text>'
        . '<text x="10" y="120">→</text>'
        . '<text x="10" y="140" style="fill:#fff;font-size:14px">Oplossing</text>'
        . '</svg>';

    protected function setUp(): void
    {
        parent::setUp();
        Functions\when('wp_parse_url')->alias(static function ($url, $component = -1) {
            return parse_url($url, $component);
        });
        Functions\when('esc_url')->returnArg();
    }

    public function test_find_svg_urls_only_returns_img_svg_sources(): void
    {
        $html = '<p><a href="/x.svg"><img class="a" src="https://example.com/wp-content/uploads/2026/08/a.svg" alt=""></a>'
            . '<img src="/wp-content/uploads/b.png"><img src=\'/wp-content/uploads/c.svg?ver=2\'>'
            . '<img src="https://example.com/wp-content/uploads/2026/08/a.svg"></p>';

        $this->assertSame(
            ['https://example.com/wp-content/uploads/2026/08/a.svg', '/wp-content/uploads/c.svg?ver=2'],
            AI_SVG::find_svg_urls($html)
        );
    }

    public function test_locate_maps_local_upload_to_path_and_prefix(): void
    {
        $loc = AI_SVG::locate(
            'https://example.com/wp-content/uploads/2026/08/a.svg',
            'https://example.com/wp-content/uploads',
            '/var/www/wp-content/uploads',
            ['example.com']
        );

        $this->assertSame('/var/www/wp-content/uploads/2026/08/a.svg', $loc['path']);
        $this->assertSame('https://example.com/wp-content/uploads', $loc['prefix']);
    }

    public function test_locate_accepts_relative_url(): void
    {
        $loc = AI_SVG::locate('/wp-content/uploads/a.svg?ver=1', 'https://example.com/wp-content/uploads', '/u', ['example.com']);

        $this->assertSame('/u/a.svg', $loc['path']);
        $this->assertSame('/wp-content/uploads', $loc['prefix']);
    }

    public function test_locate_rejects_foreign_host_traversal_and_own_copies(): void
    {
        $base = 'https://example.com/wp-content/uploads';
        $this->assertNull(AI_SVG::locate('https://cdn.other.com/wp-content/uploads/a.svg', $base, '/u', ['example.com']));
        $this->assertNull(AI_SVG::locate('/wp-content/uploads/../wp-config.svg', $base, '/u', ['example.com']));
        $this->assertNull(AI_SVG::locate('/wp-content/uploads/ai-translate/cache/en/svg/a.svg', $base, '/u', ['example.com']));
        $this->assertNull(AI_SVG::locate('/wp-content/themes/a.svg', $base, '/u', ['example.com']));
    }

    public function test_extract_texts_skips_texts_without_letters(): void
    {
        $this->assertSame(['De Drie Golven', 'DREIGING', 'Legacy-code scans', 'Oplossing'], AI_SVG::extract_texts(self::SVG));
    }

    public function test_extract_texts_rejects_entities_and_non_svg(): void
    {
        $this->assertSame([], AI_SVG::extract_texts('<!DOCTYPE svg [<!ENTITY x "y">]><svg xmlns="http://www.w3.org/2000/svg"><text>&x;</text></svg>'));
        $this->assertSame([], AI_SVG::extract_texts('<html><text>Hallo</text></html>'));
    }

    public function test_translate_svg_replaces_text_and_keeps_whitespace(): void
    {
        $out = AI_SVG::translate_svg(self::SVG, [
            'De Drie Golven' => 'The Three Waves',
            'DREIGING' => 'THREAT',
            'Legacy-code scans' => 'Legacy code scans',
        ]);

        $this->assertStringContainsString('>The Three Waves<', $out);
        $this->assertStringContainsString('<tspan>THREAT</tspan> <tspan> Legacy code scans </tspan>', $out);
        $this->assertStringContainsString('>→<', $out);
        $this->assertStringContainsString('>Oplossing<', $out);
        $this->assertStringContainsString('font-size="22"', $out);
    }

    public function test_translate_svg_shrinks_font_for_longer_text(): void
    {
        $out = AI_SVG::translate_svg(self::SVG, [
            'De Drie Golven' => 'Die drei KI-Wellen', // 14 -> 18 chars: 22 * 14/18 = 17.1
            'Oplossing' => 'Lösungsansatz und mehr Text', // far longer: capped at 0.7
        ]);

        $this->assertStringContainsString('font-size="17.1"', $out);
        $this->assertStringContainsString('font-size:9.8px', $out);
    }

    public function test_translate_svg_returns_null_for_invalid_xml(): void
    {
        $this->assertNull(AI_SVG::translate_svg('<svg><text>open', ['open' => 'x']));
    }

    public function test_rewrite_urls_rewrites_src_and_link(): void
    {
        $old = 'https://example.com/wp-content/uploads/2026/08/a.svg';
        $new = 'https://example.com/wp-content/uploads/ai-translate/cache/en/svg/a-123.svg';
        $html = '<a href="' . $old . '"><img src="' . $old . '" alt="x"></a><p>' . $old . '</p>';

        $out = AI_SVG::rewrite_urls($html, [$old => $new]);

        $this->assertSame('<a href="' . $new . '"><img src="' . $new . '" alt="x"></a><p>' . $old . '</p>', $out);
    }

    public function test_apply_without_files_returns_html_unchanged(): void
    {
        $this->assertSame('<p>x</p>', AI_SVG::apply('<p>x</p>', ['segments' => [], 'files' => []], []));
    }
}
