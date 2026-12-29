<?php

namespace AITranslate\Tests\Unit;

use AITranslate\AI_OB;
use AITranslate\Tests\TestCase;

class AI_OBErrorResponseTest extends TestCase
{
    private const PAGE = '<!DOCTYPE html><html lang="nl"><head><title>Nieuws</title></head><body><header>Menu</header>%s</body></html>';

    public function test_error_screen_after_a_partly_rendered_page_is_an_error(): void
    {
        $html = sprintf(self::PAGE, '<div class="wp-die-message"><p>Er heeft zich een kritieke fout voorgedaan.</p></div>');

        $this->assertTrue(AI_OB::is_error_response($html, 200));
        $this->assertTrue(AI_OB::is_error_response($html));
    }

    public function test_server_error_status_is_an_error(): void
    {
        $html = sprintf(self::PAGE, '<main><h1>Nieuws</h1></main>');

        $this->assertTrue(AI_OB::is_error_response($html, 500));
        $this->assertTrue(AI_OB::is_error_response($html, 503));
    }

    public function test_normal_and_not_found_pages_are_not_errors(): void
    {
        $html = sprintf(self::PAGE, '<main><h1>Nieuws</h1></main>');

        $this->assertFalse(AI_OB::is_error_response($html, 200));
        $this->assertFalse(AI_OB::is_error_response($html, 404));
        $this->assertFalse(AI_OB::is_error_response($html));
    }

    public function test_article_about_the_error_screen_is_not_an_error(): void
    {
        $html = sprintf(self::PAGE, '<pre>&lt;div class="wp-die-message"&gt;</pre>');

        $this->assertFalse(AI_OB::is_error_response($html, 200));
    }
}
