<?php

namespace AITranslate\Tests\Api\Stubs;

/**
 * State of the fake WordPress: options, transients, the segment table, the HTTP answers a test
 * prepares and a log of the requests and waits that the plugin made.
 */
final class FakeWp
{
    /** @var array<string,mixed> */
    public static array $options = [];
    /** @var array<string,mixed> */
    public static array $transients = [];
    /** @var array<string,array<string,string>> language => segment hash => translation */
    public static array $segments = [];
    /** @var array<int,array{channel:string,url:string,headers:array,body:array,ids:string[]}> */
    public static array $requests = [];
    /** @var int[] Seconds of every sleep() call. */
    public static array $sleeps = [];
    /** Throw this instead of answering the next parallel call. */
    public static ?\Throwable $parallelFailure = null;
    /** @var callable(array,int):(array|\Throwable) Request and its number (from 1) => [status, body, headers]. */
    private static $responder;

    public static function reset(): void
    {
        self::$options = ['ai_translate_segments_db_version' => '1'];
        self::$transients = [];
        self::$segments = [];
        self::$requests = [];
        self::$sleeps = [];
        self::$parallelFailure = null;
        self::$responder = static fn(array $request): array => self::translated($request);
        $GLOBALS['wpdb'] = new FakeWpdb();
    }

    public static function respondWith(callable $responder): void
    {
        self::$responder = $responder;
    }

    /** Log a request and return the prepared answer. */
    public static function send(string $channel, string $url, array $headers, string $json)
    {
        $body = (array) json_decode($json, true);
        $request = ['channel' => $channel, 'url' => $url, 'headers' => $headers, 'body' => $body, 'ids' => array_keys(self::texts($body))];
        self::$requests[] = $request;
        return (self::$responder)($request, count(self::$requests));
    }

    /** Segment id => source text of a request body (chat/completions or /responses). */
    public static function texts(array $body): array
    {
        $messages = $body['messages'] ?? ($body['input'] ?? []);
        $last = end($messages);
        $payload = json_decode((string) ($last['content'] ?? ''), true);
        return array_column($payload['segments'] ?? [], 'text', 'id');
    }

    /** A 200 answer that translates every segment to "vertaald: <text>", or to $override by id. */
    public static function translated(array $request, array $override = []): array
    {
        $out = [];
        foreach (self::texts($request['body']) as $id => $text) {
            $out[$id] = $override[$id] ?? 'vertaald: ' . $text;
        }
        return self::answer((string) json_encode(['translations' => $out]));
    }

    /** A 200 answer with this message text. */
    public static function answer(string $content): array
    {
        return [200, (string) json_encode(['choices' => [['message' => ['content' => $content]]]]), []];
    }

    /** An error answer in the format of the providers. */
    public static function error(int $status, string $message = 'error', array $headers = []): array
    {
        return [$status, (string) json_encode(['error' => ['message' => $message]], JSON_UNESCAPED_SLASHES), $headers];
    }
}
