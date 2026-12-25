<?php

namespace AITranslate\Tests\Api;

use AITranslate\AI_Translate_Core;
use AITranslate\Tests\Api\Stubs\FakeWp;

/**
 * The website context and homepage description that the plugin has the model write, and the chat test of a model.
 */
final class HomepageTextTest extends ApiTestCase
{
    private const NEEDS_RESPONSES = 'This model is only supported in v1/responses and not in v1/chat/completions.';

    private function core(): AI_Translate_Core
    {
        return AI_Translate_Core::get_instance();
    }

    public function test_context_and_description_come_from_the_model(): void
    {
        FakeWp::respondWith(static fn() => FakeWp::answer("```\nEen <b>stem</b>app\n```"));

        $this->assertSame('Een stemapp', trim($this->core()->generate_website_context_suggestion()));
        $this->assertSame('Een stemapp', $this->core()->generate_homepage_meta_description());
        $this->assertSame(['system', 'user'], array_column(FakeWp::$requests[0]['body']['messages'], 'role'));
        $this->assertSame('https://api.openai.com/v1/chat/completions', FakeWp::$requests[1]['url']);
    }

    public function test_a_model_that_needs_responses_is_asked_again_there(): void
    {
        FakeWp::respondWith(static fn(array $request) => str_ends_with($request['url'], '/responses')
            ? FakeWp::answer('Een stemapp')
            : FakeWp::error(404, self::NEEDS_RESPONSES));

        $this->assertSame('Een stemapp', $this->core()->generate_homepage_meta_description());
        $this->assertCount(2, FakeWp::$requests);
        $this->assertArrayHasKey('instructions', FakeWp::$requests[1]['body']);
    }

    public function test_openrouter_gets_the_domain_as_user(): void
    {
        $this->settings(['api_provider' => 'openrouter']);
        FakeWp::respondWith(static fn() => FakeWp::answer('Een stemapp'));

        $this->core()->generate_website_context_suggestion('myvox.nl');
        $this->core()->generate_website_context_suggestion();

        $this->assertSame(['myvox.nl', 'example.test'], array_map(static fn(array $r) => $r['body']['user'], FakeWp::$requests));
    }

    public function test_without_a_key_the_text_is_made_locally(): void
    {
        $this->settings(['api_keys' => []]);

        $this->assertStringStartsWith('MyVox — Laat je stem horen', $this->core()->generate_website_context_suggestion());
        $this->assertSame('MyVox Laat je stem horen', $this->core()->generate_homepage_meta_description());
        $this->assertSame([], FakeWp::$requests);
    }

    public function test_a_failed_description_reports_the_error(): void
    {
        FakeWp::respondWith(static fn() => FakeWp::error(401, 'Incorrect API key'));

        $this->expectExceptionMessage('API returned error code 401');
        $this->core()->generate_homepage_meta_description();
    }

    /** @return array<string,array{0:mixed,1:string}> */
    public static function failures(): array
    {
        return [
            'message' => [FakeWp::error(401, 'Incorrect API key'), 'Chat test failed (HTTP 401): Incorrect API key'],
            'no json' => [[400, 'Bad gateway text', []], 'Chat test failed (HTTP 400): Bad gateway text'],
            'connection' => [new \RuntimeException('Could not resolve host'), 'Chat test failed: Could not resolve host'],
            'not a chat model' => [FakeWp::error(400, 'does not support chat'), 'is not supported for chat-based translations'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('failures')]
    public function test_the_chat_test_explains_a_failure($answer, string $expected): void
    {
        FakeWp::respondWith(static fn() => $answer);

        $this->expectExceptionMessage($expected);
        $this->core()->validate_api_settings('openai', 'sk-test', '', 'gpt-4.1-mini');
    }

    public function test_the_chat_test_reports_a_failure_on_responses_too(): void
    {
        FakeWp::respondWith(static fn(array $request) => str_ends_with($request['url'], '/responses')
            ? FakeWp::error(403, 'No access')
            : FakeWp::error(404, 'Use v1/responses'));

        $this->expectExceptionMessage('Chat test failed (HTTP 403): No access');
        $this->core()->validate_api_settings('openai', 'sk-test', '', 'gpt-4.1-mini');
    }
}
