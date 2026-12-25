<?php

namespace AITranslate;

use WordPress\AiClient\AiClient;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;

if (!defined('ABSPATH')) {
    exit;
}

/*
 * The AI Client of WordPress 7.0 and later as a translation provider.
 *
 * The site owner connects an AI provider once under Settings > Connectors; WordPress keeps the key and
 * makes the request. This file takes the chat/completions body the plugin builds for every provider and
 * answers like an OpenAI-compatible API, so retries, checks and caching are the same for all providers.
 * Models are written as "connector/model", for example "openai/gpt-6-luna".
 */

/** Provider key in the plugin settings. */
const WP_AI_PROVIDER = 'wordpress';

/** Base "URL" of the provider. Nothing is sent to it: it tells the HTTP helpers to use the AI Client. */
const WP_AI_BASE_URL = 'wp-ai-client://connectors';

/** Stands in for an API key, which WordPress keeps to itself. */
const WP_AI_KEY = 'wordpress-connectors';

/** Whether this WordPress has the AI Client (7.0 and later). */
function wp_ai_available(): bool
{
    return function_exists('wp_ai_client_prompt') && class_exists(AiClient::class);
}

function is_wp_ai_endpoint(string $endpoint): bool
{
    return strpos($endpoint, WP_AI_BASE_URL) === 0;
}

/**
 * "openai/gpt-6-luna" => ['openai', 'gpt-6-luna']. The model part may contain slashes itself.
 *
 * @return array{0:string,1:string}
 */
function wp_ai_split_model(string $model): array
{
    $parts = explode('/', $model, 2);
    return count($parts) === 2 ? $parts : ['', $model];
}

/**
 * Parameters that keep a model from thinking, for connectors where the format is known. Used until the
 * reasoning probe has measured the model.
 *
 * @param string $model  Model as "connector/model".
 * @param string $effort Lowest effort for the model, '' when it is not a reasoning model.
 */
function wp_ai_default_reasoning(string $model, string $effort): array
{
    [$connector] = wp_ai_split_model($model);
    if ($connector === 'openai' && $effort !== '') {
        return ['reasoning' => ['effort' => $effort]];
    }
    return $connector === 'anthropic' ? ['thinking' => ['type' => 'disabled']] : [];
}

/**
 * Reasoning parameters of a request body as custom options for the connector. Google's own API has
 * another format than the OpenAI-style effort.
 */
function wp_ai_custom_options(string $connector, array $body): array
{
    $options = array_intersect_key($body, array_flip(['reasoning_effort', 'reasoning', 'thinking']));
    if ($connector === 'google' && isset($options['reasoning_effort'])) {
        $effort = (string) $options['reasoning_effort'];
        unset($options['reasoning_effort']);
        $options['generationConfig.thinkingConfig'] = $effort === 'none' ? ['thinkingBudget' => 0] : ['thinkingLevel' => $effort];
    }
    return $options;
}

/** The text of all messages with (or, for the prompt, without) the system role. */
function wp_ai_message_text(array $body, bool $system): string
{
    $texts = [];
    foreach ($body['messages'] ?? [] as $message) {
        if ((($message['role'] ?? '') === 'system') === $system) {
            $texts[] = (string) ($message['content'] ?? '');
        }
    }
    return implode("\n\n", $texts);
}

/** An answer in the shape of wp_remote_post(). */
function wp_ai_response(int $code, array $data): array
{
    return ['response' => ['code' => $code, 'message' => ''], 'body' => (string) wp_json_encode($data), 'headers' => []];
}

/** An error answer with the message where OpenAI-compatible APIs have it. */
function wp_ai_error_response(int $code, string $message): array
{
    return wp_ai_response($code >= 400 && $code <= 599 ? $code : 500, ['error' => ['message' => $message]]);
}

/**
 * Send a chat/completions body through the WordPress AI Client.
 *
 * @param string|array $body    Request body, as an array or as JSON.
 * @param int          $timeout Seconds.
 * @return array|\WP_Error Like wp_remote_post(), with an OpenAI-style JSON body.
 */
