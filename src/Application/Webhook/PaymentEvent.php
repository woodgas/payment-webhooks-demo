<?php

declare(strict_types=1);

namespace App\Application\Webhook;

use App\Domain\Payment\Money;

/**
 * A provider notification translated into our own terms.
 */
final readonly class PaymentEvent
{
    private function __construct(
        public PaymentEventType $type,
        public string $paymentReference,
        public ?Money $money = null,
        public ?string $refundReference = null,
    ) {
    }

    public static function captured(string $paymentReference, Money $money): self
    {
        return new self(PaymentEventType::Captured, $paymentReference, $money);
    }

    public static function failed(string $paymentReference): self
    {
        return new self(PaymentEventType::Failed, $paymentReference);
    }

    public static function refunded(string $paymentReference, string $refundReference, Money $money): self
    {
        return new self(PaymentEventType::Refunded, $paymentReference, $money, $refundReference);
    }
}
