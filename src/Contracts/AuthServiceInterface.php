<?php

declare(strict_types=1);

namespace BenefitsMe\ApiAuth\Contracts;

use BenefitsMe\ApiAuth\Enums\LoginWith;
use BenefitsMe\ApiAuth\Exceptions\FailedRequestException;
use BenefitsMe\ApiAuth\Exceptions\ServiceSecretMissingException;
use Illuminate\Http\Client\ConnectionException;

interface AuthServiceInterface
{
    /**
     * @return array{token: string, type: string, name: string, expires_at: array|null}
     * @throws ConnectionException
     * @throws FailedRequestException
     */
    public function login(string $login, string $password): array;

    /**
     * @return array{id: int, login: string}
     * @throws FailedRequestException
     * @throws ConnectionException
     */
    public function register(
        string $firstName,
        string $lastName,
        LoginWith $loginWith,
        string $login,
        string $password,
        int $companyId,
        int $originId,
        int $regionId,
        int $registrationPlatformId,
        int $roleId,
        string|null $deviceId = null,
    ): array;

    /**
     * @throws FailedRequestException
     * @throws ConnectionException
     */
    public function validateToken(): bool;

    /**
     * @param string $permission The name of the permission.
     * @return bool True if the user has the permission, false otherwise.
     * @throws FailedRequestException
     * @throws ConnectionException
     */
    public function hasPermission(string $permission): bool;

    /**
     * @return array{id: int}
     * @throws FailedRequestException
     * @throws ConnectionException
     */
    public function me(): array;

    /**
     * @throws FailedRequestException
     * @throws ServiceSecretMissingException
     * @throws ConnectionException
     */
    public function sendOnboardingOtp(string $email): void;

    /**
     * @return array{verification_token: string}
     * @throws FailedRequestException
     * @throws ServiceSecretMissingException
     * @throws ConnectionException
     */
    public function verifyOnboardingOtp(string $email, string $otp): array;

    /**
     * @return array{token: string, expires_at: array|null}
     * @throws FailedRequestException
     * @throws ServiceSecretMissingException
     * @throws ConnectionException
     */
    public function attachOnboardingAdmin(int $companyId, string $contactEmail, string $verificationToken): array;

    /**
     * @return array{company_id: int, ability: string}
     * @throws FailedRequestException
     * @throws ServiceSecretMissingException
     * @throws ConnectionException
     */
    public function validateOnboardingToken(string $token): array;
}