function wp_ai_post($body, int $timeout)
{
    $body = is_string($body) ? (array) json_decode($body, true) : $body;
    if (!wp_ai_available()) {
        return wp_ai_error_response(503, __('The WordPress AI Client needs WordPress 7.0 or later.', 'ai-translate'));
    }
    [$connector, $model] = wp_ai_split_model((string) ($body['model'] ?? ''));
    try {
        $config = new ModelConfig();
        $config->setCustomOptions(wp_ai_custom_options($connector, $body));
        $prompt = wp_ai_client_prompt(wp_ai_message_text($body, false))
            ->using_model(AiClient::defaultRegistry()->getProviderModel($connector, $model, $config))
            ->using_request_options(RequestOptions::fromArray([RequestOptions::KEY_TIMEOUT => (float) $timeout]));
        $system = wp_ai_message_text($body, true);
        if ($system !== '') {
            $prompt = $prompt->using_system_instruction($system);
        }
        if (isset($body['temperature'])) {
            $prompt = $prompt->using_temperature((float) $body['temperature']);
        }
        $result = $prompt->generate_text_result();
        if (is_wp_error($result)) {
            if ($result->get_error_code() === 'prompt_network_error') {
                return $result;
            }
            return wp_ai_error_response((int) ($result->get_error_data()['status'] ?? 500), $result->get_error_message());
        }
        $usage = $result->getTokenUsage();
        $tokens = ['prompt_tokens' => $usage->getPromptTokens(), 'completion_tokens' => $usage->getCompletionTokens()];
        if ($usage->getThoughtTokens() !== null) {
            $tokens['completion_tokens_details'] = ['reasoning_tokens' => $usage->getThoughtTokens()];
        }
        return wp_ai_response(200, ['choices' => [['message' => ['content' => $result->toText()]]], 'usage' => $tokens]);
    } catch (\Throwable $e) {
        return wp_ai_error_response((int) $e->getCode(), $e->getMessage());
    }
}

/**
 * Send several requests through the AI Client at the same time.
 *
 * The AI Client waits for every answer. Each request therefore runs in a Fiber that pauses at the moment
 * WordPress would send it; the collected HTTP requests go out together and every Fiber continues with
 * its own answer. PHP 8.0 has no Fibers: there the requests go one by one.
 *
 * The Fibers pause inside the pre_http_request filter. WordPress keeps the state of running filters on a
 * stack, so they have to continue in the reverse order (last paused, first resumed).
 *
 * @param array $requests Requests in the format of Requests::request_multiple().
 * @return array Responses by request key: objects with status_code, body and headers, or a WP_Error.
 */
function wp_ai_post_multiple(array $requests): array
{
    $send = static fn(array $request) => wp_ai_parallel_response(wp_ai_post($request['data'], (int) $request['options']['timeout']));
    if (count($requests) < 2 || !class_exists('Fiber')) {
        return array_map($send, $requests);
    }
    $collecting = true;
    $pause = static function ($pre, $args, $url) use (&$collecting) {
        if ($pre !== false || !$collecting || !wp_ai_can_send_together($args, (string) $url)) {
            return $pre;
        }
        return \Fiber::suspend(['url' => (string) $url, 'args' => $args]);
    };
    add_filter('pre_http_request', $pause, PHP_INT_MAX, 3);
    try {
        $fibers = [];
        $paused = [];
        foreach ($requests as $key => $request) {
            $fibers[$key] = new \Fiber($send);
            $http = $fibers[$key]->start($request);
            if ($fibers[$key]->isSuspended()) {
                $paused[$key] = $http;
            }
        }
        $collecting = false;
        $answers = wp_ai_send_together($paused);
        foreach (array_reverse(array_keys($paused)) as $key) {
            $fibers[$key]->resume($answers[$key]);
        }
    } finally {
        remove_filter('pre_http_request', $pause, PHP_INT_MAX);
    }
    return array_map(static fn(\Fiber $fiber) => $fiber->getReturn(), $fibers);
}

/** A wp_remote_post() answer as the object Requests::request_multiple() gives. */
function wp_ai_parallel_response($response)
{
    if (is_wp_error($response)) {
        return $response;
    }
    return (object) ['status_code' => (int) $response['response']['code'], 'body' => $response['body'], 'headers' => $response['headers']];
}

