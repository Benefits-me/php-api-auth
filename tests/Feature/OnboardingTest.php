<?php

declare(strict_types=1);

use BenefitsMe\ApiAuth\Contracts\TokenProviderInterface;
use BenefitsMe\ApiAuth\Exceptions\FailedRequestException;
use BenefitsMe\ApiAuth\Exceptions\ServiceSecretMissingException;
use BenefitsMe\ApiAuth\Services\AuthService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Config::set('api-auth.url', 'https://fake-auth-api.com');
    Config::set('api-auth.version', 'v1');
    Config::set('api-auth.service_secret', 'top-secret');

    $this->tokenProviderMock = Mockery::mock(TokenProviderInterface::class);
    $this->authService = new AuthService($this->tokenProviderMock);
});

// service secret guard, cross-cutting for all four onboarding methods

test('it throws a service secret missing exception instead of sending an empty header', function () {
    Config::set('api-auth.service_secret', null);
    $this->authService = new AuthService($this->tokenProviderMock);

    Http::fake([
        config('api-auth.url') . '/onboarding/otp' => Http::response(null, 200),
    ]);

    expect(fn () => $this->authService->sendOnboardingOtp('hr@betrieb.example'))
        ->toThrow(ServiceSecretMissingException::class);

    Http::assertNothingSent();
});

test('it throws a service secret missing exception for an empty string secret, not just null', function () {
    // The likely real-world misconfiguration is an env var present but blank (AUTH_API_SERVICE_SECRET=),
    // which arrives here as '', not null — the guard must reject that too.
    Config::set('api-auth.service_secret', '');
    $this->authService = new AuthService($this->tokenProviderMock);

    Http::fake([
        config('api-auth.url') . '/onboarding/otp' => Http::response(null, 200),
    ]);

    expect(fn () => $this->authService->sendOnboardingOtp('hr@betrieb.example'))
        ->toThrow(ServiceSecretMissingException::class);

    Http::assertNothingSent();
});

test('it accepts the literal string "0" as a valid service secret', function () {
    // empty('0') is true in PHP, which would wrongly reject this — the guard must use an
    // explicit null/empty-string check instead, matching the server-side middleware's own check.
    Config::set('api-auth.service_secret', '0');
    $this->authService = new AuthService($this->tokenProviderMock);

    Http::fake([
        config('api-auth.url') . '/onboarding/otp' => Http::response(null, 200),
    ]);

    $this->authService->sendOnboardingOtp('hr@betrieb.example');

    Http::assertSent(fn ($request) => $request->hasHeader('X-Service-Secret', '0'));
});

test('it does not follow a redirect and never forwards the service secret', function () {
    Http::fake([
        config('api-auth.url') . '/onboarding/otp' => Http::response(null, 302, ['Location' => 'https://evil.example/x']),
        'https://evil.example/*' => Http::response(null, 200),
    ]);

    expect(fn () => $this->authService->sendOnboardingOtp('hr@betrieb.example'))
        ->toThrow(FailedRequestException::class);

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'evil.example'));
});

// sendOnboardingOtp

test('it sends the onboarding OTP and sends the service secret header', function () {
    $apiUrl = config('api-auth.url');
    Http::fake([
        $apiUrl . '/onboarding/otp' => Http::response(null, 200),
    ]);

    $this->authService->sendOnboardingOtp('hr@betrieb.example');

    Http::assertSent(function ($request) use ($apiUrl) {
        return $request->url() === $apiUrl . '/onboarding/otp'
            && $request->hasHeader('X-Service-Secret', 'top-secret')
            && ! $request->hasHeader('Authorization')
            && $request['email'] === 'hr@betrieb.example';
    });
});

test('it throws a failed request exception carrying the http status on 429 throttling', function () {
    Http::fake([
        config('api-auth.url') . '/onboarding/otp' => Http::response(['message' => 'Too many requests'], 429),
    ]);

    try {
        $this->authService->sendOnboardingOtp('hr@betrieb.example');
        $this->fail('Expected a FailedRequestException.');
    } catch (FailedRequestException $e) {
        expect($e->getCode())->toBe(429);
    }
});

