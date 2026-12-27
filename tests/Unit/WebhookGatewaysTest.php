<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Application\Webhook\UnknownProvider;
use App\Application\Webhook\WebhookGateways;
use App\Infrastructure\Adyen\AdyenWebhookGateway;
use App\Infrastructure\CheckoutCom\CheckoutComWebhookGateway;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;

final class WebhookGatewaysTest extends TestCase
{
    public function testMissingKeyOfOneProviderDoesNotBreakAnother(): void
    {
        $gateways = $this->gateways();

        self::assertInstanceOf(CheckoutComWebhookGateway::class, $gateways->get('checkoutcom'));

        $this->expectException(\InvalidArgumentException::class);
        $gateways->get('adyen');
    }

    public function testUnknownProviderIsReported(): void
    {
        $this->expectException(UnknownProvider::class);
        $this->gateways()->get('other');
    }

    private function gateways(): WebhookGateways
    {
        return new WebhookGateways(new ServiceLocator([
            'adyen' => static fn () => new AdyenWebhookGateway(''),
            'checkoutcom' => static fn () => new CheckoutComWebhookGateway('secret'),
        ]));
    }
}
