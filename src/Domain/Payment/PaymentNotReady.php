<?php

declare(strict_types=1);

namespace App\Domain\Payment;

/**
 * The event arrived too early, for example a refund before its capture. It should be tried again later.
 */
final class PaymentNotReady extends \DomainException
{
    public static function notCaptured(string $reference): self
    {
        return new self("Payment \"{$reference}\" is not captured yet.");
    }

    public static function notFound(string $provider, string $reference): self
    {
        return new self("Payment \"{$reference}\" from \"{$provider}\" is not known yet.");
    }
}
