<?php

declare(strict_types=1);

namespace Foundry;

use InvalidArgumentException;
use JsonException;
use UnexpectedValueException;

/**
 * Webhook signing, replay-protected verification, and third-party signature checks.
 *
 * Covers both outbound and inbound webhook security in a single standalone file:
 *   - Signs payloads with HMAC-SHA256 bound to a Unix timestamp and optional event ID
 *     (`t=<ts>,v1=<hex>` or `id=<id>,t=<ts>,v1=<hex>`, compatible with Stripe's scheme).
 *   - `prepare()` encodes JSON deterministically once and signs the exact wire bytes so
 *     outbound payload serialization can never diverge from the computed signature.
 *   - `verify()` / `verifyJson()` enforce timestamp freshness (anti-replay, rejecting both
 *     stale and far-future timestamps), constant-time comparison (`hash_equals`), and
 *     zero-downtime secret rotation (`string|list<string>`).
 *   - `verifyStandard()` verifies Standard Webhooks (`webhook-id`, `webhook-timestamp`,
 *     `webhook-signature` with `v1,<base64>` and `whsec_` base64 keys — used by Svix,
 *     Clerk, Resend, OpenAI, Supabase).
 *   - `verifyHmac()` / `isValidHmac()` verify raw-body HMAC headers (GitHub `sha256=<hex>`,
 *     Meta, Linear, Shopify base64 HMAC) with an allowlist of strong SHA-2 algorithms.
 *
 * Error messages never disclose secrets, signatures, or raw payload contents.
 *
 * Zero external dependencies — pure PHP 8.3+.
 *
 * @category Utilities
 *
 * @version 1.0
 *
 * @since PHP 8.3
 *
 * @author Voica Liviu
 * @license MIT
 */
final class Webhook
{
    /** Default signature HTTP header name used by prepare(). */
    public const string DEFAULT_HEADER = 'X-Webhook-Signature';

    /** Default event ID HTTP header name added by prepare() when an ID is provided. */
    public const string DEFAULT_ID_HEADER = 'X-Webhook-Id';

    /** Default allowed clock skew / replay window in seconds (5 minutes). */
    public const int DEFAULT_TOLERANCE = 300;

    /** Minimum allowed secret length in bytes (128 bits). */
    public const int MIN_SECRET_LENGTH = 16;

    /** Maximum number of v1 signatures accepted in a single header to prevent DoS. */
    private const int MAX_SIGNATURES_PER_HEADER = 10;

    /** Allowed HMAC hash algorithms for raw HMAC verification. */
    private const array ALLOWED_ALGORITHMS = ['sha256', 'sha384', 'sha512'];

    /** Pattern for valid event IDs embedded in signature headers (no header injection). */
    private const string ID_PATTERN = '/\A[A-Za-z0-9._:-]{1,128}\z/';

    /** Pattern for valid HTTP header names. */
    private const string HEADER_NAME_PATTERN = '/\A[A-Za-z0-9-]{1,64}\z/';

    /** Pattern for positive Unix timestamps (1 to 19 digits, no leading zero). */
    private const string TIMESTAMP_PATTERN = '/\A[1-9][0-9]{0,18}\z/';

    /** Pattern for a 64-character hex-encoded SHA-256 MAC. */
    private const string HEX_SHA256_PATTERN = '/\A[0-9a-fA-F]{64}\z/';

    private function __construct() {}

    /**
     * Generates a cryptographically secure signing secret formatted as `whsec_<base64>`.
     *
     * Can be stored directly in `.env`. Works both as a literal string with `sign()` /
     * `verify()` and as a Standard Webhooks `whsec_` base64 secret with `verifyStandard()`.
     *
     * @param  int  $bytes  Number of random bytes of entropy (minimum 16, default 32).
     * @return non-empty-string Generated secret string.
     *
     * @throws InvalidArgumentException If `$bytes` is smaller than MIN_SECRET_LENGTH.
     */
    public static function generateSecret(int $bytes = 32): string
    {
        if ($bytes < self::MIN_SECRET_LENGTH) {
            throw new InvalidArgumentException(
                sprintf('Webhook::generateSecret(): secret length must be at least %d bytes, got %d.', self::MIN_SECRET_LENGTH, $bytes)
            );
        }

        return 'whsec_'.base64_encode(random_bytes($bytes));
    }

