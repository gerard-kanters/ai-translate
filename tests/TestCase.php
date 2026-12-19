<?php
/**
 * Base test case with Brain\Monkey lifecycle management.
 */

namespace AITranslate\Tests;

use Brain\Monkey;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase as PHPUnitTestCase;

abstract class TestCase extends PHPUnitTestCase
{
    use MockeryPHPUnitIntegration;

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        // WordPress wrappers around PHP functions: behave like WordPress unless a test says otherwise.
        Monkey\Functions\when('wp_parse_url')->alias('parse_url');
        Monkey\Functions\when('wp_unslash')->returnArg();
        Monkey\Functions\when('sanitize_text_field')->alias(static function ($text) {
            return trim((string) preg_replace('/\s+/', ' ', strip_tags((string) $text)));
        });
        Monkey\Functions\when('wp_strip_all_tags')->alias(static function ($text) {
            return trim(strip_tags((string) preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text)));
        });

        \AITranslate\AI_Translate_Core::_reset();
        \AITranslate\AI_Batch::_reset();
        \AITranslate\AI_Lang::_reset();
        \AITranslate\AI_Slugs::flush_row_cache();
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }
}
