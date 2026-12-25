<?php

namespace AITranslate\Tests\Api;

use AITranslate\Tests\Api\Stubs\FakeWp;

/**
 * Translating through the AI Client of WordPress 7 instead of an API of the plugin's own.
 */
final class WordPressAiTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->useModel('openai/gpt-6-luna');
    }

    private function useModel(string $model): void
    {
        $this->settings(['api_provider' => 'wordpress', 'api_keys' => [], 'models' => ['wordpress' => $model]]);
    }

    public function test_every_request_of_a_page_goes_through_the_ai_client(): void
    {
        $result = $this->translate($this->sentences(31));

        $this->assertCount(31, $result['segments']);
        $this->assertSame([15, 15, 1], array_map('count', $this->sentIds()));
        $this->assertSame(['wp-ai'], array_values(array_unique(array_column(FakeWp::$requests, 'channel'))));
        $this->assertSame('vertaald: Dit is zin nummer 1 van de pagina', $this->stored('Dit is zin nummer 1 van de pagina'));
    }

    public function test_connector_model_and_low_effort_are_passed_on(): void
    {
        $this->translate(['a' => 'Wij leveren maatwerk']);

        $body = FakeWp::$requests[0]['body'];
        $this->assertSame(['openai', 'gpt-6-luna'], [$body['connector'], $body['model']]);
        $this->assertSame(['effort' => 'low'], $body['reasoning']);
        $this->assertArrayNotHasKey('temperature', $body);
        $this->assertSame(['system', 'user'], array_column($body['messages'], 'role'));
    }

    public function test_a_refused_temperature_is_left_out_on_the_retry(): void
    {
        $this->useModel('google/gemini-3.1-flash-lite');
        FakeWp::respondWith(static fn(array $request) => isset($request['body']['temperature'])
            ? FakeWp::error(400, 'temperature is not supported')
            : FakeWp::translated($request));

        $this->assertSame(['a' => 'vertaald: Wij leveren maatwerk'], $this->translate(['a' => 'Wij leveren maatwerk'])['segments']);
        $this->assertFalse(FakeWp::$options['ai_translate_settings']['temperature_supported']['wordpress']['google/gemini-3.1-flash-lite']);
    }

    public function test_a_model_that_needs_responses_elsewhere_stays_on_chat_here(): void
    {
        \AITranslate\AI_Translate_Core::mark_model_responses_api('openai/gpt-6-luna', 'openrouter');
        \AITranslate\AI_Translate_Core::mark_model_responses_api('openai/gpt-6-luna', 'wordpress');

        $this->assertSame('/responses', \AITranslate\AI_Translate_Core::get_model_endpoint_path('openai/gpt-6-luna', 'openrouter'));
        $this->assertSame('/chat/completions', \AITranslate\AI_Translate_Core::get_model_endpoint_path('openai/gpt-6-luna', 'custom'));
        $this->assertSame('/chat/completions', \AITranslate\AI_Translate_Core::get_model_endpoint_path('openai/gpt-6-luna', 'wordpress'));
    }

    public function test_a_failed_answer_is_not_stored(): void
    {
        FakeWp::respondWith(static fn() => FakeWp::error(401, 'Incorrect API key'));

        $this->assertSame([], $this->translate(['a' => 'Wij leveren maatwerk'])['segments']);
        $this->assertNull($this->stored('Wij leveren maatwerk'));
    }
}
