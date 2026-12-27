<?php

declare(strict_types=1);

namespace App\Domain\Payment;

interface PaymentRepository
{
    public function add(Payment $payment): void;

    /**
     * Locks the payment until the current transaction ends.
     *
     * @throws PaymentNotReady when the payment does not exist
     */
    public function getForUpdate(string $provider, string $reference): Payment;
}
