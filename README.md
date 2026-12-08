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

`AuthServiceProvider::register()` merges the package's own config defaults under whatever is published, so an already-published `config/api-auth.php` missing this key still picks it up from the env var — no republish needed. The one thing that DOES break it: a cached config (`php artisan config:cache`) skips that merge entirely and freezes `env()` reads at cache time, so run `php artisan config:clear` (or rebuild the cache) after adding the var.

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
