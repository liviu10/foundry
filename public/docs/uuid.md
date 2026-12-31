# Uuid

> RFC 9562 UUID v4 and time-ordered, monotonic UUID v7 generation, strict validation, timestamp extraction, and 16-byte binary conversion.

Canonical: https://foundry.insightdevhub.ro/docs/uuid/  
Namespace: `Foundry\Uuid` · File: `Uuid.php` · Version 1.0 · PHP 8.3+

RFC 9562 UUID v4 and time-ordered, monotonic UUID v7 utility.

Generates cryptographically secure random UUIDs (v4) and millisecond-ordered, process-monotonic UUIDs (v7) suitable for database primary keys, distributed correlation IDs, and API resources. Supports strict RFC 9562 validation, canonical lowercase normalization, v7 timestamp extraction, 16-byte binary conversion (e.g. BINARY(16)), and constant-time equality comparison.

Zero external dependencies — pure PHP 8.3+.

## Installation

```php
require_once __DIR__.'/lib/Utilities/Uuid.php';

use Foundry\Uuid;
```

## Constants

| Constant | Type | Value | Description |
| --- | --- | --- | --- |
| `NIL` | `string` | `'00000000-0000-0000-0000-000000000000'` | RFC 9562 Nil UUID (all bits set to 0). |
| `MAX` | `string` | `'ffffffff-ffff-ffff-ffff-ffffffffffff'` | RFC 9562 Max UUID (all bits set to 1). |

## Methods

### v4()

```php
public static function v4(): string
```

Generates a cryptographically secure RFC 9562 UUID v4 (random).

Sets 122 bits of CSPRNG entropy, version nibble `4`, and RFC 9562 variant `10xx`.

Returns `non-empty-string`: Canonical lowercase UUID v4 string (36 characters).

### v7()

```php
public static function v7(?DateTimeInterface $at = null): string
```

Generates a time-ordered RFC 9562 UUID v7 (Unix Epoch milliseconds + random).

When `$at` is omitted, uses the current wall-clock Unix time in milliseconds and applies a process-wide 12-bit monotonic counter in `rand_a` (RFC 9562 Section 6.2) so rapid calls within the same millisecond or slight backward clock adjustments remain strictly lexicographically sortable.

When `$at` is provided, encodes that exact timestamp (millisecond precision) with 12 random bits in `rand_a` without altering the process monotonic state.

Parameters:
- `$at` (`DateTimeInterface|null`, default `null`): Optional explicit timestamp (1970-01-01T00:00:00.000Z to 10889-08-02T05:31:50.655Z).

Returns `non-empty-string`: Canonical lowercase UUID v7 string (36 characters).

Throws:
- `InvalidArgumentException`: If `$at` falls outside the 48-bit unsigned millisecond range.

### isValid()

```php
public static function isValid(mixed $value, ?int $version = null): bool
```

Checks whether a value is a valid canonical RFC 9562 UUID string.

Validation is strict (36 hyphenated ASCII hex characters, case-insensitive, no surrounding whitespace or braces). When `$version` is `null`, accepts versions 1–8 with the RFC 9562 variant (`8`, `9`, `a`, `b`) as well as the sentinel `NIL` and `MAX` UUIDs. When `$version` is specified (`1..8`), requires an exact version match and rejects `NIL` and `MAX`.

Parameters:
- `$value` (`mixed`, required): Value to validate.
- `$version` (`int|null`, default `null`): Optional required UUID version (1–8).

Returns `bool`: True if `$value` is a valid UUID matching the constraint.

Throws:
- `InvalidArgumentException`: If `$version` is outside 1–8.

### normalize()

```php
public static function normalize(string $uuid): string
```

Validates a UUID string and returns its canonical lowercase representation.

Parameters:
- `$uuid` (`string`, required): UUID string (uppercase or lowercase).

Returns `non-empty-string`: Canonical lowercase UUID string.

Throws:
- `UnexpectedValueException`: If `$uuid` is not a valid RFC 9562 UUID.

### version()

```php
public static function version(string $uuid): ?int
```

Extracts the RFC 9562 version number (1–8) from a valid UUID string.

Returns `null` for the sentinel `NIL` and `MAX` UUIDs.

Parameters:
- `$uuid` (`string`, required): Valid UUID string.

Returns `int|null`: Version 1–8, or `null` for `NIL` / `MAX`.

Throws:
- `UnexpectedValueException`: If `$uuid` is not a valid RFC 9562 UUID.

### timestamp()

```php
public static function timestamp(string $uuid): DateTimeImmutable
```

Extracts the UTC timestamp (millisecond precision) encoded in a UUID v7.

Parameters:
- `$uuid` (`string`, required): Valid UUID v7 string.

Returns `DateTimeImmutable`: UTC timestamp with millisecond precision.

Throws:
- `UnexpectedValueException`: If `$uuid` is invalid or not version 7.

### toBytes()

```php
public static function toBytes(string $uuid): string
```

Converts a valid canonical UUID string to its compact 16-byte binary form.

Useful for storing UUIDs in `BINARY(16)` database columns.

Parameters:
- `$uuid` (`string`, required): Valid UUID string.

Returns `non-empty-string`: Raw 16-byte binary representation.

Throws:
- `UnexpectedValueException`: If `$uuid` is not a valid RFC 9562 UUID.

### fromBytes()

```php
public static function fromBytes(string $bytes): string
```

Converts a 16-byte binary UUID back to its canonical lowercase string form.

Validates that the decoded bytes represent a valid RFC 9562 UUID (versions 1–8 with RFC 9562 variant, or `NIL` / `MAX`).

Parameters:
- `$bytes` (`string`, required): Raw 16-byte binary UUID.

Returns `non-empty-string`: Canonical lowercase UUID string (36 characters).

Throws:
- `InvalidArgumentException`: If `$bytes` is not exactly 16 bytes long.
- `UnexpectedValueException`: If the decoded bytes are not a valid RFC 9562 UUID.

### equals()

```php
public static function equals(string $a, string $b): bool
```

Compares two valid UUID strings for case-insensitive equality in constant time.

Parameters:
- `$a` (`string`, required): First UUID string.
- `$b` (`string`, required): Second UUID string.

Returns `bool`: True if both strings represent the same UUID.

Throws:
- `UnexpectedValueException`: If either string is not a valid RFC 9562 UUID.

