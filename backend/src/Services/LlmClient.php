<?php
declare(strict_types=1);

namespace GraphMind\Services;

/** Any chat-completion LLM. GroqClient is the real one; tests use a fake. */
interface LlmClient
{
    /**
     * @param list<array{role: string, content: string}> $messages
     * @param bool $json  Ask the model to reply with a JSON object.
     * @return string The assistant's reply text.
     * @throws \GraphMind\Exceptions\HttpException when the AI service fails.
     */
    public function chat(array $messages, bool $json = false): string;
}
