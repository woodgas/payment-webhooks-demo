<?php

declare(strict_types=1);

namespace App\Infrastructure\Adyen;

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
 * One request can carry several notifications, and each one has its own signature over eight of its fields.
 *
 * Automatic capture is assumed, so a successful AUTHORISATION means the money is taken.
 *
 * @see https://docs.adyen.com/development-resources/webhooks/secure-webhooks/verify-hmac-signatures
 */
#[AsTaggedItem('adyen')]
final readonly class AdyenWebhookGateway implements WebhookGateway
{
    private string $key;

    public function __construct(
        #[Autowire(env: 'ADYEN_HMAC_KEY')]
        #[\SensitiveParameter]
        string $hexKey,
    ) {
        if (preg_match('/^(?:[a-f0-9]{2})+$/Di', $hexKey) !== 1) {
            throw new \InvalidArgumentException('ADYEN_HMAC_KEY must be a hexadecimal string.');
        }

        $this->key = (string) hex2bin($hexKey);
    }

    public function accept(string $body, array $headers): array
    {
        $events = [];

        foreach (Payload::fromJson($body)->objects('notificationItems') as $item) {
            $notification = $item->object('NotificationRequestItem');
            $this->verify($notification);

            if (in_array($notification->text('eventCode'), ['AUTHORISATION', 'REFUND'], true)) {
                // Adyen's definition of a duplicate: the same eventCode and pspReference.
                $id = $notification->text('eventCode').':'.$notification->identifier('pspReference');
                $events[] = new IncomingEvent($id, $notification->toJson());
            }
        }

        return $events;
    }

    public function read(string $payload): array
    {
        $notification = Payload::fromJson($payload);
        $isSuccessful = $notification->text('success') === 'true';
        $reference = $notification->identifier('pspReference');

        return match ($notification->text('eventCode')) {
            'AUTHORISATION' => [
                $isSuccessful
                    ? new PaymentCaptured($reference, $notification->object('amount')->minorAmount('value', 'currency'))
                    : new PaymentFailed($reference),
            ],
            'REFUND' => $isSuccessful
                ? [new PaymentRefunded(
                    $notification->identifier('originalReference'),
                    $reference,
                    $notification->object('amount')->minorAmount('value', 'currency'),
                )]
                : [],
            default => throw new InvalidPayload('Unexpected eventCode.'),
        };
    }

    private function verify(Payload $notification): void
    {
        $amount = $notification->object('amount');
        $signedFields = implode(':', [
            $notification->identifier('pspReference'),
            $notification->optionalText('originalReference'),
            $notification->text('merchantAccountCode'),
            $notification->optionalText('merchantReference'),
            $amount->integer('value'),
            $amount->text('currency'),
            $notification->text('eventCode'),
            $notification->text('success'),
        ]);
        $expected = base64_encode(hash_hmac('sha256', $signedFields, $this->key, true));
        $actual = $notification->has('additionalData')
            ? $notification->object('additionalData')->optionalText('hmacSignature')
            : '';

        if (! hash_equals($expected, $actual)) {
            throw new InvalidSignature('Signature does not match.');
        }
    }
}
