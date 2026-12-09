<?php

declare(strict_types=1);

namespace BenefitsMe\ApiAuth\Exceptions;

use Exception;
use Throwable;

class ServiceSecretMissingException extends Exception
{
    public function __construct(
        string $message = "Service secret is not configured in api-auth.php. Please set 'service_secret'.",
        int $code = 0,
        Throwable|null $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}
