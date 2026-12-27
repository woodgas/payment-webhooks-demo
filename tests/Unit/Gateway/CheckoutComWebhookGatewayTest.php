<?php

declare(strict_types=1);

namespace App\Tests\Unit\Gateway;

use App\Application\Webhook\InvalidPayload;
use App\Application\Webhook\InvalidSignature;
use App\Infrastructure\CheckoutCom\CheckoutComWebhookGateway;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CheckoutComWebhookGatewayTest extends TestCase
{
    private const string SECRET = 'test-secret';

    public function testChangedBodyIsRejected(): void
    {
        $this->expectException(InvalidSignature::class);
        $this->gateway()->accept('{"amount":1}', ['cko-signature' => hash_hmac('sha256', '{}', self::SECRET)]);
    }

    public function testMissingSignatureIsRejected(): void
    {
        $this->expectException(InvalidSignature::class);
        $this->gateway()->accept('{}', []);
    }

    public function testUnsupportedEventIsIgnored(): void
    {
        $body = '{"id":"evt_1","type":"card_verified"}';

        self::assertSame([], $this->gateway()->accept($body, ['cko-signature' => hash_hmac('sha256', $body, self::SECRET)]));
    }

    public function testTooLongEventIdIsRejected(): void
    {
        $body = '{"id":"'.str_repeat('x', 101).'","type":"payment_captured"}';

        $this->expectException(InvalidPayload::class);
        $this->gateway()->accept($body, ['cko-signature' => hash_hmac('sha256', $body, self::SECRET)]);
    }

    #[DataProvider('brokenPayloads')]
    public function testBrokenPayloadIsRejected(string $payload): void
    {
        $this->expectException(InvalidPayload::class);
        $this->gateway()->read($payload);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function brokenPayloads(): iterable
    {
        yield 'not JSON' => ['{'];
        yield 'not an object' => ['1'];
        yield 'no data' => ['{"id":"evt_1","type":"payment_captured"}'];
        yield 'float amount' => ['{"id":"evt_1","type":"payment_captured","data":{"id":"pay_1","amount":49.99,"currency":"EUR"}}'];
        yield 'negative amount' => ['{"id":"evt_1","type":"payment_captured","data":{"id":"pay_1","amount":-1,"currency":"EUR"}}'];
    }

    private function gateway(): CheckoutComWebhookGateway
    {
        return new CheckoutComWebhookGateway(self::SECRET);
    }
}
