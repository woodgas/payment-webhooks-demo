<?php

declare(strict_types=1);

namespace App\Application;

use App\Application\Inbox\Inbox;
use App\Application\Inbox\InboxEvent;
use App\Application\Webhook\WebhookGateways;
use Psr\Clock\ClockInterface;

/**
 * Checks and stores a webhook. No payment is touched here, so the provider gets a fast answer.
 */
final readonly class ReceiveWebhook
{
    public function __construct(
        private WebhookGateways $gateways,
        private Inbox $inbox,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param array<string, string> $headers
     */
    public function __invoke(string $provider, string $body, array $headers): void
    {
        foreach ($this->gateways->get($provider)->accept($body, $headers) as $event) {
            $this->inbox->store(new InboxEvent($provider, $event->id, $event->payload, $this->clock->now()));
        }
    }
}
