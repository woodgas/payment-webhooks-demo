<?php

declare(strict_types=1);

namespace App\Application;

use App\Application\Inbox\Inbox;
use App\Application\Webhook\InvalidPayload;
use App\Application\Webhook\PaymentEvent;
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

    public function __invoke(int $id): void
    {
        try {
            $this->process($id);
        } catch (\Throwable $error) {
            $this->logger->warning('Webhook event {id} failed: {error}', [
                'id' => $id,
                'error' => $error->getMessage(),
                'exception' => $error,
            ]);

            $this->recordFailure($id, $error);
        }
    }

    private function process(int $id): void
    {
        $inboxEvent = $this->inbox->get($id);
        $provider = $inboxEvent->provider();

        // May call the provider's API, so it runs before any row is locked.
        $paymentEvents = $this->gateways->get($provider)->read($inboxEvent->payload());

        $this->transaction->run(fn () => $this->apply($id, $provider, $paymentEvents));
    }

    /**
     * The payment change and the "processed" mark are saved together.
     * After a crash the event is either fully applied or still waiting.
     *
     * @param list<PaymentEvent> $paymentEvents
     */
    private function apply(int $id, string $provider, array $paymentEvents): void
    {
        $inboxEvent = $this->inbox->getForUpdate($id);
        $now = $this->clock->now();

        // Another worker may have handled it while we were waiting for the lock.
        if (! $inboxEvent->isDue($now)) {
            return;
        }

        foreach ($paymentEvents as $paymentEvent) {
            $payment = $this->payments->getForUpdate($provider, $paymentEvent->paymentReference);
            $paymentEvent->applyTo($payment, $now);
        }

        $inboxEvent->markProcessed();
    }

    private function recordFailure(int $id, \Throwable $error): void
    {
        $this->transaction->run(function () use ($id, $error): void {
            $inboxEvent = $this->inbox->getForUpdate($id);
            $now = $this->clock->now();

            if (! $inboxEvent->isDue($now)) {
                return;
            }

            if ($this->isPermanent($error)) {
                $inboxEvent->markFailed($error->getMessage());

                return;
            }

            $inboxEvent->retryLater($error->getMessage(), $now);
        });
    }

    private function isPermanent(\Throwable $error): bool
    {
        return $error instanceof PaymentRejectedEvent || $error instanceof InvalidPayload;
    }
}
