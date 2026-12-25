<?php

namespace AITranslate\Tests\Api;

use AITranslate\AI_Translate_Core;
use AITranslate\Tests\Api\Stubs\FakeWp;

use const AITranslate\LIVE_MODELS_OPTION;

/**
 * A model that a connector of WordPress stopped offering.
 */
final class WordPressAiRetiredModelTest extends ApiTestCase
{
    /** The models the connectors offered at the last refresh. */
    private function offered(string ...$ids): void
    {
        AI_Translate_Core::store_live_models('wordpress', $ids);
    }

    private function preferred(string $provider): string
    {
        return AI_Translate_Core::default_model_lists()[$provider][0];
    }

    public function test_the_best_model_of_the_same_connector_takes_over_with_a_notice(): void
    {
        $claude = 'anthropic/' . $this->preferred('anthropic');
        $this->offered('openai/' . $this->preferred('openai'), 'anthropic/claude-other', $claude);

        $this->assertSame($claude, AI_Translate_Core::effective_model('wordpress', 'anthropic/claude-old'));
        $this->assertStringContainsString($claude, AI_Translate_Core::unavailable_model_notice('wordpress', 'anthropic/claude-old'));
    }

    public function test_the_replacement_is_used_for_translating(): void
    {
        $this->offered('openai/' . $this->preferred('openai'));
        $this->settings(['api_provider' => 'wordpress', 'api_keys' => [], 'models' => ['wordpress' => 'openai/gpt-old']]);

        $this->translate(['a' => 'Wij leveren maatwerk']);

        $this->assertSame($this->preferred('openai'), FakeWp::$requests[0]['body']['model']);
    }

    public function test_without_a_replacement_the_notice_asks_for_another_model(): void
    {
        $this->offered('mistral/small', 'openai/' . $this->preferred('openai'));

        $this->assertSame('mistral/old', AI_Translate_Core::effective_model('wordpress', 'mistral/old'));
        $this->assertStringContainsString('Pick another model', AI_Translate_Core::unavailable_model_notice('wordpress', 'mistral/old'));
    }

    public function test_a_connector_that_did_not_answer_keeps_its_model(): void
    {
        $this->offered('openai/' . $this->preferred('openai'));

        $this->assertSame('anthropic/claude-x', AI_Translate_Core::effective_model('wordpress', 'anthropic/claude-x'));
        $this->assertSame('', AI_Translate_Core::unavailable_model_notice('wordpress', 'anthropic/claude-x'));
    }

    public function test_a_connector_that_is_missing_in_a_refresh_keeps_its_last_list(): void
    {
        $gpt = 'openai/' . $this->preferred('openai');
        $this->offered($gpt, 'google/gemini-x');
        $this->offered('google/gemini-x');

        $this->assertSame($gpt, AI_Translate_Core::effective_model('wordpress', 'openai/gpt-old'));
    }

    public function test_an_offered_model_is_left_alone(): void
    {
        $this->offered('openai/gpt-x', 'openai/' . $this->preferred('openai'));

        $this->assertSame('openai/gpt-x', AI_Translate_Core::effective_model('wordpress', 'openai/gpt-x'));
        $this->assertSame('', AI_Translate_Core::unavailable_model_notice('wordpress', 'openai/gpt-x'));
    }

    public function test_other_providers_still_get_their_first_model_that_is_offered(): void
    {
        $second = AI_Translate_Core::default_model_lists()['openai'][1];
        FakeWp::$options[LIVE_MODELS_OPTION] = ['openai' => ['ids' => ['gpt-x', $second], 'ts' => time()]];

        $this->assertSame($second, AI_Translate_Core::effective_model('openai', 'gpt-old'));
    }
}
