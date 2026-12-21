<?php
/**
 * sleep() and usleep() as seen from the plugin's namespace: noted, not waited for.
 */

namespace AITranslate;

use AITranslate\Tests\Api\Stubs\FakeWp;

function sleep(int $seconds): int
{
    FakeWp::$sleeps[] = $seconds;
    return 0;
}

function usleep(int $microseconds): void
{
}
