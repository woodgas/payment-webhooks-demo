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
     * A plain read without a lock. Changes to the returned object are not saved.
     */
    public function get(int $id): InboxEvent;

    /**
     * Locks the event until the current transaction ends.
     */
    public function getForUpdate(int $id): InboxEvent;
}
