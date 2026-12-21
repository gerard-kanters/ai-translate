<?php

namespace AITranslate\Tests\Api;

use AITranslate\AI_Batch;
use AITranslate\Tests\Api\Stubs\FakeWp;

/**
 * What AI_Batch sends to the provider, and what it keeps of the answers.
 */
final class BatchTranslationTest extends ApiTestCase
{
    public function test_a_translation_is_returned_and_stored_so_the_next_page_view_is_free(): void
    {
        $texts = ['a' => 'Wij leveren maatwerk'];

        $this->assertSame(['a' => 'vertaald: Wij leveren maatwerk'], $this->translate($texts)['segments']);
        $this->assertSame('vertaald: Wij leveren maatwerk', $this->stored('Wij leveren maatwerk'));

        $this->assertSame(['a' => 'vertaald: Wij leveren maatwerk'], $this->translate($texts)['segments']);
        $this->assertCount(1, FakeWp::$requests);
    }

    public function test_the_request_carries_key_model_and_temperature(): void
    {
        $this->translate(['a' => 'Wij leveren maatwerk']);

        $request = FakeWp::$requests[0];
        $this->assertSame('https://api.openai.com/v1/chat/completions', $request['url']);
        $this->assertSame('Bearer sk-test', $request['headers']['Authorization']);
        $this->assertSame('gpt-4.1-mini', $request['body']['model']);
        $this->assertSame(0, $request['body']['temperature']);
    }

    public function test_a_text_that_occurs_twice_is_sent_once(): void
    {
        $result = $this->translate(['a' => 'Lees verder op de site', 'b' => ' Lees verder op de site ']);

        $this->assertSame([['a']], $this->sentIds());
        $this->assertSame($result['segments']['a'], $result['segments']['b']);
    }

    public function test_a_long_page_is_split_into_parallel_requests_of_fifteen(): void
    {
        $result = $this->translate($this->sentences(31));

        $this->assertSame([15, 15, 1], array_map('count', $this->sentIds()));
        $this->assertSame(['parallel'], array_values(array_unique(array_column(FakeWp::$requests, 'channel'))));
        $this->assertCount(31, $result['segments']);
    }

    public function test_nothing_is_sent_without_an_api_key(): void
    {
        $this->settings(['api_keys' => []]);

        $this->assertSame([], $this->translate(['a' => 'Wij leveren maatwerk'])['segments']);
        $this->assertSame([], FakeWp::$requests);
    }

    public function test_json_in_a_code_block_is_understood(): void
    {
        FakeWp::respondWith(static fn() => FakeWp::answer("Hier is het:\n```json\n{\"translations\":{\"a\":\"Wir liefern\"}}\n```"));

        $this->assertSame(['a' => 'Wir liefern'], $this->translate(['a' => 'Wij leveren'])['segments']);
    }

    public function test_only_the_segment_missing_from_an_answer_is_asked_again(): void
    {
        FakeWp::respondWith(static fn(array $request, int $n) => $n === 1
            ? FakeWp::answer('{"translations":{"a":"Erster Satz"}}')
            : FakeWp::translated($request));

        $result = $this->translate(['a' => 'Eerste zin hier', 'b' => 'Tweede zin hier']);

        $this->assertSame([['a', 'b'], ['b']], $this->sentIds());
        $this->assertSame(['a' => 'Erster Satz', 'b' => 'vertaald: Tweede zin hier'], $result['segments']);
    }

    public function test_an_unchanged_answer_is_asked_again_once_and_then_kept_provisionally(): void
    {
        $text = 'Deze zin blijft onvertaald';
        FakeWp::respondWith(static fn(array $request) => FakeWp::translated($request, ['a' => $text]));

        $result = $this->translate(['a' => $text]);

        $this->assertCount(2, FakeWp::$requests);
        $this->assertStringContainsString('NEVER return the source text unchanged', FakeWp::$requests[1]['body']['messages'][0]['content']);
        $this->assertTrue($result['provisional']);
        $this->assertNull($this->stored($text), 'a failed translation must not be stored permanently');

        $this->translate(['a' => $text]);
        $this->assertCount(2, FakeWp::$requests, 'not asked again on every page view');
    }

    public function test_latin_letters_for_a_cyrillic_language_are_asked_again(): void
    {
        FakeWp::respondWith(static fn(array $request, int $n) => FakeWp::translated($request, ['a' => $n === 1 ? 'My postavlyaem' : 'Мы поставляем']));

        $this->assertSame(['a' => 'Мы поставляем'], $this->translate(['a' => 'Wij leveren maatwerk'], 'ru')['segments']);
        $this->assertSame('Мы поставляем', $this->stored('Wij leveren maatwerk', 'ru'));
    }

    public function test_zero_data_retention_goes_with_every_request_to_openrouter(): void
    {
        $this->settings(['api_provider' => 'openrouter', 'openrouter_zdr' => true]);
        // The first answer misses a segment, so that the retry is checked as well
        FakeWp::respondWith(static fn(array $request, int $n) => $n === 1 ? FakeWp::answer('{"translations":{"a":"Erster Satz"}}') : FakeWp::translated($request));

        $this->translate(['a' => 'Eerste zin hier', 'b' => 'Tweede zin hier']);
        AI_Batch::prefetch_for_languages([['id' => 'slug', 'text' => 'Over ons bedrijf', 'type' => 'title']], ['de', 'ru'], 'nl', []);

        $this->assertCount(4, FakeWp::$requests);
        foreach (FakeWp::$requests as $i => $request) {
            $this->assertTrue($request['body']['provider']['zdr'] ?? false, "request $i ({$request['channel']})");
        }
    }

    public function test_prefetching_keeps_the_languages_that_worked(): void
    {
        FakeWp::respondWith(static fn(array $request, int $n) => $n === 1 ? FakeWp::error(500) : FakeWp::translated($request, ['slug' => 'О компании']));

        $stored = AI_Batch::prefetch_for_languages([['id' => 'slug', 'text' => 'Over ons bedrijf', 'type' => 'title']], ['de', 'ru'], 'nl', []);

        $this->assertSame(1, $stored);
        $this->assertSame(['ru'], array_keys(FakeWp::$segments));
    }
}
