<?php

declare(strict_types=1);

namespace App\Infrastructure\PayPal;

use App\Application\Webhook\IncomingEvent;
use App\Application\Webhook\InvalidPayload;
use App\Application\Webhook\InvalidSignature;
use App\Application\Webhook\PaymentCaptured;
use App\Application\Webhook\PaymentFailed;
use App\Application\Webhook\PaymentRefunded;
use App\Application\Webhook\WebhookGateway;
use App\Infrastructure\Payload;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Signs a short message about the request with a private key. We check it with PayPal's public certificate.
 *
 * @see https://developer.paypal.com/api/rest/webhooks/rest/
 */
#[AsTaggedItem('paypal')]
final readonly class PayPalWebhookGateway implements WebhookGateway
{
    private const array SUPPORTED = [
        'PAYMENT.CAPTURE.COMPLETED',
        'PAYMENT.CAPTURE.DENIED',
        'PAYMENT.CAPTURE.DECLINED',
        'PAYMENT.CAPTURE.REFUNDED',
    ];

    public function __construct(
        private PayPalCertificates $certificates,
        #[Autowire(env: 'PAYPAL_WEBHOOK_ID')]
        private string $webhookId,
    ) {
    }

    public function accept(string $body, array $headers): array
    {
        $this->verify($body, $headers);
        $event = Payload::fromJson($body);

        return \in_array($event->text('event_type'), self::SUPPORTED, true)
            ? [new IncomingEvent($event->identifier('id'), $body)]
            : [];
    }

    public function read(string $payload): array
    {
        $event = Payload::fromJson($payload);
        $resource = $event->object('resource');

        return [match ($event->text('event_type')) {
            'PAYMENT.CAPTURE.COMPLETED' => new PaymentCaptured(
                $resource->identifier('id'),
                $resource->object('amount')->decimalAmount('value', 'currency_code'),
            ),
            'PAYMENT.CAPTURE.REFUNDED' => new PaymentRefunded(
                $this->refundedCapture($resource),
                $resource->identifier('id'),
                $resource->object('amount')->decimalAmount('value', 'currency_code'),
            ),
            default => new PaymentFailed($resource->identifier('id')),
        }];
    }

    /**
     * @param array<string, string> $headers
     */
    private function verify(string $body, array $headers): void
    {
        $signature = base64_decode($headers['paypal-transmission-sig'] ?? '', true);

        if (false === $signature || '' === $signature) {
            throw new InvalidSignature('Signature header is missing or malformed.');
        }

        $message = implode('|', [
            $headers['paypal-transmission-id'] ?? '',
            $headers['paypal-transmission-time'] ?? '',
            $this->webhookId,
            crc32($body),
        ]);
        $publicKey = openssl_pkey_get_public($this->certificates->get($headers['paypal-cert-url'] ?? ''));

        if (false === $publicKey || 1 !== openssl_verify($message, $signature, $publicKey, \OPENSSL_ALGO_SHA256)) {
            throw new InvalidSignature('Signature does not match.');
        }
    }

    /**
     * A refund names its capture only in the "up" link.
     */
    private function refundedCapture(Payload $refund): string
    {
        foreach ($refund->objects('links') as $link) {
            if ('up' === $link->text('rel') && 1 === preg_match('#/captures/([A-Z0-9]+)$#D', $link->text('href'), $matches)) {
                return $matches[1];
            }
        }

        throw new InvalidPayload('Refund has no link to its capture.');
    }
}
