<?php

namespace AITranslate\Tests\Unit;

use AITranslate\AI_Lang;
use AITranslate\AI_SEO;
use AITranslate\Tests\TestCase;
use Brain\Monkey\Functions;

#[\PHPUnit\Framework\Attributes\CoversClass(\AITranslate\AI_SEO::class)]
final class AI_SEOSocialImageTest extends TestCase
{
    private const UPLOADS = 'https://example.com/wp-content/uploads/2026/12/';

    /** @var string[] */
    private array $tmpFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        Functions\when('wp_parse_url')->alias(fn($u, $c = -1) => parse_url((string) $u, $c));
        Functions\when('wp_basename')->alias(fn($p) => basename((string) $p));
        Functions\when('esc_url_raw')->returnArg();
        Functions\when('wp_getimagesize')->justReturn([2400, 1600]);
        Functions\when('wp_get_original_image_url')->justReturn(false);
        Functions\when('wp_get_original_image_path')->justReturn(false);
        Functions\when('wp_get_attachment_metadata')->justReturn(false);
    }

    protected function tearDown(): void
    {
        foreach ($this->tmpFiles as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    private function tmpImage(string $ext, int $bytes): string
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ait-social-' . uniqid() . '.' . $ext;
        file_put_contents($path, str_repeat('x', $bytes));
        $this->tmpFiles[] = $path;
        return $path;
    }

    public function test_jpeg_only_attachment_keeps_its_large_image(): void
    {
        Functions\when('wp_get_attachment_image_src')->justReturn([self::UPLOADS . 'photo-1024x683.jpg', 1024, 683, true]);
        Functions\expect('wp_get_original_image_url')->never();

        $this->assertSame(
            ['url' => self::UPLOADS . 'photo-1024x683.jpg', 'width' => 1024, 'height' => 683, 'mime' => 'image/jpeg'],
            AI_SEO::socialImage(12)
        );
    }

    public function test_avif_large_image_falls_back_to_jpeg_original(): void
    {
        $original = $this->tmpImage('jpg', 300000);
        Functions\when('wp_get_attachment_image_src')->justReturn([self::UPLOADS . 'photo-1024x683-jpg.avif', 1024, 683, true]);
        Functions\when('wp_get_original_image_url')->justReturn(self::UPLOADS . 'photo.jpg');
        Functions\when('wp_get_original_image_path')->justReturn($original);

        $this->assertSame(
            ['url' => self::UPLOADS . 'photo.jpg', 'width' => 2400, 'height' => 1600, 'mime' => 'image/jpeg'],
            AI_SEO::socialImage(13)
        );
    }

    public function test_png_logo_is_kept(): void
    {
        Functions\when('wp_get_attachment_image_src')->justReturn([self::UPLOADS . 'logo.png', 512, 128, false]);

        $this->assertSame(
            ['url' => self::UPLOADS . 'logo.png', 'width' => 512, 'height' => 128, 'mime' => 'image/png'],
            AI_SEO::socialImage(14)
        );
    }

    public function test_large_original_uses_jpeg_source_of_the_size(): void
    {
        $original = $this->tmpImage('jpg', 5 * 1024 * 1024);
        Functions\when('wp_get_attachment_image_src')->justReturn([self::UPLOADS . 'photo-1024x683-jpg.webp', 1024, 683, true]);
        Functions\when('wp_get_original_image_url')->justReturn(self::UPLOADS . 'photo.jpg');
        Functions\when('wp_get_original_image_path')->justReturn($original);
        Functions\when('wp_get_attachment_metadata')->justReturn([
            'width' => 6000,
            'height' => 4000,
            'sizes' => [
                'large' => [
                    'file' => 'photo-1024x683-jpg.webp',
                    'width' => 1024,
                    'height' => 683,
                    'sources' => [
                        'image/jpeg' => ['file' => 'photo-1024x683.jpg', 'filesize' => 90000],
                        'image/webp' => ['file' => 'photo-1024x683-jpg.webp', 'filesize' => 40000],
                    ],
                ],
            ],
        ]);

        $this->assertSame(
            ['url' => self::UPLOADS . 'photo-1024x683.jpg', 'width' => 1024, 'height' => 683, 'mime' => 'image/jpeg'],
            AI_SEO::socialImage(15)
        );
    }

    public function test_webp_original_without_jpeg_source_keeps_current_image(): void
    {
        $original = $this->tmpImage('webp', 1000);
        Functions\when('wp_get_attachment_image_src')->justReturn([self::UPLOADS . 'pic-1024x683.webp', 1024, 683, true]);
        Functions\when('wp_get_original_image_url')->justReturn(self::UPLOADS . 'pic.webp');
        Functions\when('wp_get_original_image_path')->justReturn($original);
        Functions\when('wp_get_attachment_metadata')->justReturn(['sizes' => ['large' => ['width' => 1024, 'height' => 683]]]);

        $this->assertSame(
            ['url' => self::UPLOADS . 'pic-1024x683.webp', 'width' => 1024, 'height' => 683, 'mime' => 'image/webp'],
            AI_SEO::socialImage(16)
        );
    }

    public function test_missing_attachment_gives_null(): void
    {
        Functions\when('wp_get_attachment_image_src')->justReturn(false);

        $this->assertNull(AI_SEO::socialImage(17));
        $this->assertNull(AI_SEO::socialImage(0));
    }

    public function test_custom_logo_og_image_uses_jpeg_original_and_updates_dimensions(): void
    {
        $original = $this->tmpImage('jpg', 1000);
        AI_Lang::_setDefault('nl');
        Functions\when('get_option')->alias(fn($key, $default = false) => ($key === 'home' || $key === 'siteurl') ? 'https://example.com' : $default);
        Functions\when('trailingslashit')->alias(fn($s) => rtrim((string) $s, '/') . '/');
        Functions\when('home_url')->alias(fn($path = '') => 'https://example.com/' . ltrim((string) $path, '/'));
        Functions\when('is_admin')->justReturn(false);
        Functions\when('is_front_page')->justReturn(false);
        Functions\when('is_home')->justReturn(false);
        Functions\when('is_singular')->justReturn(false);
        Functions\when('is_archive')->justReturn(false);
        Functions\when('is_404')->justReturn(false);
        Functions\when('is_search')->justReturn(false);
        Functions\when('get_queried_object_id')->justReturn(0);
        Functions\when('get_bloginfo')->justReturn('');
        Functions\when('sanitize_key')->alias(fn($s) => strtolower(preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) $s)));
        Functions\when('apply_filters')->alias(fn($tag, $value = null) => $value);
        Functions\when('get_theme_mod')->alias(fn($name) => $name === 'custom_logo' ? 21 : 0);
        Functions\when('wp_get_attachment_image_src')->justReturn([self::UPLOADS . 'logo-jpg.avif', 600, 200, false]);
        Functions\when('wp_get_original_image_url')->justReturn(self::UPLOADS . 'logo.jpg');
        Functions\when('wp_get_original_image_path')->justReturn($original);
        Functions\when('wp_getimagesize')->justReturn([600, 200]);
        Functions\when('ai_translate_strip_site_path')->returnArg();

        $doc = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8" ?><html><head><title>Pagina</title>'
            . '<meta property="og:image:width" content="1">'
            . '<meta property="og:image:height" content="1"></head><body></body></html>');
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        AI_SEO::inject_dom($doc, new \DOMXPath($doc), 'nl');
        $x = new \DOMXPath($doc);

        $this->assertSame(self::UPLOADS . 'logo.jpg', $x->query('//meta[@property="og:image"]')->item(0)?->getAttribute('content'));
        $this->assertSame('600', $x->query('//meta[@property="og:image:width"]')->item(0)?->getAttribute('content'));
        $this->assertSame('200', $x->query('//meta[@property="og:image:height"]')->item(0)?->getAttribute('content'));
    }
}
