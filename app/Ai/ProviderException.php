<?php

namespace App\Ai;

use RuntimeException;
use Throwable;

final class ProviderException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly bool $retryable = false,
        public readonly ?int $retryAfter = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }

    public static function temporary(string $message, ?int $retryAfter = null, ?Throwable $previous = null): self
    {
        return new self($message, true, $retryAfter, $previous);
    }
}
