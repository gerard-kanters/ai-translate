<?php

namespace WpOrg\Requests;

use AITranslate\Tests\Api\Stubs\FakeWp;

/**
 * The parallel HTTP calls of WordPress' Requests library. Like the real one, a request without an
 * answer (timeout, no connection) is an exception object among the responses, not a thrown one.
 */
final class Requests
{
    public static function request_multiple(array $requests): array
    {
        if (FakeWp::$parallelFailure !== null) {
            throw FakeWp::$parallelFailure;
        }
        $responses = [];
        foreach ($requests as $key => $request) {
            $answer = FakeWp::send('parallel', $request['url'], $request['headers'], (string) $request['data']);
            $responses[$key] = $answer instanceof \Throwable
                ? $answer
                : (object) ['status_code' => $answer[0], 'body' => $answer[1], 'headers' => new \ArrayObject($answer[2] ?? [])];
        }
        return $responses;
    }
}
