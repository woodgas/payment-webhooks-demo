<?php

declare(strict_types=1);

namespace App\Tests\Unit\Gateway;

use App\Application\Webhook\InvalidSignature;
use App\Application\Webhook\PaymentCaptured;
use App\Application\Webhook\PaymentRefunded;
use App\Domain\Payment\Money;
use App\Infrastructure\Adyen\AdyenWebhookGateway;
use PHPUnit\Framework\TestCase;

final class AdyenWebhookGatewayTest extends TestCase
{
    /** The key, the notification and its signature are the example from Adyen's documentation. */
    private const string KEY = '44782DEF547AAA06C910C43932B1EB0C71FC68D9D0C057550C48EC2ACF6BA056';
    private const array NOTIFICATION = [
        'additionalData' => ['hmacSignature' => 'coqCmt/IZ4E3CzPvMY8zTjQVL5hYJUiBRg8UU+iCWo0='],
        'amount' => ['value' => 1130, 'currency' => 'EUR'],
        'pspReference' => '7914073381342284',
        'eventCode' => 'AUTHORISATION',
        'eventDate' => '2019-05-06T17:15:34.121+02:00',
        'merchantAccountCode' => 'TestMerchant',
        'merchantReference' => 'TestPayment-1407325143704',
        'paymentMethod' => 'visa',
        'success' => 'true',
    ];

    public function testDocumentedExampleIsAccepted(): void
    {
        $events = $this->gateway()->accept($this->body(self::NOTIFICATION), []);

        self::assertCount(1, $events);
        self::assertSame('AUTHORISATION:7914073381342284', $events[0]->id);
        self::assertEquals(
            [new PaymentCaptured('7914073381342284', new Money(1130, 'EUR'))],
            $this->gateway()->read($events[0]->payload),
        );
    }

    public function testOneForgedItemRejectsTheWholeRequest(): void
    {
        $forged = array_replace(self::NOTIFICATION, ['amount' => ['value' => 1, 'currency' => 'EUR']]);

        $this->expectException(InvalidSignature::class);
        $this->gateway()->accept($this->body(self::NOTIFICATION, $forged), []);
    }

    public function testRefundPointsToTheOriginalPayment(): void
    {
        $payload = json_encode(array_replace(self::NOTIFICATION, [
            'eventCode' => 'REFUND',
            'pspReference' => 'REFUND1',
            'originalReference' => '7914073381342284',
        ]), \JSON_THROW_ON_ERROR);

        self::assertEquals(
            [new PaymentRefunded('7914073381342284', 'REFUND1', new Money(1130, 'EUR'))],
            $this->gateway()->read($payload),
        );
    }

    private function gateway(): AdyenWebhookGateway
    {
        return new AdyenWebhookGateway(self::KEY);
    }

    /**
     * @param array<string, mixed> ...$notifications
     */
    private function body(array ...$notifications): string
    {
        return json_encode([
            'live' => 'false',
            'notificationItems' => array_map(
                static fn (array $notification): array => ['NotificationRequestItem' => $notification],
                $notifications,
            ),
        ], \JSON_THROW_ON_ERROR);
    }
}
