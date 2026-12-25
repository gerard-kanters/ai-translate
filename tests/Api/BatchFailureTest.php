<?php

namespace AITranslate\Tests\Api;

use AITranslate\Tests\Api\Stubs\FakeWp;

use const AITranslate\ZDR_FAILURES_TRANSIENT;

/**
 * What AI_Batch does when the provider refuses, limits or does not answer.
 */
final class BatchFailureTest extends ApiTestCase
{
    private const TEXT = ['a' => 'Wij leveren maatwerk'];
    private const TRANSLATED = ['a' => 'vertaald: Wij leveren maatwerk'];

    public function test_a_server_error_is_retried(): void
    {
        FakeWp::respondWith(static fn(array $request, int $n) => $n === 1 ? FakeWp::error(500) : FakeWp::translated($request));

        $this->assertSame(self::TRANSLATED, $this->translate(self::TEXT)['segments']);
        $this->assertCount(2, FakeWp::$requests);
    }

    public function test_a_timeout_is_retried(): void
    {
        FakeWp::respondWith(static fn(array $request, int $n) => $n === 1 ? new \RuntimeException('cURL error 28') : FakeWp::translated($request));

        $this->assertSame(self::TRANSLATED, $this->translate(self::TEXT)['segments']);
    }

    public function test_only_the_failed_part_of_a_page_is_sent_again(): void
    {
        FakeWp::respondWith(static fn(array $request, int $n) => $n === 2 ? FakeWp::error(500) : FakeWp::translated($request));

        $result = $this->translate($this->sentences(31));

        $this->assertSame([15, 15, 1, 15], array_map('count', $this->sentIds()));
        $this->assertSame($this->sentIds()[1], $this->sentIds()[3]);
        $this->assertCount(31, $result['segments']);
    }

    public function test_a_rate_limit_waits_as_long_as_the_provider_asks(): void
    {
        FakeWp::respondWith(static fn(array $request, int $n) => $n <= 2 ? FakeWp::error(429, 'slow down', ['retry-after' => '7']) : FakeWp::translated($request));

        $this->assertSame(self::TRANSLATED, $this->translate(self::TEXT)['segments']);
        $this->assertSame([7], FakeWp::$sleeps);
    }

    public function test_a_lasting_rate_limit_gives_up_without_storing_anything(): void
    {
        FakeWp::respondWith(static fn() => FakeWp::error(429, 'slow down', ['retry-after' => '1']));

        $this->assertSame([], $this->translate(self::TEXT)['segments']);
        $this->assertSame([], FakeWp::$segments);
    }

    public function test_a_rejected_key_gives_no_translation_and_stores_nothing(): void
    {
        FakeWp::respondWith(static fn() => FakeWp::error(401, 'Incorrect API key provided'));

        $this->assertSame([], $this->translate(self::TEXT)['segments']);
        $this->assertSame([], FakeWp::$segments);
        $this->assertSame([], FakeWp::$sleeps);
    }

    /** A page of 200 texts (3 groups of parallel requests) stops after the first group and one single request. */
    public function test_a_long_page_does_not_keep_calling_an_api_that_refuses(): void
    {
        foreach ([401, 402] as $status) {
            FakeWp::$requests = [];
            FakeWp::respondWith(static fn() => FakeWp::error($status));

            $this->assertSame([], $this->translate($this->sentences(200))['segments']);
            $this->assertCount(7, FakeWp::$requests, "status $status");
        }
    }

    public function test_a_long_page_does_not_keep_waiting_for_a_lasting_rate_limit(): void
    {
        FakeWp::respondWith(static fn() => FakeWp::error(429, 'slow down', ['retry-after' => '10']));

        $this->translate($this->sentences(200));

        // 6 parallel requests in 4 rounds, then one single request in 2
        $this->assertCount(26, FakeWp::$requests);
        $this->assertSame([10, 10, 10], FakeWp::$sleeps);
    }

    public function test_a_model_without_a_zdr_endpoint_stops_the_page_and_warns_the_admin_until_it_works(): void
    {
        $this->settings(['api_provider' => 'openrouter', 'openrouter_zdr' => true]);
        FakeWp::respondWith(static fn() => FakeWp::error(404, 'No endpoints found matching your data policy (Zero data retention)'));

        $this->translate($this->sentences(31));
        $this->assertCount(4, FakeWp::$requests);
        $this->assertArrayHasKey('google/gemini-3.1-flash-lite', FakeWp::$transients[ZDR_FAILURES_TRANSIENT]);

        FakeWp::respondWith(static fn(array $request) => FakeWp::translated($request));
        $this->translate(self::TEXT);
        $this->assertSame([], FakeWp::$transients[ZDR_FAILURES_TRANSIENT]);
    }

