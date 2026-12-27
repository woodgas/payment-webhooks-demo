<?php

declare(strict_types=1);

namespace App\Infrastructure\Mollie;

use App\Application\Webhook\IncomingEvent;
use App\Application\Webhook\InvalidPayload;
use App\Application\Webhook\PaymentCaptured;
use App\Application\Webhook\PaymentEvent;
use App\Application\Webhook\PaymentFailed;
use App\Application\Webhook\PaymentRefunded;
use App\Application\Webhook\WebhookGateway;
use App\Infrastructure\Payload;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The webhook has only a payment id and no signature. The state comes from Mollie's API,
 * so a forged webhook can make us look a payment up but cannot change it.
 *
 * @see https://docs.mollie.com/reference/webhooks
 */
#[AsTaggedItem('mollie')]
final readonly class MollieWebhookGateway implements WebhookGateway
{
    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire(env: 'MOLLIE_API_KEY')]
        #[\SensitiveParameter]
        private string $apiKey,
    ) {
    }

    public function accept(string $body, array $headers): array
    {
        parse_str($body, $fields);
        $id = $this->paymentId($fields['id'] ?? null);

        // Every status change sends the same id, so the payment id cannot be used to spot duplicates.
        // Each call is stored, and applying the same state twice is harmless.
        return [new IncomingEvent($id.':'.bin2hex(random_bytes(8)), $id)];
    }

    public function read(string $payload): array
    {
        $id = $this->paymentId($payload);
        $response = $this->httpClient->request('GET', 'https://api.mollie.com/v2/payments/'.$id, [
            'auth_bearer' => $this->apiKey,
            'query' => ['embed' => 'refunds'],
            'timeout' => 10,
        ]);
        $payment = Payload::fromJson($response->getContent());

        return match ($payment->text('status')) {
            'paid' => [
                new PaymentCaptured($id, $payment->object('amount')->decimalAmount('value', 'currency')),
                ...$this->refunds($id, $payment),
            ],
            'failed', 'canceled', 'expired' => [new PaymentFailed($id)],
            default => [],
        };
    }

    /**
     * @return list<PaymentEvent>
     */
    private function refunds(string $paymentId, Payload $payment): array
    {
        $events = [];

        foreach ($payment->has('_embedded') ? $payment->object('_embedded')->objects('refunds') : [] as $refund) {
            if ('refunded' === $refund->text('status')) {
                $events[] = new PaymentRefunded(
                    $paymentId,
                    $refund->identifier('id'),
                    $refund->object('amount')->decimalAmount('value', 'currency'),
                );
            }
        }

        return $events;
    }

    private function paymentId(mixed $id): string
    {
        // The id becomes a part of a URL, so its format matters.
        return \is_string($id) && 1 === preg_match('/^tr_[A-Za-z0-9]{1,60}$/D', $id)
            ? $id
            : throw new InvalidPayload('Field "id" must be a Mollie payment id.');
    }
}
