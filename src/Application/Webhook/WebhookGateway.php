<?php

declare(strict_types=1);

namespace App\Application\Webhook;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Everything that differs between payment providers. A new provider is one new implementation.
 * Its #[AsTaggedItem] name is the provider name in the webhook URL.
 */
#[AutoconfigureTag]
interface WebhookGateway
{
    /**
     * Runs during the HTTP request, so it must be fast.
     *
     * @param array<string, string> $headers lower-case header names
     *
     * @return list<IncomingEvent> empty when there is nothing of interest to us
     *
     * @throws InvalidSignature
     * @throws InvalidPayload
     */
    public function accept(string $body, array $headers): array;

    /**
     * Runs in the worker with a payload that accept() returned. May call the provider's API.
     *
     * @return list<PaymentEvent>
     *
     * @throws InvalidPayload
     */
    public function read(string $payload): array;
}
