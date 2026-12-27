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
        return new self(\sprintf('Payment "%s" is not captured yet.', $reference));
    }

    public static function notFound(string $provider, string $reference): self
    {
        return new self(\sprintf('Payment "%s" from "%s" is not known yet.', $reference, $provider));
    }
}
