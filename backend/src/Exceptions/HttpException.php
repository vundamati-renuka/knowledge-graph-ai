<?php
declare(strict_types=1);

namespace GraphMind\Exceptions;

use RuntimeException;

/** An error that should be returned to the client with a specific HTTP status. */
class HttpException extends RuntimeException
{
    public function __construct(string $message, private readonly int $status = 400)
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }

    public static function badRequest(string $message): self
    {
        return new self($message, 400);
    }

    public static function notFound(string $message): self
    {
        return new self($message, 404);
    }

    public static function conflict(string $message): self
    {
        return new self($message, 409);
    }
}