    /**
     * Signs a raw payload with one or more secrets (supporting zero-downtime key rotation).
     *
     * Produces `t=<ts>,v1=<hex>` (or `id=<id>,t=<ts>,v1=<hex>` when `$id` is given).
     * When multiple secrets are passed, appends one `v1=<hex>` segment per secret.
     *
     * Secrets prefixed with `base64:` are strictly base64-decoded before use; all other
     * secrets (including literal `whsec_...` strings) are used as raw bytes.
     *
     * @param  string  $payload  Exact raw request body bytes to sign.
     * @param  string|list<string>  $secrets  Signing secret or non-empty list of secrets (newest first).
     * @param  int|null  $timestamp  Unix timestamp in seconds (`null` = current time).
     * @param  string|null  $id  Optional event ID bound to the signature (`[A-Za-z0-9._:-]{1,128}`).
     * @return non-empty-string Formatted signature header value.
     *
     * @throws InvalidArgumentException If secrets, timestamp, or event ID are invalid.
     */
    public static function sign(string $payload, string|array $secrets, ?int $timestamp = null, ?string $id = null): string
    {
        $resolvedSecrets = self::resolveSecrets('sign', $secrets);
        $ts = $timestamp ?? time();

        if ($ts <= 0) {
            throw new InvalidArgumentException('Webhook::sign(): timestamp must be a positive Unix timestamp.');
        }

        if ($id !== null) {
            self::assertEventId('sign', $id);
        }

        $signedContent = self::buildSignedContent($payload, $ts, $id);
        $parts = [];

        if ($id !== null) {
            $parts[] = 'id='.$id;
        }

        $parts[] = 't='.$ts;

        foreach ($resolvedSecrets as $secret) {
            $parts[] = 'v1='.hash_hmac('sha256', $signedContent, $secret);
        }

        return implode(',', $parts);
    }

    /**
     * Prepares an outbound webhook request body and signed HTTP headers atomically.
     *
     * If `$payload` is an array, encodes it to JSON once (`JSON_THROW_ON_ERROR |
     * JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE`) and signs those exact bytes so
     * the HTTP client transmits the identical byte sequence.
     *
     * @param  array<array-key, mixed>|string  $payload  Array to JSON-encode, or pre-encoded raw JSON/string body.
     * @param  string|list<string>  $secrets  Signing secret or non-empty list of secrets.
     * @param  string|null  $id  Optional event ID (bound into the signature and exposed as `X-Webhook-Id`).
     * @param  int|null  $timestamp  Optional Unix timestamp (`null` = current time).
     * @param  string  $signatureHeader  Header name for the signature (default `X-Webhook-Signature`).
     * @return array{body: string, headers: array<string, string>, id: ?string, timestamp: int, signature: non-empty-string}
     *
     * @throws InvalidArgumentException If secrets, timestamp, ID, header name, or JSON encoding fail.
     */
    public static function prepare(
        array|string $payload,
        string|array $secrets,
        ?string $id = null,
        ?int $timestamp = null,
        string $signatureHeader = self::DEFAULT_HEADER
    ): array {
        if (preg_match(self::HEADER_NAME_PATTERN, $signatureHeader) !== 1) {
            throw new InvalidArgumentException('Webhook::prepare(): invalid signature header name.');
        }

        if (is_array($payload)) {
            try {
                $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            } catch (JsonException $e) {
                throw new InvalidArgumentException(
                    'Webhook::prepare(): failed to JSON-encode payload: '.$e->getMessage(),
                    0,
                    $e
                );
            }
        } else {
            $body = $payload;
        }

        $ts = $timestamp ?? time();
        $signature = self::sign($body, $secrets, $ts, $id);

        $headers = [
            'Content-Type' => 'application/json',
            $signatureHeader => $signature,
        ];

        if ($id !== null) {
            $headers[self::DEFAULT_ID_HEADER] = $id;
        }

        return [
            'body' => $body,
            'headers' => $headers,
            'id' => $id,
            'timestamp' => $ts,
            'signature' => $signature,
        ];
    }

