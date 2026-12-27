<?php

declare(strict_types=1);

namespace App\Application\Webhook;

use App\Domain\Payment\Payment;

/**
 * A provider notification translated into our own terms.
 */
abstract readonly class PaymentEvent
{
    public function __construct(public string $paymentReference)
    {
    }

    abstract public function applyTo(Payment $payment, \DateTimeImmutable $now): void;
}
