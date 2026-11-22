<?php

declare(strict_types=1);

namespace Filmoteka\Application\Exception;

/**
 * 429 — превышен лимит запросов.
 */
final class RateLimitException extends AppException
{
    public function __construct(private readonly int $retryAfter, string $message = 'Слишком много запросов, попробуйте позже')
    {
        parent::__construct($message, 429, 'rate_limited', ['retry_after' => $retryAfter]);
    }

    public function retryAfter(): int
    {
        return $this->retryAfter;
    }
}