test('it throws a failed request exception carrying the http status on a wrong service secret', function () {
    Http::fake([
        config('api-auth.url') . '/onboarding/otp' => Http::response(['message' => 'Invalid service secret'], 401),
    ]);

    try {
        $this->authService->sendOnboardingOtp('hr@betrieb.example');
        $this->fail('Expected a FailedRequestException.');
    } catch (FailedRequestException $e) {
        expect($e->getCode())->toBe(401)
            ->and($e->getMessage())->toBe('Sending the onboarding OTP failed.')
            ->and($e->getServerMessage())->toBe('Invalid service secret');
    }
});

test('it lets a connection exception from sendOnboardingOtp propagate', function () {
    Http::fake(fn () => throw new ConnectionException('Network error'));

    expect(fn () => $this->authService->sendOnboardingOtp('hr@betrieb.example'))
        ->toThrow(ConnectionException::class);
});

// verifyOnboardingOtp

test('it verifies the onboarding OTP and returns the verification token', function () {
    $apiUrl = config('api-auth.url');
    Http::fake([
        $apiUrl . '/onboarding/verify' => Http::response(['verification_token' => 'signed-token'], 200),
    ]);

    $result = $this->authService->verifyOnboardingOtp('hr@betrieb.example', '12345');

    expect($result)->toBe(['verification_token' => 'signed-token']);

    Http::assertSent(function ($request) use ($apiUrl) {
        return $request->url() === $apiUrl . '/onboarding/verify'
            && $request->hasHeader('X-Service-Secret', 'top-secret')
            && $request['email'] === 'hr@betrieb.example'
            && $request['otp'] === '12345';
    });
});

test('it throws a failed request exception carrying the http status on a wrong otp', function () {
    Http::fake([
        config('api-auth.url') . '/onboarding/verify' => Http::response(['message' => 'Invalid OTP'], 422),
    ]);

    try {
        $this->authService->verifyOnboardingOtp('hr@betrieb.example', '00000');
        $this->fail('Expected a FailedRequestException.');
    } catch (FailedRequestException $e) {
        expect($e->getCode())->toBe(422);
    }
});

test('it throws a failed request exception instead of a type error on an empty verify response body', function () {
    Http::fake([
        config('api-auth.url') . '/onboarding/verify' => Http::response(null, 200),
    ]);

    try {
        $this->authService->verifyOnboardingOtp('hr@betrieb.example', '12345');
        $this->fail('Expected a FailedRequestException.');
    } catch (FailedRequestException $e) {
        // getCode() carries the real HTTP status even when it is 2xx (a malformed success body) —
        // see jsonOrFail()'s own docblock. Pinned here so that comment stays an actual guarantee.
        expect($e->getCode())->toBe(200);
    }
});

test('it throws a failed request exception when a 200 verify response is valid JSON but lacks the verification token', function () {
    Http::fake([
        config('api-auth.url') . '/onboarding/verify' => Http::response(['message' => 'ok'], 200),
    ]);

    expect(fn () => $this->authService->verifyOnboardingOtp('hr@betrieb.example', '12345'))
        ->toThrow(FailedRequestException::class);
});

test('it throws a failed request exception when a 200 verify response has a null verification token, since that key is not nullable', function () {
    Http::fake([
        config('api-auth.url') . '/onboarding/verify' => Http::response(['verification_token' => null], 200),
    ]);

    expect(fn () => $this->authService->verifyOnboardingOtp('hr@betrieb.example', '12345'))
        ->toThrow(FailedRequestException::class);
});

test('it throws a failed request exception when a 200 verify response has a non-string verification token', function () {
    Http::fake([
        config('api-auth.url') . '/onboarding/verify' => Http::response(['verification_token' => 12345], 200),
    ]);

    expect(fn () => $this->authService->verifyOnboardingOtp('hr@betrieb.example', '12345'))
        ->toThrow(FailedRequestException::class);
});

