<?php

declare(strict_types=1);

namespace App\Application;

use App\Application\Inbox\Inbox;
use App\Application\Webhook\InvalidPayload;
use App\Application\Webhook\PaymentEvent;
use App\Application\Webhook\PaymentEventType;
use App\Application\Webhook\WebhookGateways;
use App\Domain\Payment\PaymentRejectedEvent;
use App\Domain\Payment\PaymentRepository;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

final readonly class ProcessInboxEvent
{
    public function __construct(
        private Inbox $inbox,
        private PaymentRepository $payments,
        private WebhookGateways $gateways,
        private Transaction $transaction,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * The payment change and the "processed" mark are saved in one transaction.
     * After a crash the event is either fully applied or still waiting.
     */
    public function __invoke(int $id): void
    {
        try {
            // Reading may call the provider's API. It happens before the transaction so that no row stays locked meanwhile.
            $stored = $this->inbox->get($id);
            $provider = $stored->provider();
            $events = $this->gateways->get($provider)->read($stored->payload());

            $this->transaction->run(function () use ($id, $provider, $events): void {
                $inboxEvent = $this->inbox->getForUpdate($id);

                // Another worker may have handled it while we were waiting for the lock.
                if (!$inboxEvent->isDue($this->clock->now())) {
                    return;
                }

                foreach ($events as $event) {
                    $this->apply($provider, $event);
                }

                $inboxEvent->markProcessed();
            });
        } catch (\Throwable $error) {
            $this->recordFailure($id, $error);
        }
    }

    private function apply(string $provider, PaymentEvent $event): void
    {
        $payment = $this->payments->getForUpdate($provider, $event->paymentReference);

        match ($event->type) {
            PaymentEventType::Captured => $payment->capture($event->money ?? throw new InvalidPayload('Capture without an amount.')),
            PaymentEventType::Failed => $payment->fail(),
            PaymentEventType::Refunded => $payment->refund(
                $event->refundReference ?? throw new InvalidPayload('Refund without a reference.'),
                $event->money ?? throw new InvalidPayload('Refund without an amount.'),
                $this->clock->now(),
            ),
        };
    }

    private function recordFailure(int $id, \Throwable $error): void
    {
        $this->logger->warning('Webhook event {id} failed: {error}', [
            'id' => $id,
            'error' => $error->getMessage(),
            'exception' => $error,
        ]);

        $this->transaction->run(function () use ($id, $error): void {
            $inboxEvent = $this->inbox->getForUpdate($id);
            $now = $this->clock->now();

            if (!$inboxEvent->isDue($now)) {
                return;
            }

            if ($error instanceof PaymentRejectedEvent || $error instanceof InvalidPayload) {
                $inboxEvent->markFailed($error->getMessage());

                return;
            }

            $inboxEvent->retryLater($error->getMessage(), $now);
        });
    }
}
