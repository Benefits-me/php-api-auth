<?php

declare(strict_types=1);

namespace BenefitsMe\ApiAuth\Services;

use BenefitsMe\ApiAuth\Contracts\AuthServiceInterface;
use BenefitsMe\ApiAuth\Contracts\TokenProviderInterface;
use BenefitsMe\ApiAuth\Enums\LoginWith;
use BenefitsMe\ApiAuth\Exceptions\FailedRequestException;
use BenefitsMe\ApiAuth\Exceptions\ServiceSecretMissingException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class AuthService implements AuthServiceInterface
{
    protected string $apiBaseUrl;

    protected string $apiVersion;

    protected string|null $serviceSecret;

    public function __construct(
        private readonly TokenProviderInterface $tokenProvider
    )
    {
        $this->apiBaseUrl = config('api-auth.url');
        $this->apiVersion = config('api-auth.version');
        $this->serviceSecret = config('api-auth.service_secret');
    }

    private function buildHeader(array $headers = []): array
    {
        return array_merge([
            'Accept' => 'application/json',
            'X-API-Version' => $this->apiVersion,
        ], $headers);
    }

    /**
     * @throws ServiceSecretMissingException
     */
    private function serviceSecretHttpClient(): PendingRequest
    {
        // Matches the server-side guard's own form (OnboardingServiceSecretMiddleware) exactly —
        // empty() would also reject the literal string "0" as a valid secret.
        if (null === $this->serviceSecret || '' === $this->serviceSecret) {
            throw new ServiceSecretMissingException();
        }

        // A redirected request would still carry this header to wherever the redirect points —
        // Guzzle only strips Authorization/Cookie on a host change, never custom headers.
        return $this->httpClient(headers: [
            'X-Service-Secret' => $this->serviceSecret,
        ])->withoutRedirecting();
    }

    // See FailedRequestException::getServerMessage() for why the server's own message never goes into $message.
    private function failedRequest(Response $response, string $message): FailedRequestException
    {
        $serverMessage = $response->json('message');

        return new FailedRequestException(
            $message,
            $response->status(),
            serverMessage: is_string($serverMessage) && '' !== $serverMessage ? $serverMessage : null,
        );
    }

    // The exception carries $response->status() even when that status is 2xx (a malformed success
    // body) — callers that map this code to an HTTP response must filter to real 4xx/5xx values.
    /**
     * @param list<string> $requiredKeys
     * @param list<string> $nullableKeys
     * @param array<string, 'string'|'int'|'array'> $typeMap only checked for a present, non-null value
     * @return array<string, mixed>
     * @throws FailedRequestException
     */
    private function jsonOrFail(Response $response, string $failureMessage, array $requiredKeys = [], array $nullableKeys = [], array $typeMap = []): array
    {
        $data = $response->json();

        if ( ! is_array($data)) {
            throw new FailedRequestException($failureMessage, $response->status());
        }

        foreach ($requiredKeys as $key) {
            if ( ! array_key_exists($key, $data)) {
                throw new FailedRequestException($failureMessage, $response->status());
            }

            if (null === $data[$key]) {
                if ( ! in_array($key, $nullableKeys, true)) {
                    throw new FailedRequestException($failureMessage, $response->status());
                }

                continue;
            }

            $expectedType = $typeMap[$key] ?? null;
            $matchesType = match ($expectedType) {
                'string' => is_string($data[$key]),
                'int' => is_int($data[$key]),
                'array' => is_array($data[$key]),
                default => true,
            };

            if ( ! $matchesType) {
                throw new FailedRequestException($failureMessage, $response->status());
            }
        }

        return $data;
    }

    private function httpClient(
        string|null $token = null,
        array $headers = [],
    ): PendingRequest
    {
        $request = Http::withHeaders($this->buildHeader($headers));

        if (null !== $token) {
            $request->withToken($token);
        }

        return $request;
    }

    private function url(string $path): string
    {
        return $this->apiBaseUrl . $path;
    }

    /**
     * @throws ConnectionException
     * @throws FailedRequestException
     */
    public function login(string $login, string $password): array
    {
        $response = $this->httpClient()
            ->post($this->url('/login'), [
                'login' => $login,
                'password' => $password,
            ]);

        if ( ! $response->successful()) {
            throw new FailedRequestException('Login failed!');
        }

        return $response->json();
    }

    /**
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
    ): array
    {
        $response = $this->httpClient()
            ->post($this->url('/register'), [
                'first_name' => $firstName,
                'last_name' => $lastName,
                'login_with' => $loginWith->value,
                'login_email' => $login,
                'password' => $password,
                'company_id' => $companyId,
                'origin_id' => $originId,
                'region_id' => $regionId,
                'registration_platform_id' => $registrationPlatformId,
                'role_id' => $roleId,
                'device_id' => $deviceId,
            ]);

        if ( ! $response->successful()) {
            throw new FailedRequestException('Registration failed!');
        }

        return $response->json();
    }

    /**
     * @throws FailedRequestException
     * @throws ConnectionException
     */
    public function validateToken(): bool
    {
        $token = $this->tokenProvider->getToken();

        $response = $this->httpClient($token)
            ->get($this->url('/validate-token'));

        if ($response->serverError()) {
            throw new FailedRequestException('Token validation failed due to a server error.');
        }

        return $response->successful();
    }

    /**
     * @param string $permission The name of the permission.
     * @return bool True if the user has the permission, false otherwise.
     * @throws FailedRequestException
     * @throws ConnectionException
     */
    public function hasPermission(string $permission): bool
    {
        $token = $this->tokenProvider->getToken();

        $response = $this->httpClient($token)
            ->get($this->url("/permissions/has/{$permission}"));

        if ($response->serverError()) {
            throw new FailedRequestException('Permission check failed due to a server error.');
        }

        return $response->successful();
    }

    /**
     * @return array{id: int}
     * @throws FailedRequestException
     * @throws ConnectionException
     */
    public function me(): array
    {
        $token = $this->tokenProvider->getToken();

        $response = $this->httpClient($token)
            ->get($this->url('/me'));

        if (! $response->successful()) {
            throw new FailedRequestException('Failed to fetch user data');
        }

        $data = $response->json();

        if (empty($data)) {
            throw new FailedRequestException('Failed to fetch user data: empty or invalid JSON body');
        }

        return $data;
    }

    /**
     * @throws FailedRequestException
     * @throws ServiceSecretMissingException
     * @throws ConnectionException
     */
    public function sendOnboardingOtp(string $email): void
    {
        $response = $this->serviceSecretHttpClient()
            ->post($this->url('/onboarding/otp'), [
                'email' => $email,
            ]);

        if ( ! $response->successful()) {
            throw $this->failedRequest($response, 'Sending the onboarding OTP failed.');
        }
    }

    /**
     * @return array{verification_token: string}
     * @throws FailedRequestException
     * @throws ServiceSecretMissingException
     * @throws ConnectionException
     */
    public function verifyOnboardingOtp(string $email, string $otp): array
    {
        $response = $this->serviceSecretHttpClient()
            ->post($this->url('/onboarding/verify'), [
                'email' => $email,
                'otp' => $otp,
            ]);

        if ( ! $response->successful()) {
            throw $this->failedRequest($response, 'Onboarding OTP verification failed.');
        }

        return $this->jsonOrFail($response, 'Onboarding OTP verification returned an invalid response body.', ['verification_token'], typeMap: ['verification_token' => 'string']);
    }

    /**
     * @return array{token: string, expires_at: array|null}
     * @throws FailedRequestException
     * @throws ServiceSecretMissingException
     * @throws ConnectionException
     */
    public function attachOnboardingAdmin(int $companyId, string $contactEmail, string $verificationToken): array
    {
        $response = $this->serviceSecretHttpClient()
            ->post($this->url('/onboarding/attach-admin'), [
                'company_id' => $companyId,
                'contact_email' => $contactEmail,
                'verification_token' => $verificationToken,
            ]);

        if ( ! $response->successful()) {
            throw $this->failedRequest($response, 'Attaching the onboarding admin failed.');
        }

        return $this->jsonOrFail($response, 'Attaching the onboarding admin returned an invalid response body.', ['token', 'expires_at'], nullableKeys: ['expires_at'], typeMap: ['token' => 'string', 'expires_at' => 'array']);
    }

    /**
     * @return array{company_id: int, ability: string}
     * @throws FailedRequestException
     * @throws ServiceSecretMissingException
     * @throws ConnectionException
     */
    public function validateOnboardingToken(string $token): array
    {
        $response = $this->serviceSecretHttpClient()
            ->post($this->url('/onboarding/validate-token'), [
                'token' => $token,
            ]);

        if ( ! $response->successful()) {
            throw $this->failedRequest($response, 'Onboarding token validation failed.');
        }

        return $this->jsonOrFail($response, 'Onboarding token validation returned an invalid response body.', ['company_id', 'ability'], typeMap: ['company_id' => 'int', 'ability' => 'string']);
    }
}