    /**
     * Verifies a signed webhook header (`t=<ts>,v1=<hex>` or `id=<id>,t=<ts>,v1=<hex>`).
     *
     * Enforces header syntax, optional event ID binding, timestamp freshness within
     * `+/- $tolerance` seconds, and constant-time HMAC-SHA256 matching across all
     * provided secrets and `v1` signatures.
     *
     * @param  string  $payload  Exact raw HTTP request body bytes.
     * @param  string  $signatureHeader  Value of the signature header (e.g. `X-Webhook-Signature`, `Stripe-Signature`).
     * @param  string|list<string>  $secrets  Signing secret or list of accepted secrets (for rotation).
     * @param  int  $tolerance  Maximum allowed age / clock skew in seconds (must be > 0, default 300).
     * @param  int|null  $now  Current Unix timestamp (`null` = `time()`). Useful for deterministic tests.
     * @param  string|null  $expectedId  Optional expected event ID (e.g. from `X-Webhook-Id`) that must match header `id`.
     * @return array{timestamp: int, id: ?string, age: int} Verified webhook metadata.
     *
     * @throws InvalidArgumentException On invalid secret configuration, non-positive tolerance, or invalid `$expectedId`.
     * @throws UnexpectedValueException If header is malformed, ID mismatches, timestamp is expired/future, or signature fails.
     */
    public static function verify(
        string $payload,
        string $signatureHeader,
        string|array $secrets,
        int $tolerance = self::DEFAULT_TOLERANCE,
        ?int $now = null,
        ?string $expectedId = null
    ): array {
        $resolvedSecrets = self::resolveSecrets('verify', $secrets);
        self::assertTolerance('verify', $tolerance);

        if ($expectedId !== null) {
            self::assertEventId('verify', $expectedId);
        }

        $parsed = self::parseSignatureHeader($signatureHeader);
        $timestamp = $parsed['timestamp'];
        $id = $parsed['id'];
        $signatures = $parsed['signatures'];

        if ($expectedId !== null && ($id === null || ! hash_equals($expectedId, $id))) {
            throw new UnexpectedValueException('Webhook::verify(): webhook event ID mismatch.');
        }

        $currentTime = $now ?? time();
        $age = $currentTime - $timestamp;

        if (abs($age) > $tolerance) {
            throw new UnexpectedValueException(
                'Webhook::verify(): signature timestamp is outside the allowed tolerance window.'
            );
        }

        $signedContent = self::buildSignedContent($payload, $timestamp, $id);
        $matched = false;

        foreach ($resolvedSecrets as $secret) {
            $expected = hash_hmac('sha256', $signedContent, $secret);

            foreach ($signatures as $candidate) {
                if (hash_equals($expected, $candidate)) {
                    $matched = true;
                }
            }
        }

        if (! $matched) {
            throw new UnexpectedValueException('Webhook::verify(): invalid webhook signature.');
        }

        return [
            'timestamp' => $timestamp,
            'id' => $id,
            'age' => $age,
        ];
    }

