<?php

declare(strict_types=1);

namespace App\Application\Webhook;

use App\Domain\Payment\Money;
use App\Domain\Payment\Payment;

final readonly class PaymentCaptured extends PaymentEvent
{
    public function __construct(
        string $paymentReference,
        public Money $amount,
    ) {
        parent::__construct($paymentReference);
    }

    public function applyTo(Payment $payment, \DateTimeImmutable $now): void
    {
        $payment->capture($this->amount);
    }
}
