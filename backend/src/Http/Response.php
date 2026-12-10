<?php
declare(strict_types=1);

namespace GraphMind\Http;

/** A JSON response that is built by controllers and sent once by the front controller. */
final class Response
{
    public function __construct(
        public readonly mixed $data = null,
        public readonly int $status = 200,
    ) {
    }

    public static function json(mixed $data, int $status = 200): self
    {
        return new self($data, $status);
    }

    public static function noContent(): self
    {
        return new self(null, 204);
    }

    public static function error(string $message, int $status): self
    {
        return new self(['error' => $message], $status);
    }

    public function send(): void
    {
        http_response_code($this->status);
        if ($this->status !== 204) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($this->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
    }
}
