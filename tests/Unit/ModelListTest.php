<?php

namespace AITranslate\Tests\Unit;

use AITranslate\Model_List_Exception;
use AITranslate\Tests\TestCase;
use Brain\Monkey\Functions;

use function AITranslate\fetch_model_rows;

final class ModelListTest extends TestCase
{
    private function answer(int $status, string $body): void
    {
        Functions\when('wp_remote_get')->justReturn([]);
        Functions\when('is_wp_error')->justReturn(false);
        Functions\when('wp_remote_retrieve_body')->justReturn($body);
        Functions\when('wp_remote_retrieve_response_code')->justReturn($status);
        Functions\when('esc_html')->alias('htmlspecialchars');
        Functions\when('__')->returnArg();
    }

    private function failure(): Model_List_Exception
    {
        try {
            fetch_model_rows('custom', 'https://example.test/v1/', []);
        } catch (Model_List_Exception $e) {
            return $e;
        }
        $this->fail('No exception');
    }

    public function test_the_rows_of_the_answer_are_returned(): void
    {
        $this->answer(200, '{"data":[{"id":"a"}]}');
        $this->assertSame([['id' => 'a']], fetch_model_rows('openai', 'https://example.test/v1', []));
    }

    public function test_a_refusal_keeps_status_and_answer_and_escapes_the_message(): void
    {
        $this->answer(401, '<b>no</b>');
        $e = $this->failure();
        $this->assertSame([401, '<b>no</b>'], [$e->status, $e->detail]);
        $this->assertSame('HTTP 401 &lt;b&gt;no&lt;/b&gt;', $e->getMessage());
    }

    public function test_an_answer_without_a_list_is_an_error(): void
    {
        $this->answer(200, '{"models":[]}');
        $this->assertSame('Invalid response from API', $this->failure()->getMessage());
    }
}
