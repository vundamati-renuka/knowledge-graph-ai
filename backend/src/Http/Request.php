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
     * @param string $ip  The visitor's IP address (used for rate limiting).
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $body = [],
        public readonly array $params = [],
        public readonly string $ip = '',
    ) {
    }

    /**
     * @param bool $trustProxy  Behind a hosting proxy (e.g. Render), the real visitor IP is the
     *                         first X-Forwarded-For entry. Only enable it when such a proxy exists.
     */
    public static function fromGlobals(bool $trustProxy = false): self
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
            [],
            self::clientIp($trustProxy),
        );
    }

    private static function clientIp(bool $trustProxy): string
    {
        $forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
        if ($trustProxy && $forwarded !== '') {
            return trim(explode(',', $forwarded)[0]);
        }
        return $_SERVER['REMOTE_ADDR'] ?? '';
    }

    public function withParams(array $params): self
    {
        return new self($this->method, $this->path, $this->query, $this->body, $params, $this->ip);
    }

    /** Read a value from route params, then JSON body, then query string. */
    public function input(string $key, mixed $default = null): mixed
    {
        return $this->params[$key] ?? $this->body[$key] ?? $this->query[$key] ?? $default;
    }
}
