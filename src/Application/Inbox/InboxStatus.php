<?php

declare(strict_types=1);

namespace App\Application\Inbox;

enum InboxStatus: string
{
    case Pending = 'pending';
    case Processed = 'processed';
    case Failed = 'failed';
}
