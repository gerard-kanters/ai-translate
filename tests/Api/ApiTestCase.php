<?php

namespace AITranslate\Tests\Api;

use AITranslate\AI_Batch;
use AITranslate\AI_Segment_Store;
use AITranslate\AI_Translate_Core;
use AITranslate\Tests\Api\Stubs\FakeWp;
use PHPUnit\Framework\TestCase;

abstract class ApiTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FakeWp::reset();
        $this->settings();
    }

    /** Store plugin settings: OpenAI with a key, Dutch to German, plus or minus $changes. */
    protected function settings(array $changes = []): void
    {
        FakeWp::$options['ai_translate_settings'] = $changes + [
            'api_provider' => 'openai',
            'api_keys' => ['openai' => 'sk-test', 'openrouter' => 'or-test'],
            'models' => ['openai' => 'gpt-4.1-mini', 'openrouter' => 'google/gemini-3.1-flash-lite'],
            'default_language' => 'nl',
            'enabled_languages' => ['nl', 'de', 'ru'],
        ];
        AI_Translate_Core::settings(true);
    }

    /** Translate texts (id => text) and return the result of AI_Batch::translate_plan(). */
    protected function translate(array $texts, string $lang = 'de'): array
    {
        $segments = [];
        foreach ($texts as $id => $text) {
            $segments[] = ['id' => $id, 'text' => $text, 'type' => 'node'];
        }
        return AI_Batch::translate_plan(['segments' => $segments], 'nl', $lang, []);
    }

    /** $count different sentences: s1 => 'Dit is zin nummer 1 van de pagina', ... */
    protected function sentences(int $count): array
    {
        $texts = [];
        for ($i = 1; $i <= $count; $i++) {
            $texts['s' . $i] = "Dit is zin nummer $i van de pagina";
        }
        return $texts;
    }

    protected function stored(string $text, string $lang = 'de'): ?string
    {
        return FakeWp::$segments[$lang][AI_Segment_Store::hash('node', $text, $lang)] ?? null;
    }

    /** Ids sent per request, in order. */
    protected function sentIds(): array
    {
        return array_column(FakeWp::$requests, 'ids');
    }
}
