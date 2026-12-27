<?php

declare(strict_types=1);

namespace App\Domain\Payment;

/**
 * The event contradicts the payment. Trying again will not help, a person has to look at it.
 */
final class PaymentRejectedEvent extends \DomainException
{
    public static function amountMismatch(Money $expected, Money $actual): self
    {
        return new self(\sprintf(
            'Expected %d %s, the provider reported %d %s.',
            $expected->amount,
            $expected->currency,
            $actual->amount,
            $actual->currency,
        ));
    }

    public static function currencyMismatch(string $expected, string $actual): self
    {
        return new self(\sprintf('Payment is in %s, refund is in %s.', $expected, $actual));
    }

    public static function refundExceedsBalance(int $requested, int $available): self
    {
        return new self(\sprintf('Refund of %d exceeds the refundable balance of %d.', $requested, $available));
    }
}
