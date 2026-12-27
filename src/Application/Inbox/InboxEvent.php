<?php

declare(strict_types=1);

namespace App\Application\Inbox;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A webhook we have accepted but not necessarily handled yet.
 */
#[ORM\Entity]
#[ORM\Table(name: 'inbox_event')]
#[ORM\UniqueConstraint(name: 'uniq_inbox_event', columns: ['provider', 'event_id'])]
#[ORM\Index(name: 'idx_inbox_due', columns: ['status', 'next_attempt_at'])]
class InboxEvent
{
    /** Seconds to wait after each failed attempt. When the list runs out, the event is marked as failed. */
    private const array RETRY_DELAYS = [60, 300, 1800, 7200];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null; // @phpstan-ignore property.unusedType (set by Doctrine)

    #[ORM\Column(length: 20, enumType: InboxStatus::class)]
    private InboxStatus $status = InboxStatus::Pending;

    #[ORM\Column]
    private int $attempts = 0;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $nextAttemptAt;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $lastError = null;

    public function __construct(
        #[ORM\Column(length: 30)]
        private readonly string $provider,
        #[ORM\Column(length: 100)]
        private readonly string $eventId,
        #[ORM\Column(type: Types::TEXT)]
        private readonly string $payload,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private readonly \DateTimeImmutable $receivedAt,
    ) {
        $this->nextAttemptAt = $receivedAt;
    }

    public function isDue(\DateTimeImmutable $now): bool
    {
        return InboxStatus::Pending === $this->status && $this->nextAttemptAt <= $now;
    }

    public function markProcessed(): void
    {
        ++$this->attempts;
        $this->status = InboxStatus::Processed;
        $this->lastError = null;
    }

    public function retryLater(string $error, \DateTimeImmutable $now): void
    {
        $delay = self::RETRY_DELAYS[$this->attempts] ?? null;

        if (null === $delay) {
            $this->markFailed($error);

            return;
        }

        ++$this->attempts;
        $this->lastError = $error;
        $this->nextAttemptAt = $now->modify(\sprintf('+%d seconds', $delay));
    }

    public function markFailed(string $error): void
    {
        ++$this->attempts;
        $this->status = InboxStatus::Failed;
        $this->lastError = $error;
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function provider(): string
    {
        return $this->provider;
    }

    public function eventId(): string
    {
        return $this->eventId;
    }

    public function payload(): string
    {
        return $this->payload;
    }

    public function receivedAt(): \DateTimeImmutable
    {
        return $this->receivedAt;
    }

    public function status(): InboxStatus
    {
        return $this->status;
    }

    public function attempts(): int
    {
        return $this->attempts;
    }

    public function lastError(): ?string
    {
        return $this->lastError;
    }
}