// attachOnboardingAdmin

test('it attaches the onboarding admin and returns the onboarding token', function () {
    $apiUrl = config('api-auth.url');
    $expiresAt = ['datetime' => '2026-12-03T10:00:00+00:00', 'string' => null, 'human' => null];
    Http::fake([
        $apiUrl . '/onboarding/attach-admin' => Http::response([
            'token' => 'onboarding-sanctum-token',
            'expires_at' => $expiresAt,
        ], 200),
    ]);

    $result = $this->authService->attachOnboardingAdmin(42, 'hr@betrieb.example', 'signed-token');

    expect($result)->toBe(['token' => 'onboarding-sanctum-token', 'expires_at' => $expiresAt]);

    Http::assertSent(function ($request) use ($apiUrl) {
        return $request->url() === $apiUrl . '/onboarding/attach-admin'
            && $request->hasHeader('X-Service-Secret', 'top-secret')
            && $request['company_id'] === 42
            && $request['contact_email'] === 'hr@betrieb.example'
            && $request['verification_token'] === 'signed-token';
    });
});

test('it throws a failed request exception carrying the http status when the company is not in an onboarding state', function () {
    // An existing admin is reentry (200, a reissued token), not an error — see api-auth#171's
    // OnboardingController OpenAPI docs and OnboardingService::attachAdmin()'s own docblock. One
    // of the several 409 causes this SDK method must still surface as a failure (the OpenAPI docs
    // name company-not-eligible, an unrelated existing user, and an already-registered address too).
    Http::fake([
        config('api-auth.url') . '/onboarding/attach-admin' => Http::response(['message' => 'Company is not in an onboarding state'], 409),
    ]);

    try {
        $this->authService->attachOnboardingAdmin(42, 'hr@betrieb.example', 'signed-token');
        $this->fail('Expected a FailedRequestException.');
    } catch (FailedRequestException $e) {
        expect($e->getCode())->toBe(409);
    }
});

test('it throws a failed request exception instead of a type error on an empty attach-admin response body', function () {
    Http::fake([
        config('api-auth.url') . '/onboarding/attach-admin' => Http::response(null, 200),
    ]);

    expect(fn () => $this->authService->attachOnboardingAdmin(42, 'hr@betrieb.example', 'signed-token'))
        ->toThrow(FailedRequestException::class);
});

test('it throws a failed request exception when a 200 attach-admin response is valid JSON but lacks the token', function () {
    Http::fake([
        config('api-auth.url') . '/onboarding/attach-admin' => Http::response(['expires_at' => null], 200),
    ]);

    expect(fn () => $this->authService->attachOnboardingAdmin(42, 'hr@betrieb.example', 'signed-token'))
        ->toThrow(FailedRequestException::class);
});

test('it throws a failed request exception when a 200 attach-admin response is valid JSON but lacks expires_at entirely', function () {
    Http::fake([
        config('api-auth.url') . '/onboarding/attach-admin' => Http::response(['token' => 'onboarding-sanctum-token'], 200),
    ]);

    expect(fn () => $this->authService->attachOnboardingAdmin(42, 'hr@betrieb.example', 'signed-token'))
        ->toThrow(FailedRequestException::class);
});

test('it throws a failed request exception when a 200 attach-admin response has a null token, since that key is not nullable', function () {
    Http::fake([
        config('api-auth.url') . '/onboarding/attach-admin' => Http::response(['token' => null, 'expires_at' => null], 200),
    ]);

    expect(fn () => $this->authService->attachOnboardingAdmin(42, 'hr@betrieb.example', 'signed-token'))
        ->toThrow(FailedRequestException::class);
});