    /**
     * Verifies the signature first and only then decodes the JSON payload (verify-then-parse).
     *
     * Prevents unauthenticated JSON payloads from reaching the parser and ensures the
     * top-level decoded JSON value is an array/object.
     *
     * @param  string  $payload  Exact raw HTTP request body bytes.
     * @param  string  $signatureHeader  Value of the signature header.
     * @param  string|list<string>  $secrets  Signing secret or list of accepted secrets.
     * @param  int  $tolerance  Maximum allowed age / clock skew in seconds (default 300).
     * @param  int|null  $now  Current Unix timestamp (`null` = `time()`).
     * @param  string|null  $expectedId  Optional expected event ID.
     * @param  int<1, max>  $maxDepth  Maximum JSON nesting depth (default 512).
     * @return array{timestamp: int, id: ?string, age: int, payload: array<array-key, mixed>}
     *
     * @throws InvalidArgumentException On invalid secrets, tolerance, expected ID, or depth.
     * @throws UnexpectedValueException If verification fails, JSON is invalid, or top-level JSON is not an array/object.
     */
    public static function verifyJson(
        string $payload,
        string $signatureHeader,
        string|array $secrets,
        int $tolerance = self::DEFAULT_TOLERANCE,
        ?int $now = null,
        ?string $expectedId = null,
        int $maxDepth = 512
    ): array {
        $meta = self::verify($payload, $signatureHeader, $secrets, $tolerance, $now, $expectedId);

        try {
            $decoded = json_decode($payload, true, $maxDepth, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new UnexpectedValueException('Webhook::verifyJson(): verified payload is not valid JSON.');
        }

        if (! is_array($decoded)) {
            throw new UnexpectedValueException('Webhook::verifyJson(): expected a JSON object or array payload.');
        }

        return [
            'timestamp' => $meta['timestamp'],
            'id' => $meta['id'],
            'age' => $meta['age'],
            'payload' => $decoded,
        ];
    }

    /**
     * Non-throwing boolean check around `verify()`.
     *
     * Returns `false` on malformed headers, expired/future timestamps, ID mismatch, or
     * invalid signatures, while still throwing `InvalidArgumentException` for broken
     * caller configuration (weak secrets or invalid tolerance).
     *
     * @param  string|list<string>  $secrets
     *
     * @throws InvalidArgumentException On invalid secret configuration, tolerance, or `$expectedId`.
     */
    public static function isValid(
        string $payload,
        string $signatureHeader,
        string|array $secrets,
        int $tolerance = self::DEFAULT_TOLERANCE,
        ?int $now = null,
        ?string $expectedId = null
    ): bool {
        try {
            self::verify($payload, $signatureHeader, $secrets, $tolerance, $now, $expectedId);

            return true;
        } catch (UnexpectedValueException) {
            return false;
        }
    }

    /**
     * Verifies a Standard Webhooks request (`webhook-id`, `webhook-timestamp`, `webhook-signature`).
     *
     * Follows the Standard Webhooks specification (used by Svix, Clerk, Resend, OpenAI,
     * Supabase): strips the `whsec_` prefix and base64-decodes the secret, validates the
     * timestamp within `+/- $tolerance`, and checks `v1,<base64>` HMAC-SHA256 signatures
     * over `"{$webhookId}.{$webhookTimestamp}.{$payload}"` in constant time.
     *
     * @param  string  $payload  Exact raw HTTP request body bytes.
     * @param  string  $webhookId  Value of the `webhook-id` header.
     * @param  string  $webhookTimestamp  Value of the `webhook-timestamp` header (Unix seconds).
     * @param  string  $webhookSignature  Value of the `webhook-signature` header (`v1,<base64> ...`).
     * @param  string|list<string>  $secrets  Standard Webhooks secret(s) (`whsec_<base64>` or `<base64>`).
     * @param  int  $tolerance  Maximum allowed age / clock skew in seconds (default 300).
     * @param  int|null  $now  Current Unix timestamp (`null` = `time()`).
     * @return array{id: non-empty-string, timestamp: int, age: int}
     *
     * @throws InvalidArgumentException On invalid base64 secret(s) or non-positive tolerance.
     * @throws UnexpectedValueException On missing headers, expired/future timestamp, or invalid signature.
     */
    public static function verifyStandard(
        string $payload,
        string $webhookId,
        string $webhookTimestamp,
        string $webhookSignature,
        string|array $secrets,
        int $tolerance = self::DEFAULT_TOLERANCE,
        ?int $now = null
    ): array {
        $resolvedSecrets = self::resolveStandardSecrets($secrets);
        self::assertTolerance('verifyStandard', $tolerance);

        if ($webhookId === '') {
            throw new UnexpectedValueException('Webhook::verifyStandard(): missing webhook-id header.');
        }

        if (preg_match(self::TIMESTAMP_PATTERN, $webhookTimestamp) !== 1) {
            throw new UnexpectedValueException('Webhook::verifyStandard(): invalid webhook-timestamp header.');
        }

        $timestamp = (int) $webhookTimestamp;
        $currentTime = $now ?? time();
        $age = $currentTime - $timestamp;

        if (abs($age) > $tolerance) {
            throw new UnexpectedValueException(
                'Webhook::verifyStandard(): signature timestamp is outside the allowed tolerance window.'
            );
        }

        $signatures = self::parseStandardSignatures($webhookSignature);
        $signedContent = $webhookId.'.'.$webhookTimestamp.'.'.$payload;
        $matched = false;

        foreach ($resolvedSecrets as $secret) {
            $expected = base64_encode(hash_hmac('sha256', $signedContent, $secret, true));

            foreach ($signatures as $candidate) {
                if (hash_equals($expected, $candidate)) {
                    $matched = true;
                }
            }
        }

        if (! $matched) {
            throw new UnexpectedValueException('Webhook::verifyStandard(): invalid webhook signature.');
        }

        return [
            'id' => $webhookId,
            'timestamp' => $timestamp,
            'age' => $age,
        ];
    }

    /**
     * Verifies a raw-body HMAC signature header (e.g. GitHub `sha256=<hex>`, Shopify base64).
     *
     * Accepts only SHA-2 family algorithms (`sha256`, `sha384`, `sha512`) and compares
     * in constant time across one or more secrets.
     *
     * @param  string  $payload  Exact raw HTTP request body bytes.
     * @param  string  $signatureHeader  Header value (e.g. `sha256=abcdef...` or raw base64).
     * @param  string|list<string>  $secrets  Signing secret or list of accepted secrets.
     * @param  string  $algorithm  Hash algorithm: `sha256`, `sha384`, or `sha512`.
     * @param  string|null  $prefix  Expected prefix to strip before comparison (default `sha256=`; `null` for none).
     * @param  string  $encoding  Digest encoding: `hex` or `base64`.
     *
     * @throws InvalidArgumentException On invalid secret(s), unsupported algorithm, or unsupported encoding.
     * @throws UnexpectedValueException If the prefix is missing or the signature does not match.
     */
    public static function verifyHmac(
        string $payload,
        string $signatureHeader,
        string|array $secrets,
        string $algorithm = 'sha256',
        ?string $prefix = 'sha256=',
        string $encoding = 'hex'
    ): void {
        $resolvedSecrets = self::resolveSecrets('verifyHmac', $secrets);

        if (! in_array($algorithm, self::ALLOWED_ALGORITHMS, true)) {
            throw new InvalidArgumentException(
                'Webhook::verifyHmac(): unsupported algorithm; allowed: '.implode(', ', self::ALLOWED_ALGORITHMS).'.'
            );
        }

        if ($encoding !== 'hex' && $encoding !== 'base64') {
            throw new InvalidArgumentException(
                'Webhook::verifyHmac(): unsupported encoding; allowed: hex, base64.'
            );
        }

        $candidate = $signatureHeader;

        if ($prefix !== null && $prefix !== '') {
            if (! str_starts_with($candidate, $prefix)) {
                throw new UnexpectedValueException('Webhook::verifyHmac(): missing expected signature prefix.');
            }

            $candidate = substr($candidate, strlen($prefix));
        }

        if ($candidate === '') {
            throw new UnexpectedValueException('Webhook::verifyHmac(): empty signature value.');
        }

        if ($encoding === 'hex') {
            $candidate = strtolower($candidate);
        }

        $matched = false;

        foreach ($resolvedSecrets as $secret) {
            $expected = $encoding === 'base64'
                ? base64_encode(hash_hmac($algorithm, $payload, $secret, true))
                : hash_hmac($algorithm, $payload, $secret);

            if (hash_equals($expected, $candidate)) {
                $matched = true;
            }
        }

        if (! $matched) {
            throw new UnexpectedValueException('Webhook::verifyHmac(): invalid webhook HMAC signature.');
        }
    }

    /**
     * Non-throwing boolean check around `verifyHmac()`.
     *
     * @param  string|list<string>  $secrets
     *
     * @throws InvalidArgumentException On invalid secret(s), unsupported algorithm, or unsupported encoding.
     */
    public static function isValidHmac(
        string $payload,
        string $signatureHeader,
        string|array $secrets,
        string $algorithm = 'sha256',
        ?string $prefix = 'sha256=',
        string $encoding = 'hex'
    ): bool {
        try {
            self::verifyHmac($payload, $signatureHeader, $secrets, $algorithm, $prefix, $encoding);

            return true;
        } catch (UnexpectedValueException) {
            return false;
        }
    }

    /**
     * Builds the canonical signed payload string for `sign()` and `verify()`.
     */
    private static function buildSignedContent(string $payload, int $timestamp, ?string $id): string
    {
        if ($id !== null) {
            return $id.'.'.$timestamp.'.'.$payload;
        }

        return $timestamp.'.'.$payload;
    }

    /**
     * Parses a `t=<ts>,v1=<hex>` (or `id=<id>,t=<ts>,v1=<hex>`) signature header strictly.
     *
     * @return array{timestamp: int, id: ?string, signatures: non-empty-list<non-empty-string>}
     *
     * @throws UnexpectedValueException On malformed header or missing `t` / `v1`.
     */
    private static function parseSignatureHeader(string $header): array
    {
        if (trim($header) === '') {
            throw new UnexpectedValueException('Webhook::verify(): empty signature header.');
        }

        $timestamp = null;
        $id = null;
        $signatures = [];

        foreach (explode(',', $header) as $segment) {
            $segment = trim($segment);
            $eqPos = strpos($segment, '=');

            if ($eqPos === false || $eqPos === 0 || $eqPos === strlen($segment) - 1) {
                throw new UnexpectedValueException('Webhook::verify(): malformed signature header.');
            }

            $key = substr($segment, 0, $eqPos);
            $value = substr($segment, $eqPos + 1);

            if ($key === 't') {
                if ($timestamp !== null || preg_match(self::TIMESTAMP_PATTERN, $value) !== 1) {
                    throw new UnexpectedValueException('Webhook::verify(): invalid or duplicate timestamp in signature header.');
                }

                $timestamp = (int) $value;
            } elseif ($key === 'id') {
                if ($id !== null || preg_match(self::ID_PATTERN, $value) !== 1) {
                    throw new UnexpectedValueException('Webhook::verify(): invalid or duplicate event ID in signature header.');
                }

                $id = $value;
            } elseif ($key === 'v1') {
                if (count($signatures) >= self::MAX_SIGNATURES_PER_HEADER) {
                    throw new UnexpectedValueException('Webhook::verify(): too many signatures in header.');
                }

                if ($value === '' || preg_match(self::HEX_SHA256_PATTERN, $value) !== 1) {
                    throw new UnexpectedValueException('Webhook::verify(): malformed v1 signature digest.');
                }

                $signatures[] = strtolower($value);
            }
        }

        if ($timestamp === null || $signatures === []) {
            throw new UnexpectedValueException('Webhook::verify(): signature header must include t and at least one v1 signature.');
        }

        return [
            'timestamp' => $timestamp,
            'id' => $id,
            'signatures' => $signatures,
        ];
    }

    /**
     * Parses a Standard Webhooks `webhook-signature` header (`v1,<base64> [v1,<base64> ...]`).
     *
     * @return non-empty-list<non-empty-string>
     *
     * @throws UnexpectedValueException If no valid `v1` signatures are present.
     */
    private static function parseStandardSignatures(string $header): array
    {
        $trimmed = trim($header);

        if ($trimmed === '') {
            throw new UnexpectedValueException('Webhook::verifyStandard(): empty webhook-signature header.');
        }

        $signatures = [];
        $tokens = preg_split('/\s+/', $trimmed);

        if (! is_array($tokens)) {
            throw new UnexpectedValueException('Webhook::verifyStandard(): malformed webhook-signature header.');
        }

        foreach ($tokens as $token) {
            $commaPos = strpos($token, ',');

            if ($commaPos === false || $commaPos === 0 || $commaPos === strlen($token) - 1) {
                throw new UnexpectedValueException('Webhook::verifyStandard(): malformed webhook-signature entry.');
            }

            $version = substr($token, 0, $commaPos);
            $digest = substr($token, $commaPos + 1);

            if ($version === 'v1') {
                if (count($signatures) >= self::MAX_SIGNATURES_PER_HEADER) {
                    throw new UnexpectedValueException('Webhook::verifyStandard(): too many signatures in header.');
                }

                if ($digest === '') {
                    throw new UnexpectedValueException('Webhook::verifyStandard(): empty v1 signature digest.');
                }

                $signatures[] = $digest;
            }
        }

        if ($signatures === []) {
            throw new UnexpectedValueException('Webhook::verifyStandard(): no v1 signature found in webhook-signature header.');
        }

        return $signatures;
    }

    /**
     * Validates and normalizes one or more secrets for `sign()`, `verify()`, and `verifyHmac()`.
     *
     * @param  string|array<array-key, mixed>  $secrets
     * @return non-empty-list<non-empty-string>
     *
     * @throws InvalidArgumentException If no valid secrets are provided.
     */
    private static function resolveSecrets(string $method, string|array $secrets): array
    {
        $list = is_string($secrets) ? [$secrets] : $secrets;

        if ($list === []) {
            throw new InvalidArgumentException("Webhook::{$method}(): at least one signing secret is required.");
        }

        $resolved = [];

        foreach ($list as $secret) {
            if (! is_string($secret)) {
                throw new InvalidArgumentException("Webhook::{$method}(): every signing secret must be a string.");
            }

            if (str_starts_with($secret, 'base64:')) {
                $decoded = base64_decode(substr($secret, 7), true);

                if ($decoded === false || strlen($decoded) < self::MIN_SECRET_LENGTH) {
                    throw new InvalidArgumentException(
                        sprintf('Webhook::%s(): base64 secret must decode to at least %d bytes.', $method, self::MIN_SECRET_LENGTH)
                    );
                }

                $resolved[] = $decoded;
            } else {
                if (strlen($secret) < self::MIN_SECRET_LENGTH) {
                    throw new InvalidArgumentException(
                        sprintf('Webhook::%s(): signing secret must be at least %d bytes long.', $method, self::MIN_SECRET_LENGTH)
                    );
                }

                $resolved[] = $secret;
            }
        }

        return $resolved;
    }

    /**
     * Validates and decodes Standard Webhooks secrets (`whsec_<base64>` or `<base64>`).
     *
     * @param  string|array<array-key, mixed>  $secrets
     * @return non-empty-list<non-empty-string>
     *
     * @throws InvalidArgumentException If any secret is not valid base64 of at least MIN_SECRET_LENGTH bytes.
     */
    private static function resolveStandardSecrets(string|array $secrets): array
    {
        $list = is_string($secrets) ? [$secrets] : $secrets;

        if ($list === []) {
            throw new InvalidArgumentException('Webhook::verifyStandard(): at least one signing secret is required.');
        }

        $resolved = [];

        foreach ($list as $secret) {
            if (! is_string($secret)) {
                throw new InvalidArgumentException('Webhook::verifyStandard(): every signing secret must be a string.');
            }

            $encoded = str_starts_with($secret, 'whsec_') ? substr($secret, 6) : $secret;
            $decoded = base64_decode($encoded, true);

            if ($decoded === false || strlen($decoded) < self::MIN_SECRET_LENGTH) {
                throw new InvalidArgumentException(
                    sprintf('Webhook::verifyStandard(): secret must be valid base64 of at least %d bytes.', self::MIN_SECRET_LENGTH)
                );
            }

            $resolved[] = $decoded;
        }

        return $resolved;
    }

    /**
     * @throws InvalidArgumentException If `$tolerance` is not positive.
     */
    private static function assertTolerance(string $method, int $tolerance): void
    {
        if ($tolerance <= 0) {
            throw new InvalidArgumentException("Webhook::{$method}(): tolerance must be greater than 0 seconds.");
        }
    }

    /**
     * @throws InvalidArgumentException If `$id` contains unsafe characters or is empty.
     */
    private static function assertEventId(string $method, string $id): void
    {
        if (preg_match(self::ID_PATTERN, $id) !== 1) {
            throw new InvalidArgumentException(
                "Webhook::{$method}(): event ID must be 1–128 characters matching [A-Za-z0-9._:-]."
            );
        }
    }
}
