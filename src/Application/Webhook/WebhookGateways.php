<?php

declare(strict_types=1);

namespace App\Application\Webhook;

use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\DependencyInjection\ServiceLocator;

final readonly class WebhookGateways
{
    /**
     * @param ServiceLocator<WebhookGateway> $gateways
     */
    public function __construct(
        #[AutowireLocator(WebhookGateway::class)]
        private ServiceLocator $gateways,
    ) {
    }

    /**
     * Only the requested gateway is created, so a missing key of one provider does not break the others.
     */
    public function get(string $provider): WebhookGateway
    {
        if (! $this->gateways->has($provider)) {
            throw new UnknownProvider("Unknown provider \"{$provider}\".");
        }

        return $this->gateways->get($provider);
    }
}
