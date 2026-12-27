<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Application\Inbox\InboxEvent;
use App\Application\Inbox\InboxStatus;
use PHPUnit\Framework\TestCase;

final class InboxEventTest extends TestCase
{
    public function testDelayGrowsAndTheFifthFailureIsFinal(): void
    {
        $now = new \DateTimeImmutable('2026-01-01 12:00:00');
        $event = new InboxEvent('checkoutcom', 'evt_1', '{}', $now);

        foreach ([60, 300, 1800, 7200] as $delay) {
            self::assertTrue($event->isDue($now));
            $event->retryLater('Database is down', $now);

            self::assertFalse($event->isDue($now->modify('+'.($delay - 1).' seconds')));
            $now = $now->modify('+'.$delay.' seconds');
        }

        $event->retryLater('Database is down', $now);

        self::assertSame(InboxStatus::Failed, $event->status());
        self::assertSame(5, $event->attempts());
        self::assertSame('Database is down', $event->lastError());
    }
}
