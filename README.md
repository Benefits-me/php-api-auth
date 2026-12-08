# php-api-auth

## Installation

### Require Package
```shell
composer require benefits-me/php-api-auth
```

### Publish provider and configuration
```shell
php artisan vendor:publish --provider="BenefitsMe\ApiAuth\Provider\AuthServiceProvider"
```

### Configuration

| Env var | Default | Required for |
|---|---|---|
| `AUTH_API_URL` | `https://auth.api.benefits.me` | all methods |
| `AUTH_API_VERSION` | `1.0.0` | all methods |
| `AUTH_API_SERVICE_SECRET` | none | the four `sendOnboardingOtp`/`verifyOnboardingOtp`/`attachOnboardingAdmin`/`validateOnboardingToken` methods — every call throws `ServiceSecretMissingException` without it |

If `config/api-auth.php` was published before this key existed, re-run the `vendor:publish` command above (or add `'service_secret' => env('AUTH_API_SERVICE_SECRET')` by hand) — setting the env var alone does nothing for an already-published config file that doesn't read it.

## Project Structure

```text
/
├── config/                  # Configuration files (e.g. api-auth.php)
├── src/                     # Library source code
│   ├── Enums/               # Enum types
│   ├── Exceptions/          # Custom exception classes
│   ├── Provider/            # Service providers (e.g. AuthServiceProvider)
│   └── Services/            # Service classes (e.g. AuthService)
├── tests/                   # PEST unit and feature tests
│   ├── Feature/             # Feature tests
│   ├── Unit/                # Unit tests
│   ├── Pest.php             # PEST bootstrap file
│   └── TestCase.php         # Base test class
├── vendor/                  # Composer dependencies (auto-generated)
├── composer.json            # Composer configuration file
├── composer.lock            # Composer lock file
├── phpunit.xml              # PHPUnit configuration
├── README.md                # Project documentation
└── LICENSE                  # License file
```