    public function test_known_translations_are_still_used_and_not_sent_again_when_the_api_fails(): void
    {
        $this->translate(self::TEXT);
        FakeWp::$requests = [];
        FakeWp::respondWith(static fn() => FakeWp::error(500));

        $result = $this->translate(self::TEXT + ['b' => 'Een nieuwe zin erbij']);

        $this->assertSame(self::TRANSLATED, $result['segments']);
        $this->assertSame(['b'], array_values(array_unique(array_merge(...$this->sentIds()))));
    }

    public function test_an_answer_without_json_stores_nothing(): void
    {
        FakeWp::respondWith(static fn() => FakeWp::answer('Sorry, dat kan ik niet.'));

        $this->assertSame([], $this->translate(self::TEXT)['segments']);
        $this->assertSame([], FakeWp::$segments);
    }

    public function test_a_rejected_temperature_is_left_out_and_remembered(): void
    {
        FakeWp::respondWith(static fn(array $request) => isset($request['body']['temperature'])
            ? FakeWp::error(400, 'Unsupported value: temperature')
            : FakeWp::translated($request));

        $this->assertSame(self::TRANSLATED, $this->translate(self::TEXT)['segments']);
        $this->assertFalse(FakeWp::$options['ai_translate_settings']['temperature_supported']['openai']['gpt-4.1-mini']);

        $this->translate(['b' => 'Een andere zin hier']);
        $this->assertCount(3, FakeWp::$requests, 'the next request is right at once');
    }

    public function test_a_model_for_the_responses_api_switches_endpoint_and_is_remembered(): void
    {
        FakeWp::respondWith(static fn(array $request) => str_ends_with($request['url'], '/responses')
            ? FakeWp::translated($request)
            : FakeWp::error(404, 'This is not a chat model. Use v1/responses'));

        $this->assertSame(self::TRANSLATED, $this->translate(self::TEXT)['segments']);
        $this->assertArrayHasKey('instructions', FakeWp::$requests[1]['body']);

        $this->translate(['b' => 'Een andere zin hier']);
        $this->assertStringEndsWith('/responses', FakeWp::$requests[2]['url']);
        $this->assertCount(3, FakeWp::$requests);
    }

    public function test_when_parallel_calls_break_the_page_is_translated_one_request_at_a_time(): void
    {
        FakeWp::$parallelFailure = new \RuntimeException('curl_multi unavailable');

        $this->assertCount(20, $this->translate($this->sentences(20))['segments']);
        $this->assertSame(['single', 'single'], array_column(FakeWp::$requests, 'channel'));
    }

    public function test_a_model_that_cannot_stop_thinking_gets_the_lowest_effort_and_is_remembered(): void
    {
        $this->settings(['api_provider' => 'openrouter']);
        FakeWp::respondWith(static fn(array $request) => ($request['body']['reasoning']['effort'] ?? '') === 'low'
            ? FakeWp::translated($request)
            : FakeWp::error(400, 'Reasoning is mandatory for this endpoint and cannot be disabled'));

        $this->assertSame(self::TRANSLATED, $this->translate(self::TEXT)['segments']);
        $learned = FakeWp::$options['ai_translate_settings']['reasoning_params']['openrouter']['google/gemini-3.1-flash-lite'];
        $this->assertSame(['reasoning' => ['effort' => 'low']], $learned['params']);
    }

    public function test_one_request_at_a_time_also_waits_for_a_rate_limit(): void
    {
        FakeWp::$parallelFailure = new \RuntimeException('curl_multi unavailable');
        FakeWp::respondWith(static fn(array $request, int $n) => $n === 1 ? FakeWp::error(429, 'slow down', ['retry-after' => '7']) : FakeWp::translated($request));

        $this->assertSame(self::TRANSLATED, $this->translate(self::TEXT)['segments']);
        $this->assertSame([7], FakeWp::$sleeps);
    }

    public function test_a_lost_connection_after_a_rate_limit_still_counts_as_refused(): void
    {
        FakeWp::$parallelFailure = new \RuntimeException('curl_multi unavailable');
        // Two parts of the page fail; then the strict retry (parts of 5) is limited and loses its connection
        FakeWp::respondWith(static fn(array $request, int $n) => match (true) {
            $n <= 2 => FakeWp::error(500),
            $n === 3 => FakeWp::error(429, 'slow down', ['retry-after' => '7']),
            default => new \RuntimeException('cURL error 28'),
        });

        $this->assertSame([], $this->translate($this->sentences(20))['segments']);
        $this->assertCount(4, FakeWp::$requests);
        $this->assertSame([7], FakeWp::$sleeps);
    }

    public function test_spaces_are_trimmed_and_an_empty_translation_is_asked_again(): void
    {
        FakeWp::respondWith(static fn(array $request, int $n) => FakeWp::translated($request, $n === 1 ? ['a' => ' Erster Satz ', 'b' => ' '] : []));

        $result = $this->translate(['a' => 'Eerste zin hier', 'b' => 'Tweede zin hier']);

        $this->assertSame(['a' => 'Erster Satz', 'b' => 'vertaald: Tweede zin hier'], $result['segments']);
        $this->assertSame([['a', 'b'], ['b']], $this->sentIds());
    }
}
