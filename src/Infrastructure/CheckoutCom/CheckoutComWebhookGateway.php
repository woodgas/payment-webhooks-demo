<?php

declare(strict_types=1);

namespace App\Infrastructure\CheckoutCom;

use App\Application\Webhook\IncomingEvent;
use App\Application\Webhook\InvalidSignature;
use App\Application\Webhook\PaymentCaptured;
use App\Application\Webhook\PaymentFailed;
use App\Application\Webhook\PaymentRefunded;
use App\Application\Webhook\WebhookGateway;
use App\Infrastructure\Payload;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Signs the whole request body with HMAC-SHA256.
 *
 * @see https://www.checkout.com/docs/developer-resources/event-notifications/receive-webhooks/configure-your-webhook-server
 */
#[AsTaggedItem('checkoutcom')]
final readonly class CheckoutComWebhookGateway implements WebhookGateway
{
    private const array SUPPORTED = [
        'payment_captured',
        'payment_declined',
        'payment_expired',
        'payment_canceled',
        'payment_refunded',
    ];

    public function __construct(
        #[Autowire(env: 'CHECKOUTCOM_WEBHOOK_SECRET')]
        #[\SensitiveParameter]
        private string $secret,
    ) {
        if ($secret === '') {
            throw new \InvalidArgumentException('CHECKOUTCOM_WEBHOOK_SECRET must not be empty.');
        }
    }

    public function accept(string $body, array $headers): array
    {
        if (! hash_equals(hash_hmac('sha256', $body, $this->secret), strtolower($headers['cko-signature'] ?? ''))) {
            throw new InvalidSignature('Signature does not match.');
        }

        $event = Payload::fromJson($body);

        return in_array($event->text('type'), self::SUPPORTED, true)
            ? [new IncomingEvent($event->identifier('id'), $body)]
            : [];
    }

    public function read(string $payload): array
    {
        $event = Payload::fromJson($payload);
        $data = $event->object('data');
        $payment = $data->identifier('id');

        return [match ($event->text('type')) {
            'payment_captured' => new PaymentCaptured($payment, $data->minorAmount('amount', 'currency')),
            'payment_refunded' => new PaymentRefunded($payment, $data->identifier('action_id'), $data->minorAmount('amount', 'currency')),
            default => new PaymentFailed($payment),
        }];
    }
}
