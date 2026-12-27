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
        return new self("Expected {$expected->amount} {$expected->currency}, the provider reported {$actual->amount} {$actual->currency}.");
    }

    public static function currencyMismatch(string $expected, string $actual): self
    {
        return new self("Payment is in {$expected}, refund is in {$actual}.");
    }

    public static function refundExceedsBalance(int $requested, int $available): self
    {
        return new self("Refund of {$requested} exceeds the refundable balance of {$available}.");
    }
}
