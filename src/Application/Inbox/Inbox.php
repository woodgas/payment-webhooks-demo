<?php

declare(strict_types=1);

namespace App\Application\Inbox;

interface Inbox
{
    /**
     * @return bool false when this event was already stored
     */
    public function store(InboxEvent $event): bool;

    /**
     * @return list<int>
     */
    public function dueIds(\DateTimeImmutable $now, int $limit): array;

    /**
     * Locks the event until the current transaction ends.
     */
    public function getForUpdate(int $id): InboxEvent;
}