test('it throws a failed request exception when a 200 attach-admin response has a non-string token', function () {
    Http::fake([
        config('api-auth.url') . '/onboarding/attach-admin' => Http::response(['token' => 99, 'expires_at' => null], 200),
    ]);

    expect(fn () => $this->authService->attachOnboardingAdmin(42, 'hr@betrieb.example', 'signed-token'))
        ->toThrow(FailedRequestException::class);
});

test('it throws a failed request exception when a 200 attach-admin response has a bare ISO string instead of the expires_at object', function () {
    // The realistic server-side mistake: the DatetimeResource wrapper swapped for a raw
    // ->toIso8601String() cast, which is valid JSON and non-null but the wrong shape.
    Http::fake([
        config('api-auth.url') . '/onboarding/attach-admin' => Http::response([
            'token' => 'onboarding-sanctum-token',
            'expires_at' => '2026-12-03T10:00:00+00:00',
        ], 200),
    ]);

    expect(fn () => $this->authService->attachOnboardingAdmin(42, 'hr@betrieb.example', 'signed-token'))
        ->toThrow(FailedRequestException::class);
});

test('it accepts a null expires_at for attach-admin, since the key is required but its value is not', function () {
    Http::fake([
        config('api-auth.url') . '/onboarding/attach-admin' => Http::response([
            'token' => 'onboarding-sanctum-token',
            'expires_at' => null,
        ], 200),
    ]);

    $result = $this->authService->attachOnboardingAdmin(42, 'hr@betrieb.example', 'signed-token');

    expect($result)->toBe(['token' => 'onboarding-sanctum-token', 'expires_at' => null]);
});

// validateOnboardingToken

test('it validates the onboarding token and returns company id and ability', function () {
    $apiUrl = config('api-auth.url');
    Http::fake([
        $apiUrl . '/onboarding/validate-token' => Http::response(['company_id' => 42, 'ability' => 'onboarding'], 200),
    ]);

    $result = $this->authService->validateOnboardingToken('onboarding-sanctum-token');

    expect($result)->toBe(['company_id' => 42, 'ability' => 'onboarding']);

    Http::assertSent(function ($request) use ($apiUrl) {
        return $request->url() === $apiUrl . '/onboarding/validate-token'
            && $request->hasHeader('X-Service-Secret', 'top-secret')
            && ! $request->hasHeader('Authorization')
            && $request['token'] === 'onboarding-sanctum-token';
    });
});

test('it throws a failed request exception carrying the http status on an invalid onboarding token', function () {
    Http::fake([
        config('api-auth.url') . '/onboarding/validate-token' => Http::response(['message' => 'Invalid token'], 401),
    ]);

    try {
        $this->authService->validateOnboardingToken('expired-or-wrong');
        $this->fail('Expected a FailedRequestException.');
    } catch (FailedRequestException $e) {
        expect($e->getCode())->toBe(401)
            ->and($e->getMessage())->toBe('Onboarding token validation failed.')
            ->and($e->getServerMessage())->toBe('Invalid token');
    }
});

test('it carries a distinct server message for a wrong service secret, not the same text as an invalid token, without exposing either in the renderable message', function () {
    Http::fake([
        config('api-auth.url') . '/onboarding/validate-token' => Http::response(['message' => 'Invalid service secret'], 401),
    ]);

    try {
        $this->authService->validateOnboardingToken('onboarding-sanctum-token');
        $this->fail('Expected a FailedRequestException.');
    } catch (FailedRequestException $e) {
        expect($e->getCode())->toBe(401)
            ->and($e->getMessage())->toBe('Onboarding token validation failed.')
            ->and($e->getServerMessage())->toBe('Invalid service secret');
    }
});

test('it falls back to no server message when the 401 body carries none', function () {
    Http::fake([
        config('api-auth.url') . '/onboarding/validate-token' => Http::response(null, 401),
    ]);

    try {
        $this->authService->validateOnboardingToken('expired-or-wrong');
        $this->fail('Expected a FailedRequestException.');
    } catch (FailedRequestException $e) {
        expect($e->getCode())->toBe(401)
            ->and($e->getMessage())->toBe('Onboarding token validation failed.')
            ->and($e->getServerMessage())->toBeNull();
    }
});

