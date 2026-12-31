<?php

declare(strict_types=1);

namespace Foundry\Tests;

use Foundry\Webhook;
use InvalidArgumentException;
use Iterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class WebhookTest extends TestCase
{
    private const string SECRET_A = 'whsec_test_secret_alpha_0123456789abcdef';

    private const string SECRET_B = 'whsec_test_secret_beta__fedcba9876543210';

    public function test_generate_secret_format_and_uniqueness(): void
    {
        $s1 = Webhook::generateSecret();
        $s2 = Webhook::generateSecret();

        $this->assertStringStartsWith('whsec_', $s1);
        $this->assertNotSame($s1, $s2);

        $raw = base64_decode(substr($s1, 6), true);
        $this->assertIsString($raw);
        $this->assertSame(32, strlen($raw));
    }

    public function test_generate_secret_rejects_short_length(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Webhook::generateSecret(15);
    }

    public function test_sign_and_verify_round_trip_without_id(): void
    {
        $payload = '{"event":"invoice.paid","amount":1500}';
        $now = 1_750_000_000;

        $header = Webhook::sign($payload, self::SECRET_A, $now);

        $this->assertMatchesRegularExpression('/\At=1750000000,v1=[0-9a-f]{64}\z/', $header);

        $meta = Webhook::verify($payload, $header, self::SECRET_A, tolerance: 300, now: $now + 42);
        $this->assertSame($now, $meta['timestamp']);
        $this->assertNull($meta['id']);
        $this->assertSame(42, $meta['age']);
        $this->assertTrue(Webhook::isValid($payload, $header, self::SECRET_A, tolerance: 300, now: $now + 42));
    }

    public function test_sign_and_verify_with_event_id_binding(): void
    {
        $payload = '{"event":"order.shipped"}';
        $now = 1_750_000_000;
        $eventId = 'evt_0194b2c1-7abc-8def';

        $header = Webhook::sign($payload, self::SECRET_A, $now, $eventId);
        $this->assertStringStartsWith('id='.$eventId.',t=1750000000,v1=', $header);

        $meta = Webhook::verify($payload, $header, self::SECRET_A, now: $now, expectedId: $eventId);
        $this->assertSame($eventId, $meta['id']);

        $this->assertFalse(Webhook::isValid($payload, $header, self::SECRET_A, now: $now, expectedId: 'evt_other'));
    }

    public function test_prepare_encodes_json_once_and_verifies_via_verify_json(): void
    {
        $data = ['event' => 'payment.settled', 'url' => 'https://example.ro/cb', 'name' => 'Ștefan'];
        $now = 1_750_000_100;

        $prepared = Webhook::prepare($data, self::SECRET_A, id: 'evt_42', timestamp: $now);

        $this->assertSame('application/json', $prepared['headers']['Content-Type']);
        $this->assertSame('evt_42', $prepared['headers'][Webhook::DEFAULT_ID_HEADER]);
        $this->assertSame($prepared['signature'], $prepared['headers'][Webhook::DEFAULT_HEADER]);
        $this->assertStringContainsString('https://example.ro/cb', $prepared['body']);
        $this->assertStringContainsString('Ștefan', $prepared['body']);

        $verified = Webhook::verifyJson(
            $prepared['body'],
            $prepared['headers'][Webhook::DEFAULT_HEADER],
            self::SECRET_A,
            now: $now + 10,
            expectedId: $prepared['headers'][Webhook::DEFAULT_ID_HEADER]
        );

        $this->assertSame($data, $verified['payload']);
        $this->assertSame('evt_42', $verified['id']);
        $this->assertSame(10, $verified['age']);
    }

    public function test_secret_rotation_on_both_sender_and_receiver(): void
    {
        $payload = '{"rotated":true}';
        $now = 1_750_000_000;

        // Sender signs with both new and old secrets.
        $dualHeader = Webhook::sign($payload, [self::SECRET_B, self::SECRET_A], $now);
        $this->assertSame(2, substr_count($dualHeader, ',v1='));

        // Receiver with only old secret succeeds.
        $this->assertTrue(Webhook::isValid($payload, $dualHeader, self::SECRET_A, now: $now));
        // Receiver with only new secret succeeds.
        $this->assertTrue(Webhook::isValid($payload, $dualHeader, self::SECRET_B, now: $now));

        // Sender signs with old secret only; receiver accepts [new, old].
        $oldHeader = Webhook::sign($payload, self::SECRET_A, $now);
        $this->assertTrue(Webhook::isValid($payload, $oldHeader, [self::SECRET_B, self::SECRET_A], now: $now));
    }

    public function test_base64_prefixed_secret_round_trip(): void
    {
        $secret = 'base64:'.base64_encode(random_bytes(32));
        $payload = '{"ok":1}';
        $now = 1_750_000_000;

        $header = Webhook::sign($payload, $secret, $now);
        $this->assertTrue(Webhook::isValid($payload, $header, $secret, now: $now));
    }

    public function test_verify_compatible_with_stripe_extra_v0_and_uppercase_hex(): void
    {
        $payload = '{"id":"evt_stripe"}';
        $ts = 1_750_000_000;
        $sig = strtoupper(hash_hmac('sha256', $ts.'.'.$payload, self::SECRET_A));
        $stripeHeader = "t={$ts},v1={$sig},v0=deadbeef";

        $meta = Webhook::verify($payload, $stripeHeader, self::SECRET_A, now: $ts + 5);
        $this->assertSame($ts, $meta['timestamp']);
    }

    public function test_verify_rejects_tampered_payload(): void
    {
        $now = 1_750_000_000;
        $header = Webhook::sign('{"amount":100}', self::SECRET_A, $now);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('invalid webhook signature');

        Webhook::verify('{"amount":999999}', $header, self::SECRET_A, now: $now);
    }

    public function test_verify_rejects_expired_replay(): void
    {
        $now = 1_750_000_000;
        $header = Webhook::sign('{"event":"replay"}', self::SECRET_A, $now - 301);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('tolerance window');

        Webhook::verify('{"event":"replay"}', $header, self::SECRET_A, tolerance: 300, now: $now);
    }

    public function test_verify_rejects_far_future_timestamp(): void
    {
        $now = 1_750_000_000;
        $header = Webhook::sign('{"event":"future"}', self::SECRET_A, $now + 301);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('tolerance window');

        Webhook::verify('{"event":"future"}', $header, self::SECRET_A, tolerance: 300, now: $now);
    }

    public function test_verify_errors_never_leak_secret_or_payload(): void
    {
        $secret = 'SUPER_SECRET_WEBHOOK_KEY_999999';
        $payload = '{"cnp":"1900517420010","secret":"leaked"}';
        $now = 1_750_000_000;
        $header = Webhook::sign($payload, $secret, $now);

        try {
            Webhook::verify($payload.' ', $header, $secret, now: $now);
            $this->fail('Expected UnexpectedValueException was not thrown.');
        } catch (UnexpectedValueException $e) {
            $this->assertStringNotContainsString($secret, $e->getMessage());
            $this->assertStringNotContainsString('1900517420010', $e->getMessage());
        }
    }

    /**
     * @return Iterator<string, array{string}>
     */
    public static function provideMalformedHeaders(): Iterator
    {
        yield 'empty' => [''];
        yield 'whitespace only' => ['   '];
        yield 'missing equals' => ['invalid_header'];
        yield 'missing v1' => ['t=1750000000'];
        yield 'missing t' => ['v1='.str_repeat('a', 64)];
        yield 'zero timestamp' => ['t=0,v1='.str_repeat('a', 64)];
        yield 'non-numeric timestamp' => ['t=abc,v1='.str_repeat('a', 64)];
        yield 'duplicate timestamp' => ['t=1750000000,t=1750000000,v1='.str_repeat('a', 64)];
        yield 'short v1 hex' => ['t=1750000000,v1=abcd'];
        yield 'non-hex v1' => ['t=1750000000,v1='.str_repeat('g', 64)];
        yield 'invalid event id' => ['id=bad id!,t=1750000000,v1='.str_repeat('a', 64)];
        yield 'too many signatures' => ['t=1750000000'.str_repeat(',v1='.str_repeat('a', 64), 11)];
    }

    #[DataProvider('provideMalformedHeaders')]
    public function test_verify_rejects_malformed_headers(string $header): void
    {
        $this->assertFalse(Webhook::isValid('{}', $header, self::SECRET_A, now: 1_750_000_000));
    }

    public function test_verify_json_rejects_invalid_json_after_valid_signature(): void
    {
        $now = 1_750_000_000;
        $header = Webhook::sign('not-json', self::SECRET_A, $now);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('not valid JSON');

        Webhook::verifyJson('not-json', $header, self::SECRET_A, now: $now);
    }

    public function test_verify_json_rejects_scalar_json(): void
    {
        $now = 1_750_000_000;
        $header = Webhook::sign('"just-a-string"', self::SECRET_A, $now);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('JSON object or array');

        Webhook::verifyJson('"just-a-string"', $header, self::SECRET_A, now: $now);
    }

    public function test_verify_standard_webhooks_spec(): void
    {
        $secret = Webhook::generateSecret();
        $rawKey = base64_decode(substr($secret, 6), true);
        $this->assertIsString($rawKey);

        $id = 'msg_2KWPBgLlAfxdpx2AI54pPJ85f4W';
        $ts = '1750000000';
        $payload = '{"type":"invoice.created","data":{"id":42}}';

        $validSig = base64_encode(hash_hmac('sha256', "{$id}.{$ts}.{$payload}", $rawKey, true));
        $otherSig = base64_encode(random_bytes(32));
        $header = "v1,{$otherSig} v1,{$validSig}";

        $meta = Webhook::verifyStandard($payload, $id, $ts, $header, $secret, tolerance: 300, now: 1_750_000_050);

        $this->assertSame($id, $meta['id']);
        $this->assertSame(1_750_000_000, $meta['timestamp']);
        $this->assertSame(50, $meta['age']);
    }

    public function test_verify_standard_rejects_tampered_id_or_expired_timestamp(): void
    {
        $secret = Webhook::generateSecret();
        $rawKey = base64_decode(substr($secret, 6), true);
        $this->assertIsString($rawKey);

        $id = 'msg_123';
        $ts = '1750000000';
        $payload = '{"ok":true}';
        $sig = 'v1,'.base64_encode(hash_hmac('sha256', "{$id}.{$ts}.{$payload}", $rawKey, true));

        try {
            Webhook::verifyStandard($payload, 'msg_999', $ts, $sig, $secret, now: 1_750_000_000);
            $this->fail('Expected UnexpectedValueException for tampered ID.');
        } catch (UnexpectedValueException $e) {
            $this->assertStringContainsString('invalid webhook signature', $e->getMessage());
        }

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('tolerance window');

        Webhook::verifyStandard($payload, $id, $ts, $sig, $secret, tolerance: 60, now: 1_750_000_120);
    }

    public function test_verify_hmac_github_hex_and_shopify_base64(): void
    {
        $payload = '{"ref":"refs/heads/master"}';

        // GitHub style: X-Hub-Signature-256: sha256=<hex>
        $ghHeader = 'sha256='.hash_hmac('sha256', $payload, self::SECRET_A);
        $this->assertTrue(Webhook::isValidHmac($payload, $ghHeader, self::SECRET_A));
        $this->assertTrue(Webhook::isValidHmac($payload, strtoupper($ghHeader), self::SECRET_A, prefix: 'SHA256='));
        $this->assertFalse(Webhook::isValidHmac($payload.'x', $ghHeader, self::SECRET_A));
        $this->assertFalse(Webhook::isValidHmac($payload, 'md5=deadbeef', self::SECRET_A));

        // Shopify style: raw base64 HMAC-SHA256 without prefix
        $shopifyHeader = base64_encode(hash_hmac('sha256', $payload, self::SECRET_B, true));
        Webhook::verifyHmac($payload, $shopifyHeader, [self::SECRET_A, self::SECRET_B], algorithm: 'sha256', prefix: null, encoding: 'base64');
        $this->assertTrue(Webhook::isValidHmac($payload, $shopifyHeader, self::SECRET_B, prefix: null, encoding: 'base64'));
    }

    public function test_verify_hmac_rejects_weak_algorithm(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('unsupported algorithm');

        Webhook::verifyHmac('{}', 'sha1=abc', self::SECRET_A, algorithm: 'sha1', prefix: 'sha1=');
    }

    public function test_rejects_short_secret_and_non_positive_tolerance(): void
    {
        try {
            Webhook::sign('{}', 'too-short');
            $this->fail('Expected InvalidArgumentException for short secret.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('16 bytes', $e->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('tolerance');

        Webhook::verify('{}', 't=1750000000,v1='.str_repeat('a', 64), self::SECRET_A, tolerance: 0);
    }

    public function test_prepare_rejects_invalid_header_name_and_event_id(): void
    {
        try {
            Webhook::prepare(['a' => 1], self::SECRET_A, signatureHeader: "X-Bad\r\nHeader");
            $this->fail('Expected InvalidArgumentException for invalid header name.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('header name', $e->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('event ID');

        Webhook::prepare(['a' => 1], self::SECRET_A, id: 'bad,id=injected');
    }
}
