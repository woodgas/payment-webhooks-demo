<?php

declare(strict_types=1);

namespace App\Application\Webhook;

/**
 * One verified event from a webhook request, ready to be stored.
 */
final readonly class IncomingEvent
{
    public function __construct(
        /** Two deliveries of the same event must have the same id. */
        public string $id,
        public string $payload,
    ) {
    }
}
