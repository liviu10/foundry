<?php

declare(strict_types=1);

namespace Foundry;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use UnexpectedValueException;

/**
 * RFC 9562 UUID v4 and time-ordered, monotonic UUID v7 utility.
 *
 * Generates cryptographically secure random UUIDs (v4) and millisecond-ordered,
 * process-monotonic UUIDs (v7) suitable for database primary keys, distributed
 * correlation IDs, and API resources. Supports strict RFC 9562 validation,
 * canonical lowercase normalization, v7 timestamp extraction, 16-byte binary
 * conversion (e.g. BINARY(16)), and constant-time equality comparison.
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
final class Uuid
{
    /** RFC 9562 Nil UUID (all bits set to 0). */
    public const string NIL = '00000000-0000-0000-0000-000000000000';

    /** RFC 9562 Max UUID (all bits set to 1). */
    public const string MAX = 'ffffffff-ffff-ffff-ffff-ffffffffffff';

    /** Maximum 48-bit Unix timestamp in milliseconds representable by UUID v7 (year 10889). */
    private const int MAX_TIMESTAMP_MS = 0xFFFF_FFFF_FFFF;

    /** Whole seconds portion of MAX_TIMESTAMP_MS. */
    private const int MAX_TIMESTAMP_SEC = 281_474_976_710;

    /** Maximum 12-bit value for the UUID v7 rand_a field. */
    private const int MAX_RAND_A = 0x0FFF;

    /**
     * Upper bound when seeding the monotonic 12-bit counter on a new millisecond.
     * Keeping the top bit clear guarantees at least 2,048 strictly monotonic IDs
     * per millisecond before advancing the millisecond counter (RFC 9562 Section 6.2).
     */
    private const int COUNTER_SEED_MAX = 0x07FF;

    /** Canonical RFC 9562 pattern for versions 1 through 8 with variant 10xx. */
    private const string CANONICAL_PATTERN = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    /** Last millisecond used by wall-clock v7() generation. */
    private static int $lastV7Ms = -1;

    /** Last 12-bit monotonic counter used within $lastV7Ms. */
    private static int $lastV7Counter = 0;

    private function __construct() {}

    /**
     * Generates a cryptographically secure RFC 9562 UUID v4 (random).
     *
     * Sets 122 bits of CSPRNG entropy, version nibble `4`, and RFC 9562 variant `10xx`.
     *
     * @return non-empty-string Canonical lowercase UUID v4 string (36 characters).
     */
    public static function v4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

        return self::formatBytes($bytes);
    }

    /**
     * Generates a time-ordered RFC 9562 UUID v7 (Unix Epoch milliseconds + random).
     *
     * When `$at` is omitted, uses the current wall-clock Unix time in milliseconds
     * and applies a process-wide 12-bit monotonic counter in `rand_a` (RFC 9562
     * Section 6.2) so rapid calls within the same millisecond or slight backward
     * clock adjustments remain strictly lexicographically sortable.
     *
     * When `$at` is provided, encodes that exact timestamp (millisecond precision)
     * with 12 random bits in `rand_a` without altering the process monotonic state.
     *
     * @param  DateTimeInterface|null  $at  Optional explicit timestamp (1970-01-01T00:00:00.000Z to 10889-08-02T05:31:50.655Z).
     * @return non-empty-string Canonical lowercase UUID v7 string (36 characters).
     *
     * @throws InvalidArgumentException If `$at` falls outside the 48-bit unsigned millisecond range.
     */
    public static function v7(?DateTimeInterface $at = null): string
    {
        if ($at instanceof DateTimeInterface) {
            $unixMs = self::dateTimeToUnixMs($at);
            $randA = random_int(0, self::MAX_RAND_A);
        } else {
            $unixMs = self::currentUnixMs();

            if ($unixMs > self::$lastV7Ms) {
                $randA = random_int(0, self::COUNTER_SEED_MAX);
            } else {
                $unixMs = self::$lastV7Ms;
                $randA = self::$lastV7Counter + 1;

                if ($randA > self::MAX_RAND_A) {
                    if ($unixMs >= self::MAX_TIMESTAMP_MS) {
                        throw new InvalidArgumentException(
                            'Uuid::v7(): timestamp exceeds the 48-bit UUID v7 millisecond range.'
                        );
                    }

                    $unixMs++;
                    $randA = random_int(0, self::COUNTER_SEED_MAX);
                }
            }

            self::$lastV7Ms = $unixMs;
            self::$lastV7Counter = $randA;
        }

        $randB = random_bytes(8);

        $bytes = pack('nN', ($unixMs >> 32) & 0xFFFF, $unixMs & 0xFFFF_FFFF)
            .pack('n', 0x7000 | ($randA & self::MAX_RAND_A))
            .chr((ord($randB[0]) & 0x3F) | 0x80)
            .substr($randB, 1, 7);

        return self::formatBytes($bytes);
    }

    /**
     * Checks whether a value is a valid canonical RFC 9562 UUID string.
     *
     * Validation is strict (36 hyphenated ASCII hex characters, case-insensitive,
     * no surrounding whitespace or braces). When `$version` is `null`, accepts
     * versions 1–8 with the RFC 9562 variant (`8`, `9`, `a`, `b`) as well as the
     * sentinel `NIL` and `MAX` UUIDs. When `$version` is specified (`1..8`),
     * requires an exact version match and rejects `NIL` and `MAX`.
     *
     * @param  mixed  $value  Value to validate.
     * @param  int|null  $version  Optional required UUID version (1–8).
     * @return bool True if `$value` is a valid UUID matching the constraint.
     *
     * @throws InvalidArgumentException If `$version` is outside 1–8.
     */
    public static function isValid(mixed $value, ?int $version = null): bool
    {
        if ($version !== null && ($version < 1 || $version > 8)) {
            throw new InvalidArgumentException(
                sprintf('Uuid::isValid(): version must be between 1 and 8, got %d.', $version)
            );
        }

        if (! is_string($value) || strlen($value) !== 36) {
            return false;
        }

        $lower = strtolower($value);

        if ($version === null) {
            if ($lower === self::NIL || $lower === self::MAX) {
                return true;
            }

            return preg_match(self::CANONICAL_PATTERN, $lower) === 1;
        }

        if (preg_match(self::CANONICAL_PATTERN, $lower) !== 1) {
            return false;
        }

        return (int) $lower[14] === $version;
    }

    /**
     * Validates a UUID string and returns its canonical lowercase representation.
     *
     * @param  string  $uuid  UUID string (uppercase or lowercase).
     * @return non-empty-string Canonical lowercase UUID string.
     *
     * @throws UnexpectedValueException If `$uuid` is not a valid RFC 9562 UUID.
     */
    public static function normalize(string $uuid): string
    {
        return self::assertValid($uuid, 'normalize');
    }

    /**
     * Extracts the RFC 9562 version number (1–8) from a valid UUID string.
     *
     * Returns `null` for the sentinel `NIL` and `MAX` UUIDs.
     *
     * @param  string  $uuid  Valid UUID string.
     * @return int|null Version 1–8, or `null` for `NIL` / `MAX`.
     *
     * @throws UnexpectedValueException If `$uuid` is not a valid RFC 9562 UUID.
     */
    public static function version(string $uuid): ?int
    {
        $lower = self::assertValid($uuid, 'version');

        if ($lower === self::NIL || $lower === self::MAX) {
            return null;
        }

        return (int) $lower[14];
    }

    /**
     * Extracts the UTC timestamp (millisecond precision) encoded in a UUID v7.
     *
     * @param  string  $uuid  Valid UUID v7 string.
     * @return DateTimeImmutable UTC timestamp with millisecond precision.
     *
     * @throws UnexpectedValueException If `$uuid` is invalid or not version 7.
     */
    public static function timestamp(string $uuid): DateTimeImmutable
    {
        $lower = self::assertValid($uuid, 'timestamp');

        if ($lower === self::NIL || $lower === self::MAX || (int) $lower[14] !== 7) {
            throw new UnexpectedValueException(
                'Uuid::timestamp(): expected a UUID v7.'
            );
        }

        $hex48 = substr($lower, 0, 8).substr($lower, 9, 4);
        $unixMs = intval($hex48, 16);

        $seconds = intdiv($unixMs, 1000);
        $milliseconds = $unixMs % 1000;
        $utc = new DateTimeZone('UTC');

        $dateTime = DateTimeImmutable::createFromFormat(
            'U.v',
            sprintf('%d.%03d', $seconds, $milliseconds),
            $utc
        );

        if ($dateTime === false) {
            throw new UnexpectedValueException(
                'Uuid::timestamp(): failed to decode UUID v7 timestamp.'
            );
        }

        return $dateTime->setTimezone($utc);
    }

    /**
     * Converts a valid canonical UUID string to its compact 16-byte binary form.
     *
     * Useful for storing UUIDs in `BINARY(16)` database columns.
     *
     * @param  string  $uuid  Valid UUID string.
     * @return non-empty-string Raw 16-byte binary representation.
     *
     * @throws UnexpectedValueException If `$uuid` is not a valid RFC 9562 UUID.
     */
    public static function toBytes(string $uuid): string
    {
        $lower = self::assertValid($uuid, 'toBytes');
        $hex = str_replace('-', '', $lower);
        $bytes = hex2bin($hex);

        if ($bytes === false || $bytes === '') {
            throw new UnexpectedValueException(
                'Uuid::toBytes(): failed to encode UUID as 16-byte binary.'
            );
        }

        return $bytes;
    }

    /**
     * Converts a 16-byte binary UUID back to its canonical lowercase string form.
     *
     * Validates that the decoded bytes represent a valid RFC 9562 UUID (versions 1–8
     * with RFC 9562 variant, or `NIL` / `MAX`).
     *
     * @param  string  $bytes  Raw 16-byte binary UUID.
     * @return non-empty-string Canonical lowercase UUID string (36 characters).
     *
     * @throws InvalidArgumentException If `$bytes` is not exactly 16 bytes long.
     * @throws UnexpectedValueException If the decoded bytes are not a valid RFC 9562 UUID.
     */
    public static function fromBytes(string $bytes): string
    {
        $length = strlen($bytes);

        if ($length !== 16) {
            throw new InvalidArgumentException(
                sprintf('Uuid::fromBytes(): expected exactly 16 bytes, got %d.', $length)
            );
        }

        $uuid = self::formatBytes($bytes);

        if (! self::isValid($uuid)) {
            throw new UnexpectedValueException(
                'Uuid::fromBytes(): binary payload is not a valid RFC 9562 UUID.'
            );
        }

        return $uuid;
    }

    /**
     * Compares two valid UUID strings for case-insensitive equality in constant time.
     *
     * @param  string  $a  First UUID string.
     * @param  string  $b  Second UUID string.
     * @return bool True if both strings represent the same UUID.
     *
     * @throws UnexpectedValueException If either string is not a valid RFC 9562 UUID.
     */
    public static function equals(string $a, string $b): bool
    {
        $normA = self::assertValid($a, 'equals');
        $normB = self::assertValid($b, 'equals');

        return hash_equals($normA, $normB);
    }

    /**
     * Validates a UUID string and returns its canonical lowercase value without echoing raw input in errors.
     *
     * @return non-empty-string
     *
     * @throws UnexpectedValueException If `$uuid` is invalid.
     */
    private static function assertValid(string $uuid, string $method): string
    {
        if ($uuid === '' || ! self::isValid($uuid)) {
            throw new UnexpectedValueException(
                sprintf('Uuid::%s(): invalid RFC 9562 UUID string (length %d).', $method, strlen($uuid))
            );
        }

        return strtolower($uuid);
    }

    /**
     * Formats 16 raw bytes into a canonical lowercase 8-4-4-4-12 UUID string.
     *
     * @return non-empty-string
     */
    private static function formatBytes(string $bytes): string
    {
        $hex = bin2hex($bytes);

        return substr($hex, 0, 8)
            .'-'.substr($hex, 8, 4)
            .'-'.substr($hex, 12, 4)
            .'-'.substr($hex, 16, 4)
            .'-'.substr($hex, 20, 12);
    }

    /**
     * Returns the current wall-clock Unix timestamp in milliseconds without float rounding.
     */
    private static function currentUnixMs(): int
    {
        $parts = explode(' ', microtime(false));
        $seconds = (int) $parts[1];
        $milliseconds = (int) substr($parts[0], 2, 3);

        return ($seconds * 1000) + $milliseconds;
    }

    /**
     * Converts a DateTimeInterface to an unsigned 48-bit Unix millisecond timestamp.
     *
     * @throws InvalidArgumentException If the timestamp is negative or exceeds 48 bits.
     */
    private static function dateTimeToUnixMs(DateTimeInterface $at): int
    {
        $secStr = $at->format('U');

        if ($secStr[0] === '-') {
            throw new InvalidArgumentException(
                'Uuid::v7(): timestamp must be on or after 1970-01-01T00:00:00.000Z.'
            );
        }

        $seconds = (int) $secStr;

        if ((string) $seconds !== $secStr || $seconds > self::MAX_TIMESTAMP_SEC) {
            throw new InvalidArgumentException(
                'Uuid::v7(): timestamp exceeds the 48-bit UUID v7 millisecond range.'
            );
        }

        $milliseconds = (int) $at->format('v');
        $unixMs = ($seconds * 1000) + $milliseconds;

        if ($unixMs > self::MAX_TIMESTAMP_MS) {
            throw new InvalidArgumentException(
                'Uuid::v7(): timestamp exceeds the 48-bit UUID v7 millisecond range.'
            );
        }

        return $unixMs;
    }
}
