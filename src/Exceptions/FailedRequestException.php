<?php

declare(strict_types=1);

namespace BenefitsMe\ApiAuth\Exceptions;

use Exception;
use Throwable;

class FailedRequestException extends Exception
{
    // Never interpolated into $message: that string is what a caller's exception handler renders
    // back to its own (often unauthenticated) end user, and the upstream body can carry internal
    // detail — e.g. "which secret header failed" — that must stay out of a public response.
    // Available via getServerMessage() for a caller that wants it for logging/Sentry context only.
    public function __construct(
        string $message = '',
        int $code = 0,
        ?Throwable $previous = null,
        private readonly ?string $serverMessage = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    public function getServerMessage(): ?string
    {
        return $this->serverMessage;
    }
}