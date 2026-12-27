<?php

declare(strict_types=1);

namespace App\Application\Webhook;

use App\Domain\Payment\Payment;

final readonly class PaymentFailed extends PaymentEvent
{
    public function applyTo(Payment $payment, \DateTimeImmutable $now): void
    {
        $payment->fail();
    }
}
