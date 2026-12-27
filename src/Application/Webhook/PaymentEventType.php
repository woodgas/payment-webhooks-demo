<?php

declare(strict_types=1);

namespace App\Application\Webhook;

enum PaymentEventType
{
    case Captured;
    case Failed;
    case Refunded;
}
