<?php

declare(strict_types=1);

namespace App\Tests\Unit\Gateway;

use App\Application\Webhook\InvalidPayload;
use App\Application\Webhook\PaymentCaptured;
use App\Application\Webhook\PaymentRefunded;
use App\Domain\Payment\Money;
use App\Infrastructure\Mollie\MollieWebhookGateway;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;

final class MollieWebhookGatewayTest extends TestCase
{
    public function testStateIsReadFromTheApi(): void
    {
        $response = new JsonMockResponse([
            'id' => 'tr_1',
            'status' => 'paid',
            'amount' => ['value' => '50.00', 'currency' => 'EUR'],
            '_embedded' => ['refunds' => [
                ['id' => 're_1', 'status' => 'refunded', 'amount' => ['value' => '10.50', 'currency' => 'EUR']],
                ['id' => 're_2', 'status' => 'pending', 'amount' => ['value' => '5.00', 'currency' => 'EUR']],
            ]],
        ]);

        self::assertEquals([
            new PaymentCaptured('tr_1', new Money(5000, 'EUR')),
            new PaymentRefunded('tr_1', 're_1', new Money(1050, 'EUR')),
        ], $this->gateway($response)->read('tr_1'));
        self::assertSame('https://api.mollie.com/v2/payments/tr_1?embed=refunds', $response->getRequestUrl());
    }

    public function testCallsWithTheSameIdAreDifferentEvents(): void
    {
        $gateway = $this->gateway();

        self::assertNotEquals($gateway->accept('id=tr_1', []), $gateway->accept('id=tr_1', []));
    }

    public function testApiErrorIsNotHidden(): void
    {
        $this->expectException(HttpExceptionInterface::class);
        $this->gateway(new MockResponse('', ['http_code' => 503]))->read('tr_1');
    }

    public function testIdThatWouldChangeTheUrlIsRejected(): void
    {
        $this->expectException(InvalidPayload::class);
        $this->gateway()->accept('id=tr_1/../../refunds', []);
    }

    private function gateway(MockResponse ...$responses): MollieWebhookGateway
    {
        return new MollieWebhookGateway(new MockHttpClient($responses), 'test_key');
    }
}