test('it falls back to no server message when the 401 body carries an empty one', function () {
    Http::fake([
        config('api-auth.url') . '/onboarding/validate-token' => Http::response(['message' => ''], 401),
    ]);

    try {
        $this->authService->validateOnboardingToken('expired-or-wrong');
        $this->fail('Expected a FailedRequestException.');
    } catch (FailedRequestException $e) {
        expect($e->getServerMessage())->toBeNull();
    }
});

test('it falls back to no server message when the body carries a non-string one', function () {
    // Without the is_string() guard, this array would reach FailedRequestException's
    // string|null $serverMessage parameter and, under strict_types, a TypeError would replace
    // the intended FailedRequestException — a worse failure than just losing the message.
    Http::fake([
        config('api-auth.url') . '/onboarding/validate-token' => Http::response(['message' => ['a' => 1]], 422),
    ]);

    try {
        $this->authService->validateOnboardingToken('expired-or-wrong');
        $this->fail('Expected a FailedRequestException.');
    } catch (FailedRequestException $e) {
        expect($e->getServerMessage())->toBeNull();
    }
});

test('it throws a failed request exception instead of a type error on an empty validate-token response body', function () {
    Http::fake([
        config('api-auth.url') . '/onboarding/validate-token' => Http::response(null, 200),
    ]);

    expect(fn () => $this->authService->validateOnboardingToken('onboarding-sanctum-token'))
        ->toThrow(FailedRequestException::class);
});

test('it throws a failed request exception when a 200 validate-token response is valid JSON but lacks the ability', function () {
    Http::fake([
        config('api-auth.url') . '/onboarding/validate-token' => Http::response(['company_id' => 42], 200),
    ]);

    expect(fn () => $this->authService->validateOnboardingToken('onboarding-sanctum-token'))
        ->toThrow(FailedRequestException::class);
});

test('it throws a failed request exception when a 200 validate-token response is valid JSON but lacks company_id', function () {
    Http::fake([
        config('api-auth.url') . '/onboarding/validate-token' => Http::response(['ability' => 'onboarding'], 200),
    ]);

    expect(fn () => $this->authService->validateOnboardingToken('onboarding-sanctum-token'))
        ->toThrow(FailedRequestException::class);
});

test('it throws a failed request exception when a 200 validate-token response has a null company_id, since that key is not nullable', function () {
    Http::fake([
        config('api-auth.url') . '/onboarding/validate-token' => Http::response(['company_id' => null, 'ability' => 'onboarding'], 200),
    ]);

    expect(fn () => $this->authService->validateOnboardingToken('onboarding-sanctum-token'))
        ->toThrow(FailedRequestException::class);
});

test('it throws a failed request exception when a 200 validate-token response has company_id as a string', function () {
    Http::fake([
        config('api-auth.url') . '/onboarding/validate-token' => Http::response(['company_id' => '42', 'ability' => 'onboarding'], 200),
    ]);

    expect(fn () => $this->authService->validateOnboardingToken('onboarding-sanctum-token'))
        ->toThrow(FailedRequestException::class);
});

test('it throws a failed request exception when a 200 validate-token response has a non-string ability', function () {
    Http::fake([
        config('api-auth.url') . '/onboarding/validate-token' => Http::response(['company_id' => 42, 'ability' => 123], 200),
    ]);

    expect(fn () => $this->authService->validateOnboardingToken('onboarding-sanctum-token'))
        ->toThrow(FailedRequestException::class);
});

test('it throws a failed request exception when a 200 validate-token response has a null ability, since that key is not nullable', function () {
    Http::fake([
        config('api-auth.url') . '/onboarding/validate-token' => Http::response(['company_id' => 42, 'ability' => null], 200),
    ]);

    expect(fn () => $this->authService->validateOnboardingToken('onboarding-sanctum-token'))
        ->toThrow(FailedRequestException::class);
});
