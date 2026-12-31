# Webhook

> HMAC-SHA256 webhook signing, replay-protected verification, secret rotation, Standard Webhooks (v1), and GitHub/Shopify raw HMAC checks.

Canonical: https://foundry.insightdevhub.ro/docs/webhook/  
Namespace: `Foundry\Webhook` · File: `Webhook.php` · Version 1.0 · PHP 8.3+

Webhook signing, replay-protected verification, and third-party signature checks.

Covers both outbound and inbound webhook security in a single standalone file:

- Signs payloads with HMAC-SHA256 bound to a Unix timestamp and optional event ID (`t=<ts>,v1=<hex>` or `id=<id>,t=<ts>,v1=<hex>`, compatible with Stripe's scheme).
- `prepare()` encodes JSON deterministically once and signs the exact wire bytes so outbound payload serialization can never diverge from the computed signature.
- `verify()` / `verifyJson()` enforce timestamp freshness (anti-replay, rejecting both stale and far-future timestamps), constant-time comparison (`hash_equals`), and zero-downtime secret rotation (`string|list<string>`).
- `verifyStandard()` verifies Standard Webhooks (`webhook-id`, `webhook-timestamp`, `webhook-signature` with `v1,<base64>` and `whsec_` base64 keys — used by Svix, Clerk, Resend, OpenAI, Supabase).
- `verifyHmac()` / `isValidHmac()` verify raw-body HMAC headers (GitHub `sha256=<hex>`, Meta, Linear, Shopify base64 HMAC) with an allowlist of strong SHA-2 algorithms.

Error messages never disclose secrets, signatures, or raw payload contents.

Zero external dependencies — pure PHP 8.3+.

## Installation

```php
require_once __DIR__.'/lib/Utilities/Webhook.php';

use Foundry\Webhook;
```

## Constants

| Constant | Type | Value | Description |
| --- | --- | --- | --- |
| `DEFAULT_HEADER` | `string` | `'X-Webhook-Signature'` | Default signature HTTP header name used by prepare(). |
| `DEFAULT_ID_HEADER` | `string` | `'X-Webhook-Id'` | Default event ID HTTP header name added by prepare() when an ID is provided. |
| `DEFAULT_TOLERANCE` | `int` | `300` | Default allowed clock skew / replay window in seconds (5 minutes). |
| `MIN_SECRET_LENGTH` | `int` | `16` | Minimum allowed secret length in bytes (128 bits). |

## Methods

### generateSecret()

```php
public static function generateSecret(int $bytes = 32): string
```

Generates a cryptographically secure signing secret formatted as `whsec_<base64>`.

Can be stored directly in `.env`. Works both as a literal string with `sign()` / `verify()` and as a Standard Webhooks `whsec_` base64 secret with `verifyStandard()`.

Parameters:
- `$bytes` (`int`, default `32`): Number of random bytes of entropy (minimum 16, default 32).

Returns `non-empty-string`: Generated secret string.

Throws:
- `InvalidArgumentException`: If `$bytes` is smaller than MIN_SECRET_LENGTH.

### sign()

```php
public static function sign(string $payload, string|array $secrets, ?int $timestamp = null, ?string $id = null): string
```

Signs a raw payload with one or more secrets (supporting zero-downtime key rotation).

Produces `t=<ts>,v1=<hex>` (or `id=<id>,t=<ts>,v1=<hex>` when `$id` is given). When multiple secrets are passed, appends one `v1=<hex>` segment per secret.

Secrets prefixed with `base64:` are strictly base64-decoded before use; all other secrets (including literal `whsec_...` strings) are used as raw bytes.

Parameters:
- `$payload` (`string`, required): Exact raw request body bytes to sign.
- `$secrets` (`string|list<string>`, required): Signing secret or non-empty list of secrets (newest first).
- `$timestamp` (`int|null`, default `null`): Unix timestamp in seconds (`null` = current time).
- `$id` (`string|null`, default `null`): Optional event ID bound to the signature (`[A-Za-z0-9._:-]{1,128}`).

Returns `non-empty-string`: Formatted signature header value.

Throws:
- `InvalidArgumentException`: If secrets, timestamp, or event ID are invalid.

### prepare()

```php
public static function prepare(
    array|string $payload,
    string|array $secrets,
    ?string $id = null,
    ?int $timestamp = null,
    string $signatureHeader = self::DEFAULT_HEADER
): array
```

Prepares an outbound webhook request body and signed HTTP headers atomically.

If `$payload` is an array, encodes it to JSON once (`JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE`) and signs those exact bytes so the HTTP client transmits the identical byte sequence.

Parameters:
- `$payload` (`array<array-key, mixed>|string`, required): Array to JSON-encode, or pre-encoded raw JSON/string body.
- `$secrets` (`string|list<string>`, required): Signing secret or non-empty list of secrets.
- `$id` (`string|null`, default `null`): Optional event ID (bound into the signature and exposed as `X-Webhook-Id`).
- `$timestamp` (`int|null`, default `null`): Optional Unix timestamp (`null` = current time).
- `$signatureHeader` (`string`, default `self::DEFAULT_HEADER`): Header name for the signature (default `X-Webhook-Signature`).

Returns `array{body: string, headers: array<string, string>, id: ?string, timestamp: int, signature: non-empty-string}`.

Throws:
- `InvalidArgumentException`: If secrets, timestamp, ID, header name, or JSON encoding fail.

### verify()

```php
public static function verify(
    string $payload,
    string $signatureHeader,
    string|array $secrets,
    int $tolerance = self::DEFAULT_TOLERANCE,
    ?int $now = null,
    ?string $expectedId = null
): array
```

Verifies a signed webhook header (`t=<ts>,v1=<hex>` or `id=<id>,t=<ts>,v1=<hex>`).

Enforces header syntax, optional event ID binding, timestamp freshness within `+/- $tolerance` seconds, and constant-time HMAC-SHA256 matching across all provided secrets and `v1` signatures.

Parameters:
- `$payload` (`string`, required): Exact raw HTTP request body bytes.
- `$signatureHeader` (`string`, required): Value of the signature header (e.g. `X-Webhook-Signature`, `Stripe-Signature`).
- `$secrets` (`string|list<string>`, required): Signing secret or list of accepted secrets (for rotation).
- `$tolerance` (`int`, default `self::DEFAULT_TOLERANCE`): Maximum allowed age / clock skew in seconds (must be > 0, default 300).
- `$now` (`int|null`, default `null`): Current Unix timestamp (`null` = `time()`). Useful for deterministic tests.
- `$expectedId` (`string|null`, default `null`): Optional expected event ID (e.g. from `X-Webhook-Id`) that must match header `id`.

Returns `array{timestamp: int, id: ?string, age: int}`: Verified webhook metadata.

Throws:
- `InvalidArgumentException`: On invalid secret configuration, non-positive tolerance, or invalid `$expectedId`.
- `UnexpectedValueException`: If header is malformed, ID mismatches, timestamp is expired/future, or signature fails.

### verifyJson()

```php
public static function verifyJson(
    string $payload,
    string $signatureHeader,
    string|array $secrets,
    int $tolerance = self::DEFAULT_TOLERANCE,
    ?int $now = null,
    ?string $expectedId = null,
    int $maxDepth = 512
): array
```

Verifies the signature first and only then decodes the JSON payload (verify-then-parse).

Prevents unauthenticated JSON payloads from reaching the parser and ensures the top-level decoded JSON value is an array/object.

Parameters:
- `$payload` (`string`, required): Exact raw HTTP request body bytes.
- `$signatureHeader` (`string`, required): Value of the signature header.
- `$secrets` (`string|list<string>`, required): Signing secret or list of accepted secrets.
- `$tolerance` (`int`, default `self::DEFAULT_TOLERANCE`): Maximum allowed age / clock skew in seconds (default 300).
- `$now` (`int|null`, default `null`): Current Unix timestamp (`null` = `time()`).
- `$expectedId` (`string|null`, default `null`): Optional expected event ID.
- `$maxDepth` (`int<1, max>`, default `512`): Maximum JSON nesting depth (default 512).

Returns `array{timestamp: int, id: ?string, age: int, payload: array<array-key, mixed>}`.

Throws:
- `InvalidArgumentException`: On invalid secrets, tolerance, expected ID, or depth.
- `UnexpectedValueException`: If verification fails, JSON is invalid, or top-level JSON is not an array/object.

### isValid()

```php
public static function isValid(
    string $payload,
    string $signatureHeader,
    string|array $secrets,
    int $tolerance = self::DEFAULT_TOLERANCE,
    ?int $now = null,
    ?string $expectedId = null
): bool
```

Non-throwing boolean check around `verify()`.

Returns `false` on malformed headers, expired/future timestamps, ID mismatch, or invalid signatures, while still throwing `InvalidArgumentException` for broken caller configuration (weak secrets or invalid tolerance).

Parameters:
- `$payload` (`string`, required)
- `$signatureHeader` (`string`, required)
- `$secrets` (`string|list<string>`, required)
- `$tolerance` (`int`, default `self::DEFAULT_TOLERANCE`)
- `$now` (`?int`, default `null`)
- `$expectedId` (`?string`, default `null`)

Returns `bool`.

Throws:
- `InvalidArgumentException`: On invalid secret configuration, tolerance, or `$expectedId`.

### verifyStandard()

```php
public static function verifyStandard(
    string $payload,
    string $webhookId,
    string $webhookTimestamp,
    string $webhookSignature,
    string|array $secrets,
    int $tolerance = self::DEFAULT_TOLERANCE,
    ?int $now = null
): array
```

Verifies a Standard Webhooks request (`webhook-id`, `webhook-timestamp`, `webhook-signature`).

Follows the Standard Webhooks specification (used by Svix, Clerk, Resend, OpenAI, Supabase): strips the `whsec_` prefix and base64-decodes the secret, validates the timestamp within `+/- $tolerance`, and checks `v1,<base64>` HMAC-SHA256 signatures over `"{$webhookId}.{$webhookTimestamp}.{$payload}"` in constant time.

Parameters:
- `$payload` (`string`, required): Exact raw HTTP request body bytes.
- `$webhookId` (`string`, required): Value of the `webhook-id` header.
- `$webhookTimestamp` (`string`, required): Value of the `webhook-timestamp` header (Unix seconds).
- `$webhookSignature` (`string`, required): Value of the `webhook-signature` header (`v1,<base64> ...`).
- `$secrets` (`string|list<string>`, required): Standard Webhooks secret(s) (`whsec_<base64>` or `<base64>`).
- `$tolerance` (`int`, default `self::DEFAULT_TOLERANCE`): Maximum allowed age / clock skew in seconds (default 300).
- `$now` (`int|null`, default `null`): Current Unix timestamp (`null` = `time()`).

Returns `array{id: non-empty-string, timestamp: int, age: int}`.

Throws:
- `InvalidArgumentException`: On invalid base64 secret(s) or non-positive tolerance.
- `UnexpectedValueException`: On missing headers, expired/future timestamp, or invalid signature.

### verifyHmac()

```php
public static function verifyHmac(
    string $payload,
    string $signatureHeader,
    string|array $secrets,
    string $algorithm = 'sha256',
    ?string $prefix = 'sha256=',
    string $encoding = 'hex'
): void
```

Verifies a raw-body HMAC signature header (e.g. GitHub `sha256=<hex>`, Shopify base64).

Accepts only SHA-2 family algorithms (`sha256`, `sha384`, `sha512`) and compares in constant time across one or more secrets.

Parameters:
- `$payload` (`string`, required): Exact raw HTTP request body bytes.
- `$signatureHeader` (`string`, required): Header value (e.g. `sha256=abcdef...` or raw base64).
- `$secrets` (`string|list<string>`, required): Signing secret or list of accepted secrets.
- `$algorithm` (`string`, default `'sha256'`): Hash algorithm: `sha256`, `sha384`, or `sha512`.
- `$prefix` (`string|null`, default `'sha256='`): Expected prefix to strip before comparison (default `sha256=`; `null` for none).
- `$encoding` (`string`, default `'hex'`): Digest encoding: `hex` or `base64`.

Throws:
- `InvalidArgumentException`: On invalid secret(s), unsupported algorithm, or unsupported encoding.
- `UnexpectedValueException`: If the prefix is missing or the signature does not match.

### isValidHmac()

```php
public static function isValidHmac(
    string $payload,
    string $signatureHeader,
    string|array $secrets,
    string $algorithm = 'sha256',
    ?string $prefix = 'sha256=',
    string $encoding = 'hex'
): bool
```

Non-throwing boolean check around `verifyHmac()`.

Parameters:
- `$payload` (`string`, required)
- `$signatureHeader` (`string`, required)
- `$secrets` (`string|list<string>`, required)
- `$algorithm` (`string`, default `'sha256'`)
- `$prefix` (`?string`, default `'sha256='`)
- `$encoding` (`string`, default `'hex'`)

Returns `bool`.

Throws:
- `InvalidArgumentException`: On invalid secret(s), unsupported algorithm, or unsupported encoding.