/**
 * Whether a request may skip WP_Http and go out with the others. Anything WP_Http treats in its own way
 * (a proxy, blocked or unsafe addresses) stays there.
 */
function wp_ai_can_send_together(array $args, string $url): bool
{
    return ($args['method'] ?? '') === 'POST'
        && !(new \WP_HTTP_Proxy())->is_enabled()
        && !(new \WP_Http())->block_request($url)
        && (bool) wp_http_validate_url($url);
}

/**
 * Send HTTP requests in parallel.
 *
 * @param array<int|string,array{url:string,args:array}> $requests With the arguments of WP_Http.
 * @return array Answers by request key, as WP_Http gives them.
 */
function wp_ai_send_together(array $requests): array
{
    $multiple = [];
    foreach ($requests as $key => ['url' => $url, 'args' => $args]) {
        $multiple[$key] = [
            'url' => $url,
            'headers' => (array) $args['headers'],
            'data' => (string) $args['body'],
            'type' => 'POST',
            'options' => [
                'timeout' => $args['timeout'],
                'useragent' => $args['user-agent'],
                'follow_redirects' => false,
                'verify' => $args['sslverify'] ? $args['sslcertificates'] : false,
            ],
        ];
    }
    try {
        $responses = $multiple === [] ? [] : \WpOrg\Requests\Requests::request_multiple($multiple);
    } catch (\Throwable $e) {
        $responses = array_fill_keys(array_keys($multiple), $e);
    }
    return array_map(static function ($response) {
        return $response instanceof \Throwable
            ? new \WP_Error('http_request_failed', $response->getMessage())
            : (new \WP_HTTP_Requests_Response($response))->to_array();
    }, $responses);
}

/**
 * The text models of every connector that is set up, in the shape of a /models response.
 *
 * @param string $only Ask this connector only ('': all of them).
 * @return array<int,array{id:string}>
 */
function wp_ai_model_rows(string $only = ''): array
{
    if (!wp_ai_available() || !wp_supports_ai()) {
        return [];
    }
    $rows = [];
    $registry = AiClient::defaultRegistry();
    foreach ($registry->getRegisteredProviderIds() as $connector) {
        if ($only !== '' && $connector !== $only) {
            continue;
        }
        try {
            if (!$registry->isProviderConfigured($connector)) {
                continue;
            }
            $ids = [];
            foreach ($registry->getProviderClassName($connector)::modelMetadataDirectory()->listModelMetadata() as $model) {
                foreach ($model->getSupportedCapabilities() as $capability) {
                    if ($capability->isTextGeneration()) {
                        $ids[] = ['id' => $model->getId()];
                        break;
                    }
                }
            }
        } catch (\Throwable $e) {
            continue; // one connector that does not answer must not hide the others
        }
        foreach (AI_Translate_Core::filter_admin_models($ids, (string) $connector) as $id) {
            $rows[] = ['id' => $connector . '/' . $id];
        }
    }
    return $rows;
}

/**
 * Preferred models as "connector/model", best first. OpenRouter's IDs already have that form.
 *
 * @param array<string,string[]> $lists Preferred models per provider.
 * @return string[]
 */
function wp_ai_preferred_models(array $lists): array
{
    $prefixed = static fn(string $provider): array => array_map(static fn(string $id): string => $provider . '/' . $id, $lists[$provider] ?? []);
    return array_merge(
        $prefixed('openai'),
        array_values($lists['openrouter'] ?? []),
        ...array_map($prefixed, ['anthropic', 'deepseek', 'groq', 'deepinfra', 'openrouter'])
    );
}

/** The line under the provider menu that says where the key comes from. The script shows it for this provider. */
function render_wp_ai_note(): void
{
    if (!wp_ai_available()) {
        return;
    }
    echo '<div id="wp_ai_note" class="ai-translate-provider-note" style="margin-top:10px; display:none;"><p class="description">';
    echo esc_html__('Uses the AI providers you connected in WordPress. WordPress keeps the API key, so you do not enter one here.', 'ai-translate');
    if (current_user_can('manage_options')) {
        echo ' <a href="' . esc_url(admin_url('options-connectors.php')) . '">' . esc_html__('Open Settings > Connectors', 'ai-translate') . '</a>';
    }
    echo '</p></div>';
}
