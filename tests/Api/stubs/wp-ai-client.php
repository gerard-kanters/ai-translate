<?php
/**
 * The part of the WordPress 7 AI Client that the plugin uses. Requests go to FakeWp on the channel "wp-ai".
 */

namespace WordPress\AiClient\Providers\Http\DTO {
    final class RequestOptions
    {
        public const KEY_TIMEOUT = 'timeout';

        public static function fromArray(array $options): self
        {
            return new self();
        }
    }
}

namespace WordPress\AiClient\Providers\Models\DTO {
    final class ModelConfig
    {
        public array $options = [];

        public function setCustomOptions(array $options): void
        {
            $this->options = $options;
        }
    }
}

namespace WordPress\AiClient {
    final class AiClient
    {
        public static function defaultRegistry(): self
        {
            return new self();
        }

        public function getProviderModel(string $connector, string $model, $config): array
        {
            return ['connector' => $connector, 'model' => $model] + $config->options;
        }
    }
}

namespace {
    use AITranslate\Tests\Api\Stubs\FakeWp;

    /** Prompt builder and result in one. */
    final class FakePrompt
    {
        private array $body;
        private string $text = '';

        public function __construct(string $prompt)
        {
            $this->body = ['messages' => [['role' => 'user', 'content' => $prompt]]];
        }

        public function using_model(array $model): self
        {
            $this->body += $model;
            return $this;
        }

        public function using_request_options($options): self
        {
            return $this;
        }

        public function using_system_instruction(string $system): self
        {
            array_unshift($this->body['messages'], ['role' => 'system', 'content' => $system]);
            return $this;
        }

        public function using_temperature(float $temperature): self
        {
            $this->body['temperature'] = $temperature;
            return $this;
        }

        public function generate_text_result()
        {
            [$status, $json] = FakeWp::send('wp-ai', '', [], (string) json_encode($this->body));
            $data = json_decode($json, true);
            if ($status !== 200) {
                return new WP_Error('prompt_client_error', $data['error']['message'], ['status' => $status]);
            }
            $this->text = $data['choices'][0]['message']['content'];
            return $this;
        }

        public function toText(): string
        {
            return $this->text;
        }

        public function getTokenUsage(): self
        {
            return $this;
        }

        public function getPromptTokens(): int
        {
            return 1;
        }

        public function getCompletionTokens(): int
        {
            return 1;
        }

        public function getThoughtTokens(): ?int
        {
            return null;
        }
    }

    function wp_ai_client_prompt(string $prompt): FakePrompt
    {
        return new FakePrompt($prompt);
    }

    function add_filter($hook, $callback, $priority = 10, $args = 1): bool
    {
        return true;
    }

    function remove_filter($hook, $callback, $priority = 10): bool
    {
        return true;
    }
}
