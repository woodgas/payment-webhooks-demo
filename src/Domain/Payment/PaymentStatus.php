<?php

declare(strict_types=1);

namespace App\Domain\Payment;

enum PaymentStatus: string
{
    case Pending = 'pending';
    case Failed = 'failed';
    case Captured = 'captured';
    case PartiallyRefunded = 'partially_refunded';
    case Refunded = 'refunded';
}
