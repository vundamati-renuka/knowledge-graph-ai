<?php
declare(strict_types=1);

namespace GraphMind\Services;

use GraphMind\Config\Env;
use GraphMind\Exceptions\HttpException;

/** Calls Groq's OpenAI-compatible chat completions API. */
final class GroqClient implements LlmClient
{
    private const MAX_COMPLETION_TOKENS = 4096;

    public function __construct(
        private readonly string $apiKey,
        private readonly string $model = 'openai/gpt-oss-20b',
        private readonly string $url = 'https://api.groq.com/openai/v1/chat/completions',
        private readonly ?string $caBundle = null,
        private readonly int $timeoutSeconds = 30,
    ) {
    }

    public static function fromEnv(string $caBundle): self
    {
        return new self(
            Env::get('GROQ_API_KEY', ''),
            Env::get('GROQ_MODEL', 'openai/gpt-oss-20b'),
            Env::get('GROQ_URL', 'https://api.groq.com/openai/v1/chat/completions'),
            is_file($caBundle) ? $caBundle : null,
        );
    }

    public function chat(array $messages, bool $json = false): string
    {
        if ($this->apiKey === '' || str_starts_with($this->apiKey, 'your_')) {
            throw new HttpException('AI is not configured. Set GROQ_API_KEY in backend/.env', 503);
        }

        $payload = [
            'model'                 => $this->model,
            'messages'              => $messages,
            'temperature'           => 0.4,
            'max_completion_tokens' => self::MAX_COMPLETION_TOKENS,
        ];
        if ($json) {
            $payload['response_format'] = ['type' => 'json_object'];
            // Reasoning models spend tokens "thinking" first; on big JSON answers that can use up
            // the whole budget and cut the JSON off. Structured output needs little reasoning.
            if (str_starts_with($this->model, 'openai/gpt-oss')) {
                $payload['reasoning_effort'] = 'low';
            }
        }

        try {
            return $this->send($payload);
        } catch (HttpException $e) {
            // Groq rejects JSON-mode replies that don't parse; one retry usually succeeds.
            if (!$json || !str_contains($e->getMessage(), 'Failed to validate JSON')) {
                throw $e;
            }
            return $this->send($payload);
        }
    }

    private function send(array $payload): string
    {
        $ch = curl_init($this->url);
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_TIMEOUT        => $this->timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->apiKey,
            ],
        ];
        if ($this->caBundle !== null) {
            $options[CURLOPT_CAINFO] = $this->caBundle;
        }
        curl_setopt_array($ch, $options);

        $raw    = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error  = curl_error($ch);

        if ($raw === false) {
            error_log("[GraphMind] Groq connection failed: $error");
            throw new HttpException('Could not reach the AI service. Check your internet connection.', 502);
        }

        $data = json_decode((string) $raw, true);
        if ($status >= 400) {
            $detail = $data['error']['message'] ?? "HTTP $status";
            error_log("[GraphMind] Groq error: $detail");
            $message = $status === 429
                ? 'AI rate limit reached. Please wait a moment and try again.'
                : "AI service error: $detail";
            throw new HttpException($message, 502);
        }

        $content = $data['choices'][0]['message']['content'] ?? null;
        if (!is_string($content) || trim($content) === '') {
            throw new HttpException('The AI returned an empty response.', 502);
        }
        return trim($content);
    }
}
