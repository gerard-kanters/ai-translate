<?php
/**
 * Bootstrap for the API tests: the real AI_Batch, AI_Translate_Core and AI_Segment_Store on top of an
 * in-memory WordPress (options, transients, segment table) and a fake HTTP layer.
 */

require_once dirname(__DIR__) . '/constants.php';
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once __DIR__ . '/stubs/FakeWp.php';
require_once __DIR__ . '/stubs/FakeWpdb.php';
require_once __DIR__ . '/stubs/wp-functions.php';
require_once __DIR__ . '/stubs/requests.php';
require_once __DIR__ . '/stubs/sleep.php';
require_once __DIR__ . '/stubs/wp-ai-client.php';

$includes = dirname(__DIR__, 2) . '/includes/';
foreach ([
    'helpers', 'glossary', 'address-form', 'reasoning-helpers', 'zdr', 'api-keys', 'model-availability', 'model-list', 'wp-ai-client', 'class-ai-translate-core',
    'class-ai-lang', 'class-ai-segment-store', 'class-ai-identical', 'class-ai-batch',
] as $file) {
    require_once $includes . $file . '.php';
}
