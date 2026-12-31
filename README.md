<div align="center">

# Foundry

**53 standalone, single-file PHP 8.3+ utility classes that fail loudly — never silently.**

Zero third-party runtime dependencies · Strict typing · Explicit SPL exceptions · Hardened by default

[Documentation](https://foundry.insightdevhub.ro) · [Live Demo Sandbox](https://foundry.insightdevhub.ro/demo/) · [Latest Release (.zip)](https://github.com/liviu10/foundry/releases/latest) · [Full Class Catalog](library/README.md)

<br>

[![CI](https://github.com/liviu10/foundry/actions/workflows/ci.yml/badge.svg)](https://github.com/liviu10/foundry/actions/workflows/ci.yml)
[![Security (Trivy)](https://github.com/liviu10/foundry/actions/workflows/security.yml/badge.svg)](https://github.com/liviu10/foundry/actions/workflows/security.yml)
[![Release](https://img.shields.io/github/v/release/liviu10/foundry?color=f97316&label=release)](https://github.com/liviu10/foundry/releases/latest)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

[![PHP 8.3 | 8.4 | 8.5](https://img.shields.io/badge/PHP-8.3%20%7C%208.4%20%7C%208.5-777BB4?logo=php&logoColor=white)](.github/workflows/ci.yml)
[![PHPStan level max](https://img.shields.io/badge/PHPStan-level%20max%20(0%20errors)-16a34a)](library/phpstan.neon)
[![PHPUnit](https://img.shields.io/badge/PHPUnit-1%2C749%20tests%20%C2%B7%2059%2C980%20assertions-16a34a)](.github/workflows/ci.yml)
[![Pint + Rector](https://img.shields.io/badge/Pint%20%2B%20Rector-passing-16a34a)](library/composer.json)
[![Dependencies](https://img.shields.io/badge/runtime%20dependencies-0-16a34a)](library/composer.json)

</div>

---

## At a Glance

| Metric | Value | Verified by |
| --- | --- | --- |
| **Standalone classes** | **53** single-file utilities (`553` methods) | [`library/src/`](library/src/) |
| **Automated tests** | **1,749** PHPUnit tests (`1,742` executed in CI; `7` live MySQL/Oracle integration tests skipped without DB env vars) · **59,980** assertions | [GitHub Actions CI](.github/workflows/ci.yml) (`PHP 8.3`, `8.4`, `8.5`) |
| **Static analysis** | **PHPStan `level: max`** — `0` errors, `0` baselines, `0` ignores | [`library/phpstan.neon`](library/phpstan.neon) |
| **Code quality** | **Laravel Pint** + **Rector** (dry-run clean) | [`library/composer.json`](library/composer.json) |
| **Container & supply-chain security** | **Trivy** (`fs`, `secret`, `config`, container images) | [Security Workflow](.github/workflows/security.yml) |
| **Runtime dependencies** | **0** — copy only the `.php` files you need | Pure native PHP 8.3+ |

---

## Why Foundry?

Native PHP often fails quietly — returning `false`, coercing `'12abc'` to `12`, rolling `31.02.2026` into March, truncating floats in money calculations, or silently accepting forged tokens and XML entities. Every Foundry class enforces `declare(strict_types=1)` and throws explicit SPL exceptions without leaking secrets or PII in error messages.

```php
use Foundry\Cast;
use Foundry\Date;
use Foundry\HttpClient;
use Foundry\Money;
use Foundry\Webhook;

// Strict conversion: '12' -> 12; 'abc' or '' -> UnexpectedValueException
$id = Cast::toInt($_GET['id'] ?? null);

// Strict calendar parsing: '31.02.2026' -> UnexpectedValueException (never rolled over to March)
$date = Date::parse('15.03.2026', 'd.m.Y');

// Exact arbitrary-precision decimal arithmetic (bcmath)
$total = Money::add('1250.50', '99.99'); // '1350.49'

// SSRF-hardened HTTP request (blocks loopback/private/metadata IPs + pins DNS via CURLOPT_RESOLVE)
$res = HttpClient::post($callbackUrl, ['json' => $event, 'blockPrivateIps' => true]);

// Replay-protected HMAC-SHA256 webhook verification (verify-then-parse + secret rotation)
$verified = Webhook::verifyJson($rawBody, $signatureHeader, [$newSecret, $oldSecret]);
```

---

## Live Interactive Demo

Try Foundry directly in your browser at **[foundry.insightdevhub.ro/demo](https://foundry.insightdevhub.ro/demo/)** — powered by a dedicated, isolated PHP 8.3 container capped at **48 MB RAM · 0.5 CPU · read-only rootfs · zero outbound network**:

1. **Streaming CSV & Excel (`.xlsx`) Benchmark** — writes and batch-validates **100,000 rows** in `O(1)` memory (~5 MB peak RAM) with zero PhpSpreadsheet dependency and automatic formula-injection neutralization.
2. **Native PHP vs. Foundry** — side-by-side comparison of silent PHP traps (`Cast`, `Date`, `Money`, `Json`, `Regex`).
3. **Enterprise Romania** — live `CNP`, `CUI`, `IBAN` validation, legal holidays, and Romanian business-day math (`RoValidator`, `Date`).
4. **Security Sandbox** — simulated attacks against `Crypt` (AES-256-GCM tampering & context swap), `Token` (`alg: none` & expiry), `Xml` (XXE & XSD PII redaction), `Log` (secret masking & newline injection), `Zip` (Zip-Slip), `Serializer`, `Url`, `Upload`, `SecurityHeaders`, and `Process`.
5. **Web & Data Pipeline** — end-to-end `SQLite` + `Paginator` + `BotDetection` + `RateLimiter`.

---

## Quick Start

### Option 1 — Copy only what you need (zero Composer)

Download the latest release archive from **[GitHub Releases](https://github.com/liviu10/foundry/releases/latest)** (`foundry-php83.zip`, SHA-256 published per release) and include only the files you use:

```php
require_once __DIR__.'/lib/Foundry/Json.php';
require_once __DIR__.'/lib/Foundry/Uuid.php';

use Foundry\Json;
use Foundry\Uuid;

$id = Uuid::v7(); // Time-ordered, process-monotonic RFC 9562 UUID v7
$payload = Json::encode(['id' => $id]);
```

### Option 2 — Single SPL autoloader

```php
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Foundry\\')) {
        $file = __DIR__.'/lib/Foundry/'.substr($class, 8).'.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
```

> If you call global helper functions (`e()` from `Str.php`, or `dump()` / `dd()` from `Debug.php`) before referencing their classes, load those files explicitly with `require_once`.

---

## Class Overview (53 Utilities)

Full documentation with signatures and examples is available at **[foundry.insightdevhub.ro/docs](https://foundry.insightdevhub.ro/docs/)** and in [`library/README.md`](library/README.md).

| Category | Classes |
| --- | --- |
| **Core & Filesystem** | `ErrorHandler`, `Json`, `File`, `Regex`, `Cast`, `Encoding`, `Upload`, `Process`, `Zip`, `Image`, `Ini`, `Base64`, `Serializer` |
| **Text, Dates & Validation** | `Str`, `Arr`, `Date`, `Number`, `Money`, `Validator`, `RoValidator` |
| **Databases** | `MySQL`, `Oracle`, `SQLite`, `Paginator` |
| **Import / Export** | `Csv`, `Xlsx`, `Xml` |
| **Security & Infrastructure** | `Env`, `Config`, `Log`, `HttpClient`, `Cache`, `Retry`, `RateLimiter`, `Crypt`, `Token`, `Uuid`, `Webhook`, `Mailer` |
| **Web & HTTP** | `Request`, `Response`, `Session`, `Csrf`, `View`, `Url`, `SecurityHeaders`, `BotDetection`, `Breadcrumbs`, `Flash`, `FormBuilder` |
| **Development & Testing** | `Debug`, `Timer`, `Faker` |

---

## Quality Gates & Local Verification

All checks run automatically in [`.github/workflows/ci.yml`](.github/workflows/ci.yml) across **PHP 8.3, 8.4, and 8.5**:

```bash
cd library
composer install

composer lint            # Laravel Pint (code style)
composer refactor:check  # Rector (dry-run, PHP 8.3+)
composer analyse         # PHPStan level: max (0 errors, 0 baselines)
composer test            # PHPUnit 12 (1,749 tests, 59,980 assertions)
composer check           # Runs all 4 gates in sequence
```

Security scanning runs automatically in [`.github/workflows/security.yml`](.github/workflows/security.yml) via **Trivy** (on `docker/` & `composer.lock` changes + weekly schedule):
- Repository vulnerability & secret scan (`trivy fs`)
- Docker & Compose IaC misconfiguration scan (`trivy config docker/`)
- Container image CVE scans on `foundry-library` (Nginx Alpine) and `foundry-demo` (PHP 8.3-FPM Alpine)

---

## Documentation Site, Releases & Deployment

<details>
<summary><strong>Repository Structure</strong></summary>

```text
library/
  src/                      53 standalone PHP 8.3+ utility classes (*.php)
  tests/                    PHPUnit 12 test suite (1,749 tests)
  README.md                 Full class catalog & usage guide
  phpstan.neon              PHPStan level: max configuration
demo/                       Isolated PHP 8.3 live sandbox backend (/demo/api/*)
build.php                   Static site & deterministic release archive builder
build/                      Generator core (DocBlock, Markdown, Highlighter, Quality, Site)
content/                    Markdown guides & SEO title mappings
templates/                  Zero-JS-by-design HTML templates
assets/                     Source CSS, vendored Alpine.js (CSP build), icons
public/                     Generated static site (served read-only by Nginx)
dist/                       Generated foundry-php83.zip archive (gitignored)
docker/
  docker-compose.yml        Production compose stack (foundry-docs + foundry-demo)
  Dockerfile                Hardened Nginx stable-alpine-slim (<21 MB, non-root, read-only)
  Dockerfile.demo           Hardened PHP 8.3-FPM Alpine (48 MB RAM, 0.5 CPU, no egress)
  nginx.conf                Sendfile, rate limiting, strict method & dotfile guards
  security-headers.conf     A+ CSP, HSTS, COOP, CORP, Permissions-Policy
.github/workflows/
  ci.yml                    PHP 8.3 / 8.4 / 8.5 matrix (Pint, Rector, PHPStan, PHPUnit, build)
  security.yml              Trivy FS, Secret, IaC & container image scanning
  release.yml               Automated GitHub Release & foundry-php83.zip publishing on v* tags
```

</details>

<details>
<summary><strong>Local Site Build & Automated GitHub Releases</strong></summary>

Requirements: PHP 8.3+ with `zip`, `mbstring`, and `tokenizer`.

```bash
php build.php                                   # Regenerate public/ and dist/foundry-php83.zip
php build.php --base-url=http://localhost:8080  # Local preview build
php -S localhost:8080 -t public                 # Preview static site locally
```

To publish a new release with matching deterministic SHA-256:

```bash
# 1. Commit library changes first (so git timestamps on library/src/*.php are final)
git commit -m "feat: ..."

# 2. Rebuild public/ with final timestamps and commit
php build.php
git add public/
git commit -m "Rebuild static site for vX.Y.Z"

# 3. Push master and annotated v* tag (triggers CI + automatic GitHub Release)
git push origin master
git tag -a vX.Y.Z -m "Foundry vX.Y.Z"
git push origin vX.Y.Z
```

</details>

<details>
<summary><strong>Production Container Deployment (Podman / Docker)</strong></summary>

Both `foundry-library` (Nginx, 24 MB RAM cap, read-only, non-root UID `101`) and `foundry-demo` (PHP 8.3-FPM, 48 MB RAM / 0.5 CPU cap, read-only, non-root UID `82`, internal-only network) are defined in [`docker/docker-compose.yml`](docker/docker-compose.yml).

**Routine content / library update (zero rebuild):**

```bash
cd /var/www/foundry.insightdevhub.ro
git pull origin master
podman restart foundry-demo
podman exec foundry-library nginx -s reload
```

> Always run `nginx -s reload` **after** `podman restart foundry-demo` so Nginx refreshes internal DNS and clears `open_file_cache`.

**Full container rebuild (after Dockerfile or Compose changes):**

```bash
cd /var/www/foundry.insightdevhub.ro/docker
podman compose -f docker-compose.yml down
podman compose -f docker-compose.yml up -d --build
```

</details>

---

## License & Author

Released under the **[MIT License](LICENSE)**.  
Built by **Liviu Voica** • [Insight Dev Hub](https://insightdevhub.ro/en)
