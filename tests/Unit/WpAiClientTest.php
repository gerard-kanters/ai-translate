<?php

namespace AITranslate\Tests\Unit;

use PHPUnit\Framework\TestCase;

use function AITranslate\find_preferred_model;
use function AITranslate\wp_ai_custom_options;
use function AITranslate\wp_ai_default_reasoning;
use function AITranslate\wp_ai_message_text;
use function AITranslate\wp_ai_preferred_models;
use function AITranslate\wp_ai_split_model;

final class WpAiClientTest extends TestCase
{
    public function test_the_model_part_may_contain_slashes(): void
    {
        $this->assertSame(['openai', 'gpt-6-luna'], wp_ai_split_model('openai/gpt-6-luna'));
        $this->assertSame(['openrouter', 'google/gemini'], wp_ai_split_model('openrouter/google/gemini'));
        $this->assertSame(['', 'gpt-6-luna'], wp_ai_split_model('gpt-6-luna'));
    }

    public function test_system_and_user_messages_are_separated(): void
    {
        $body = ['messages' => [['role' => 'system', 'content' => 'Translate.'], ['role' => 'user', 'content' => 'Hallo']]];

        $this->assertSame('Translate.', wp_ai_message_text($body, true));
        $this->assertSame('Hallo', wp_ai_message_text($body, false));
        $this->assertSame('', wp_ai_message_text([], true));
    }

    public function test_thinking_is_limited_where_the_format_is_known(): void
    {
        $this->assertSame(['reasoning' => ['effort' => 'low']], wp_ai_default_reasoning('openai/gpt-6-luna', 'low'));
        $this->assertSame([], wp_ai_default_reasoning('openai/gpt-4.1-mini', ''));
        $this->assertSame(['thinking' => ['type' => 'disabled']], wp_ai_default_reasoning('anthropic/claude-haiku-5-5', ''));
        $this->assertSame([], wp_ai_default_reasoning('google/gemini-3.1-flash-lite', 'none'));
    }

    public function test_only_reasoning_parameters_become_custom_options(): void
    {
        $body = ['model' => 'openai/x', 'max_tokens' => 64, 'reasoning' => ['effort' => 'low']];

        $this->assertSame(['reasoning' => ['effort' => 'low']], wp_ai_custom_options('openai', $body));
    }

    public function test_google_gets_its_own_thinking_format(): void
    {
        $this->assertSame(['generationConfig.thinkingConfig' => ['thinkingLevel' => 'low']], wp_ai_custom_options('google', ['reasoning_effort' => 'low']));
        $this->assertSame(['generationConfig.thinkingConfig' => ['thinkingBudget' => 0]], wp_ai_custom_options('google', ['reasoning_effort' => 'none']));
    }

    public function test_the_preferred_model_is_found_for_each_connector(): void
    {
        $preferred = wp_ai_preferred_models(['openai' => ['gpt-6-luna'], 'openrouter' => ['google/gemini-3.1-flash-lite'], 'anthropic' => ['claude-haiku-5-5']]);

        $this->assertSame('openai/gpt-6-luna', find_preferred_model(['google/gemini-3.1-flash-lite', 'openai/gpt-6-luna'], $preferred));
        $this->assertSame('google/gemini-3.1-flash-lite', find_preferred_model(['google/gemini-3.1-flash-lite', 'google/other'], $preferred));
        $this->assertSame('anthropic/claude-haiku-5-5-20260101', find_preferred_model(['anthropic/claude-haiku-5-5-20260101'], $preferred));
        $this->assertSame('openrouter/google/gemini-3.1-flash-lite', find_preferred_model(['openrouter/google/gemini-3.1-flash-lite'], $preferred));
        $this->assertNull(find_preferred_model(['mistral/small'], $preferred));
        $this->assertSame('claude-sonnet-9', find_preferred_model(['claude-opus-9', 'claude-sonnet-9'], [], ['/^claude-sonnet/i', '/^claude/i']));
    }
}
