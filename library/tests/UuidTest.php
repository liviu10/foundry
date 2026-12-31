<?php

declare(strict_types=1);

namespace Foundry\Tests;

use DateTimeImmutable;
use DateTimeZone;
use Foundry\Uuid;
use InvalidArgumentException;
use Iterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class UuidTest extends TestCase
{
    public function test_v4_format_version_variant_and_uniqueness(): void
    {
        $seen = [];

        for ($i = 0; $i < 100; $i++) {
            $uuid = Uuid::v4();

            $this->assertSame(36, strlen($uuid));
            $this->assertSame(strtolower($uuid), $uuid);
            $this->assertMatchesRegularExpression(
                '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/',
                $uuid
            );
            $this->assertTrue(Uuid::isValid($uuid));
            $this->assertTrue(Uuid::isValid($uuid, 4));
            $this->assertFalse(Uuid::isValid($uuid, 7));
            $this->assertSame(4, Uuid::version($uuid));

            $seen[$uuid] = true;
        }

        $this->assertCount(100, $seen);
    }

    public function test_v7_format_version_variant_and_strict_monotonicity(): void
    {
        $previous = null;
        $seen = [];

        for ($i = 0; $i < 500; $i++) {
            $uuid = Uuid::v7();

            $this->assertSame(36, strlen($uuid));
            $this->assertSame(strtolower($uuid), $uuid);
            $this->assertMatchesRegularExpression(
                '/\A[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/',
                $uuid
            );
            $this->assertTrue(Uuid::isValid($uuid));
            $this->assertTrue(Uuid::isValid($uuid, 7));
            $this->assertFalse(Uuid::isValid($uuid, 4));
            $this->assertSame(7, Uuid::version($uuid));

            if ($previous !== null) {
                $this->assertLessThan(0, strcmp($previous, $uuid), 'UUID v7 must be strictly monotonic.');
            }

            $previous = $uuid;
            $seen[$uuid] = true;
        }

        $this->assertCount(500, $seen);
    }

    public function test_v7_with_explicit_timestamp_round_trips_milliseconds(): void
    {
        $at = new DateTimeImmutable('2026-12-31 10:15:30.789', new DateTimeZone('Europe/Bucharest'));
        $uuid = Uuid::v7($at);

        $this->assertTrue(Uuid::isValid($uuid, 7));

        $extracted = Uuid::timestamp($uuid);
        $this->assertSame('UTC', $extracted->getTimezone()->getName());
        $this->assertSame(
            $at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z'),
            $extracted->format('Y-m-d\TH:i:s.v\Z')
        );
    }

    public function test_v7_accepts_epoch_zero_and_max_48bit_timestamp(): void
    {
        $epoch = new DateTimeImmutable('1970-01-01 00:00:00.000', new DateTimeZone('UTC'));
        $epochUuid = Uuid::v7($epoch);
        $this->assertStringStartsWith('00000000-0000-7', $epochUuid);
        $this->assertSame('1970-01-01T00:00:00.000Z', Uuid::timestamp($epochUuid)->format('Y-m-d\TH:i:s.v\Z'));

        // 0xFFFFFFFFFFFF ms = 281474976710.655 seconds = 10889-08-02T05:31:50.655Z
        $max = DateTimeImmutable::createFromFormat('U.v', '281474976710.655', new DateTimeZone('UTC'));
        $this->assertInstanceOf(DateTimeImmutable::class, $max);
        $maxUuid = Uuid::v7($max);
        $this->assertStringStartsWith('ffffffff-ffff-7', $maxUuid);
        $this->assertSame('281474976710.655', Uuid::timestamp($maxUuid)->format('U.v'));
    }

    public function test_v7_explicit_future_timestamp_does_not_affect_wall_clock_monotonic_state(): void
    {
        $future = new DateTimeImmutable('2099-01-01 00:00:00.000', new DateTimeZone('UTC'));
        $futureUuid = Uuid::v7($future);
        $this->assertSame('2099', Uuid::timestamp($futureUuid)->format('Y'));

        $nowUuid = Uuid::v7();
        $nowYear = (int) (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y');
        $extractedYear = (int) Uuid::timestamp($nowUuid)->format('Y');

        $this->assertLessThanOrEqual($nowYear + 1, $extractedYear);
    }

    public function test_v7_rejects_negative_timestamp(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('1970-01-01');

        Uuid::v7(new DateTimeImmutable('1969-12-31 23:59:59.999', new DateTimeZone('UTC')));
    }

    public function test_v7_rejects_overflow_timestamp(): void
    {
        $overflow = DateTimeImmutable::createFromFormat('U.v', '281474976710.656', new DateTimeZone('UTC'));
        $this->assertInstanceOf(DateTimeImmutable::class, $overflow);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('48-bit');

        Uuid::v7($overflow);
    }

    public function test_nil_and_max_constants(): void
    {
        $this->assertTrue(Uuid::isValid(Uuid::NIL));
        $this->assertTrue(Uuid::isValid(Uuid::MAX));
        $this->assertTrue(Uuid::isValid(strtoupper(Uuid::MAX)));

        $this->assertFalse(Uuid::isValid(Uuid::NIL, 4));
        $this->assertFalse(Uuid::isValid(Uuid::NIL, 7));
        $this->assertFalse(Uuid::isValid(Uuid::MAX, 4));
        $this->assertFalse(Uuid::isValid(Uuid::MAX, 7));

        $this->assertNull(Uuid::version(Uuid::NIL));
        $this->assertNull(Uuid::version(Uuid::MAX));
    }

    /**
     * @return Iterator<string, array{mixed, int|null, bool}>
     */
    public static function provideValidationCases(): Iterator
    {
        yield 'valid v4 lowercase' => ['550e8400-e29b-41d4-a716-446655440000', null, true];
        yield 'valid v4 uppercase' => ['550E8400-E29B-41D4-A716-446655440000', 4, true];
        yield 'valid v7' => ['018f4b2c-1234-7abc-8def-0123456789ab', 7, true];
        yield 'valid v1' => ['6ba7b810-9dad-11d1-80b4-00c04fd430c8', 1, true];
        yield 'valid v8' => ['320c3d4d-cc00-875b-8ec9-32d5f69181c0', 8, true];
        yield 'nil without version' => [Uuid::NIL, null, true];
        yield 'max without version' => [Uuid::MAX, null, true];
        yield 'version mismatch' => ['550e8400-e29b-41d4-a716-446655440000', 7, false];
        yield 'null input' => [null, null, false];
        yield 'integer input' => [123456, null, false];
        yield 'array input' => [['550e8400-e29b-41d4-a716-446655440000'], null, false];
        yield 'empty string' => ['', null, false];
        yield 'leading space' => [' 550e8400-e29b-41d4-a716-446655440000', null, false];
        yield 'trailing newline' => ["550e8400-e29b-41d4-a716-446655440000\n", null, false];
        yield 'braces not allowed' => ['{550e8400-e29b-41d4-a716-446655440000}', null, false];
        yield 'missing hyphens' => ['550e8400e29b41d4a716446655440000', null, false];
        yield 'non-hex char' => ['550e8400-e29b-41d4-a716-44665544000g', null, false];
        yield 'invalid version 0' => ['550e8400-e29b-01d4-a716-446655440000', null, false];
        yield 'invalid version 9' => ['550e8400-e29b-91d4-a716-446655440000', null, false];
        yield 'invalid variant 0 (NCS)' => ['550e8400-e29b-41d4-0716-446655440000', null, false];
        yield 'invalid variant c (Microsoft)' => ['550e8400-e29b-41d4-c716-446655440000', null, false];
        yield 'invalid variant f (future)' => ['550e8400-e29b-41d4-f716-446655440000', null, false];
    }

    #[DataProvider('provideValidationCases')]
    public function test_is_valid(mixed $value, ?int $version, bool $expected): void
    {
        $this->assertSame($expected, Uuid::isValid($value, $version));
    }

    public function test_is_valid_rejects_out_of_range_version_filter(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Uuid::isValid(Uuid::v4(), 9);
    }

    public function test_is_valid_rejects_zero_version_filter(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Uuid::isValid(Uuid::v4(), 0);
    }

    public function test_normalize_lowercases_valid_uuid(): void
    {
        $upper = '550E8400-E29B-41D4-A716-446655440000';
        $this->assertSame('550e8400-e29b-41d4-a716-446655440000', Uuid::normalize($upper));
    }

    public function test_normalize_throws_without_leaking_raw_input(): void
    {
        $secret = 'SECRET-USER-TOKEN-999999';

        try {
            Uuid::normalize($secret);
            $this->fail('Expected UnexpectedValueException was not thrown.');
        } catch (UnexpectedValueException $e) {
            $this->assertStringNotContainsString($secret, $e->getMessage());
            $this->assertStringContainsString('length 24', $e->getMessage());
        }
    }

    public function test_version_throws_on_invalid_uuid(): void
    {
        $this->expectException(UnexpectedValueException::class);

        Uuid::version('not-a-uuid');
    }

    public function test_timestamp_rejects_v4_and_nil(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('UUID v7');

        Uuid::timestamp(Uuid::v4());
    }

    public function test_timestamp_rejects_nil(): void
    {
        $this->expectException(UnexpectedValueException::class);

        Uuid::timestamp(Uuid::NIL);
    }

    public function test_to_bytes_and_from_bytes_round_trip(): void
    {
        $cases = [
            Uuid::v4(),
            Uuid::v7(),
            Uuid::NIL,
            Uuid::MAX,
            '550E8400-E29B-41D4-A716-446655440000',
        ];

        foreach ($cases as $uuid) {
            $bytes = Uuid::toBytes($uuid);
            $this->assertSame(16, strlen($bytes));
            $this->assertSame(strtolower($uuid), Uuid::fromBytes($bytes));
        }
    }

    public function test_to_bytes_rejects_invalid_uuid(): void
    {
        $this->expectException(UnexpectedValueException::class);

        Uuid::toBytes('invalid');
    }

    public function test_from_bytes_rejects_wrong_length(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('expected exactly 16 bytes, got 15');

        Uuid::fromBytes(str_repeat("\x00", 15));
    }

    public function test_from_bytes_rejects_non_rfc9562_bytes(): void
    {
        // Version nibble 0, non-zero payload -> not NIL and not a valid version 1-8 UUID.
        $invalidBytes = hex2bin('550e8400e29b01d4a716446655440000');
        $this->assertIsString($invalidBytes);

        $this->expectException(UnexpectedValueException::class);

        Uuid::fromBytes($invalidBytes);
    }

    public function test_equals_is_case_insensitive_and_strict(): void
    {
        $uuid = Uuid::v7();

        $this->assertTrue(Uuid::equals($uuid, strtoupper($uuid)));
        $this->assertFalse(Uuid::equals($uuid, Uuid::v7()));
        $this->assertTrue(Uuid::equals(Uuid::NIL, strtoupper(Uuid::NIL)));
    }

    public function test_equals_rejects_invalid_uuid(): void
    {
        $this->expectException(UnexpectedValueException::class);

        Uuid::equals(Uuid::v4(), 'invalid-uuid');
    }
}
