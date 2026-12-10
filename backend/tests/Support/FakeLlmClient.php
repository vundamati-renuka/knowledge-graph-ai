<?php
declare(strict_types=1);

namespace GraphMind\Tests\Support;

use GraphMind\Services\LlmClient;

/** Returns canned replies and records what was sent, so tests can check prompts. */
final class FakeLlmClient implements LlmClient
{
    /** @var list<array{messages: array, json: bool}> */
    public array $calls = [];

    public function __construct(private string $reply = 'fake reply')
    {
    }

    public function willReply(string $reply): self
    {
        $this->reply = $reply;
        return $this;
    }

    public function chat(array $messages, bool $json = false): string
    {
        $this->calls[] = ['messages' => $messages, 'json' => $json];
        return $this->reply;
    }

    public function lastSystemPrompt(): string
    {
        return end($this->calls)['messages'][0]['content'] ?? '';
    }
}
