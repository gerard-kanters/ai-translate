<?php

namespace AITranslate\Tests\Unit;

use AITranslate\AI_OB;
use AITranslate\Tests\TestCase;
use Brain\Monkey\Functions;

/**
 * The page cache is shared by all visitors: only pages without personal content may enter it.
 */
final class AI_OBMayStoreTest extends TestCase
{
    private function mayStore(bool $noCachePage, bool $neverCached, bool $loggedIn): bool
    {
        Functions\when('is_user_logged_in')->justReturn($loggedIn);
        return (new \ReflectionMethod(AI_OB::class, 'may_store_page'))->invoke(null, $noCachePage, $neverCached);
    }

    public function test_only_an_ordinary_page_of_an_anonymous_visitor_is_stored(): void
    {
        $this->assertTrue($this->mayStore(false, false, false));
        $this->assertFalse($this->mayStore(false, false, true), 'logged in');
        $this->assertFalse($this->mayStore(true, false, false), 'DONOTCACHEPAGE');
        $this->assertFalse($this->mayStore(false, true, false), 'cart or checkout');
    }
}
