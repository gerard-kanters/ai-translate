<?php
/**
 * PHPUnit bootstrap for AI Translate unit tests.
 *
 * Defines WordPress constants and loads stub classes before loading
 * the real plugin classes under test. Brain\Monkey handles WP function
 * mocking at runtime inside each test case.
 */

define('ABSPATH', '/tmp/wordpress/');
define('DB_NAME', 'test_db');
define('HOUR_IN_SECONDS', 3600);
define('DAY_IN_SECONDS', 86400);
define('ARRAY_A', 'ARRAY_A');
define('OBJECT', 'OBJECT');

require_once dirname(__DIR__) . '/vendor/autoload.php';

// Stub plugin classes that are dependencies (not under test themselves)
require_once __DIR__ . '/stubs/class-stubs.php';
require_once __DIR__ . '/stubs/wp-rest-stubs.php';
require_once __DIR__ . '/stubs/wp-sitemap-stubs.php';

// Load the actual plugin classes being tested
$includes = dirname(__DIR__) . '/includes/';
require_once $includes . 'helpers.php';
require_once $includes . 'glossary.php';
require_once $includes . 'request-path.php';
require_once $includes . 'routing-query.php';
require_once $includes . 'reasoning-helpers.php';
require_once $includes . 'zdr.php';
require_once $includes . 'api-keys.php';
require_once $includes . 'model-availability.php';
require_once $includes . 'language-redirect.php';
require_once $includes . 'catalog-strings.php';
require_once $includes . 'class-ai-dom.php';
require_once $includes . 'class-ai-cache.php';
require_once $includes . 'class-ai-slugs.php';
require_once $includes . 'class-ai-segment-store.php';
require_once $includes . 'class-ai-identical.php';
require_once $includes . 'class-ai-cli.php';
require_once $includes . 'class-ai-rest-strings.php';
require_once $includes . 'class-ai-settings-sanitizer.php';
require_once $includes . 'class-ai-seo.php';
require_once $includes . 'class-ai-svg.php';
require_once $includes . 'class-ai-404-recovery.php';
require_once $includes . 'class-ai-url.php';
require_once $includes . 'class-ai-ob.php';
require_once $includes . 'class-ai-sitemap.php';
