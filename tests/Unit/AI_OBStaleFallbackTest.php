<?php

namespace AITranslate\Tests\Unit;

use AITranslate\AI_Cache;
use AITranslate\AI_Lang;
use AITranslate\AI_OB;
use AITranslate\Tests\TestCase;
use Brain\Monkey\Functions;

/**
 * When a page cannot be translated again (API down, no credit), the expired translation is
 * served instead of the default-language page.
 */
class AI_OBStaleFallbackTest extends TestCase
{
    private const EN = 'Servers, storage, networking, power and cooling sourced from the leading manufacturers and '
        . 'delivered to enterprise departments, government agencies and data center operators across five '
        . 'continents. Rack servers, tower servers, blade systems and compute nodes for every workload, from '
        . 'edge deployments to hyperscale clusters. We manage the full hardware procurement cycle so your team '
        . 'can focus on deployment and support.';

    private const FR = 'Serveurs, stockage, réseau, alimentation et refroidissement provenant des principaux fabricants '
        . 'et livrés aux services informatiques, aux agences gouvernementales et aux opérateurs de centres de '
        . 'données sur cinq continents. Serveurs rack, serveurs tour, systèmes lames et nœuds de calcul pour '
        . 'chaque charge de travail. Nous gérons tout le cycle d\'achat du matériel afin que votre équipe puisse '
        . 'se concentrer sur le déploiement et le support.';

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        AI_Lang::_setDefault('en');
        $GLOBALS['wpdb'] = (object) ['prefix' => 'wp_'];
        $this->dir = sys_get_temp_dir() . '/ait-stale-' . uniqid();
        Functions\when('wp_upload_dir')->justReturn(['basedir' => $this->dir]);
        Functions\when('trailingslashit')->alias(static function ($s) {
            return rtrim($s, '/') . '/';
        });
        Functions\when('sanitize_key')->alias(static function ($s) {
            return preg_replace('/[^a-z0-9_\-]/', '', strtolower($s));
        });
        Functions\when('is_admin_bar_showing')->justReturn(false);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->dir)) {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $f) {
                $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
            }
            rmdir($this->dir);
        }
        parent::tearDown();
    }

    private function page(string $text, string $lang = 'en'): string
    {
        return '<!DOCTYPE html><html lang="' . $lang . '"><head><title>Qunetix</title></head>'
            . '<body><main><p>' . $text . '</p></main></body></html>';
    }

    private function store(string $key, string $html, int $ageDays): void
    {
        $file = AI_Cache::get_file_path($key);
        @mkdir(dirname($file), 0777, true);
        file_put_contents($file, $html);
        touch($file, time() - $ageDays * 86400);
    }

    private function fallback(?string $key, string $source, string $untranslated): string
    {
        $method = new \ReflectionMethod(AI_OB::class, 'stale_or_untranslated');
        $method->setAccessible(true);
        $ob = (new \ReflectionClass(AI_OB::class))->newInstanceWithoutConstructor();
        return $method->invoke($ob, $key, $source, $untranslated, 'fr');
    }

    public function test_cache_get_skips_expired_file_unless_asked(): void
    {
        $key = AI_Cache::key('fr', 'post:1');
        $this->store($key, $this->page(self::FR, 'fr'), 30);

        $this->assertFalse(AI_Cache::get($key));
        $this->assertSame($this->page(self::FR, 'fr'), AI_Cache::get($key, true));
    }

    public function test_expired_translation_is_served_when_translating_fails(): void
    {
        $key = AI_Cache::key('fr', 'post:1');
        $this->store($key, $this->page(self::FR, 'fr'), 30);

        $out = $this->fallback($key, $this->page(self::EN), $this->page(self::EN));

        $this->assertStringContainsString('Serveurs, stockage', $out);
        $this->assertStringNotContainsString('noindex', $out);
        $this->assertLessThan(time() - 29 * 86400, filemtime(AI_Cache::get_file_path($key)), 'file keeps its date');
    }

    public function test_without_old_translation_the_page_is_untranslated_and_noindex(): void
    {
        $out = $this->fallback(AI_Cache::key('fr', 'post:2'), $this->page(self::EN), $this->page(self::EN));

        $this->assertStringContainsString('Servers, storage', $out);
        $this->assertStringContainsString('noindex', $out);
    }

    public function test_old_cache_that_is_itself_untranslated_is_not_served(): void
    {
        $key = AI_Cache::key('fr', 'post:3');
        $this->store($key, $this->page(self::EN, 'fr') . '<!-- old -->', 30);

        $out = $this->fallback($key, $this->page(self::EN), $this->page(self::EN));

        $this->assertStringNotContainsString('<!-- old -->', $out);
        $this->assertStringContainsString('noindex', $out);
    }

    public function test_no_old_translation_for_routes_whose_cache_is_not_read(): void
    {
        $key = AI_Cache::key('fr', 'post:4');
        $this->store($key, $this->page(self::FR, 'fr'), 30);

        $out = $this->fallback(null, $this->page(self::EN), $this->page(self::EN));

        $this->assertStringNotContainsString('Serveurs', $out);
    }
}
