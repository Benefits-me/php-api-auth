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
├── .github/workflows/       # GitHub Actions workflows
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
├── .release-please-manifest.json # Current released version, updated by release-please
├── release-please-config.json  # release-please configuration
├── CHANGELOG.md             # Release notes (created by release-please)
├── README.md                # Project documentation
└── LICENSE                  # License file
```

## Versioning

Releases are cut automatically by [release-please](https://github.com/googleapis/release-please) from the commits on `develop`. Merge PRs with a merge commit, not a squash. Commit messages and PR titles must follow [Conventional Commits](https://www.conventionalcommits.org/):

| Commit type | Version bump |
|---|---|
| `fix:`, `perf:`, `revert:` | patch (`1.2.0` → `1.2.1`) |
| `feat:` | minor (`1.2.0` → `1.3.0`) |
| `BREAKING CHANGE:` footer, or `!` after any type (`feat!:`, `chore!:`) | major (`1.2.0` → `2.0.0`) |
| `chore:`, `ci:`, `docs:`, `refactor:`, `test:` | no release |

Every conventional commit on the branch counts on its own, not only the PR title: a `fix:` commit on a `chore:` PR still cuts a patch release and appears in `CHANGELOG.md`. Use a non-releasing type for review-round commits.

Mark a breaking change with a `BREAKING CHANGE: <description>` footer in a commit message on the branch. A `!` in the PR title is not picked up from a merge commit.

release-please reads the branch commits that were committed after the last release. If a release PR was merged while your branch was open, rebase the branch onto `develop` before merging, otherwise its older commits are skipped.

How a release happens:

1. After a releasable commit lands on `develop`, release-please opens or updates a release PR titled `chore(develop): release X.Y.Z` from the branch `release-please--branches--develop`, labelled `autorelease: pending`. Do not rename that PR, edit its body or remove the label — release-please relies on all three to recognise it.
2. Before merging, check the version in the title: a major release is not picked up by consuming projects until they raise their constraint, so make sure it is intended.
3. Merging the release PR creates the git tag `vX.Y.Z` and a GitHub Release, and updates `CHANGELOG.md` and `.release-please-manifest.json`.
4. Consuming projects pick up minor and patch releases within their version constraint with `composer update benefits-me/php-api-auth`. A major release needs the constraint raised in the consuming project first.

Do not create version tags by hand, on `develop` or on `main`. `main` is no longer a release branch; release-please computes the next version from `.release-please-manifest.json`, so a manual tag puts it out of sync.
