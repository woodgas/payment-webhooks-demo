<?php

declare(strict_types=1);

namespace App\Infrastructure\Doctrine;

use App\Application\Inbox\Inbox;
use App\Application\Inbox\InboxEvent;
use App\Application\Inbox\InboxStatus;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineInbox implements Inbox
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * The unique index decides, not a SELECT before the INSERT: two copies of a webhook can arrive at the same moment.
     */
    public function store(InboxEvent $event): bool
    {
        try {
            $this->entityManager->getConnection()->insert('inbox_event', [
                'provider' => $event->provider(),
                'event_id' => $event->eventId(),
                'payload' => $event->payload(),
                'status' => $event->status()->value,
                'attempts' => $event->attempts(),
                'received_at' => $event->receivedAt(),
                'next_attempt_at' => $event->receivedAt(),
            ], [
                'received_at' => Types::DATETIME_IMMUTABLE,
                'next_attempt_at' => Types::DATETIME_IMMUTABLE,
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    public function dueIds(\DateTimeImmutable $now, int $limit): array
    {
        /** @var list<int> $ids */
        $ids = $this->entityManager->createQueryBuilder()
            ->select('event.id')
            ->from(InboxEvent::class, 'event')
            ->where('event.status = :status')
            ->andWhere('event.nextAttemptAt <= :now')
            ->orderBy('event.id')
            ->setMaxResults($limit)
            ->setParameter('status', InboxStatus::Pending)
            ->setParameter('now', $now, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getSingleColumnResult();

        return $ids;
    }

    public function get(int $id): InboxEvent
    {
        $event = $this->entityManager->find(InboxEvent::class, $id) ?? throw $this->notFound($id);
        $this->entityManager->detach($event);

        return $event;
    }

    public function getForUpdate(int $id): InboxEvent
    {
        return $this->entityManager->find(InboxEvent::class, $id, LockMode::PESSIMISTIC_WRITE)
            ?? throw $this->notFound($id);
    }

    private function notFound(int $id): \RuntimeException
    {
        return new \RuntimeException(\sprintf('Inbox event %d does not exist.', $id));
    }
}
