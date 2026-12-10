<?php
declare(strict_types=1);

namespace GraphMind\Http;

use GraphMind\Exceptions\HttpException;

/** Immutable view of the incoming HTTP request. */
final class Request
{
    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $body
     * @param array<string, string> $params  Route parameters, e.g. {id}
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $body = [],
        public readonly array $params = [],
    ) {
    }

    public static function fromGlobals(): self
    {
        $raw  = file_get_contents('php://input') ?: '';
        $body = [];
        if ($raw !== '') {
            $body = json_decode($raw, true);
            if (!is_array($body)) {
                throw HttpException::badRequest('Request body must be valid JSON');
            }
        }

        return new self(
            strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            '/' . trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/'),
            $_GET,
            $body,
        );
    }

    public function withParams(array $params): self
    {
        return new self($this->method, $this->path, $this->query, $this->body, $params);
    }

    /** Read a value from route params, then JSON body, then query string. */
    public function input(string $key, mixed $default = null): mixed
    {
        return $this->params[$key] ?? $this->body[$key] ?? $this->query[$key] ?? $default;
    }
}
