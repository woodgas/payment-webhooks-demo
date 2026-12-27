<?php

declare(strict_types=1);

namespace App\Application\Webhook;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class WebhookGateways
{
    /**
     * @param iterable<WebhookGateway> $gateways
     */
    public function __construct(
        #[AutowireIterator(WebhookGateway::class)]
        private iterable $gateways,
    ) {
    }

    public function get(string $provider): WebhookGateway
    {
        foreach ($this->gateways as $gateway) {
            if ($gateway->provider() === $provider) {
                return $gateway;
            }
        }

        throw new UnknownProvider(\sprintf('Unknown provider "%s".', $provider));
    }
}
