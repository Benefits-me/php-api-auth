<?php

declare(strict_types=1);

namespace BenefitsMe\ApiAuth\Exceptions;

use Exception;
use Throwable;

class FailedRequestException extends Exception
{
    // $serverMessage never goes through $message, which gets rendered back to an end user.
    public function __construct(
        string $message = '',
        int $code = 0,
        Throwable|null $previous = null,
        private readonly string|null $serverMessage = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    public function getServerMessage(): string|null
    {
        return $this->serverMessage;
    }
}