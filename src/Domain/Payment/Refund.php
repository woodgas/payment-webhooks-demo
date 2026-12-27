<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'refund')]
#[ORM\UniqueConstraint(name: 'uniq_refund_reference', columns: ['payment_id', 'reference'])]
class Refund
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null; // @phpstan-ignore property.unusedType (set by Doctrine)

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Payment::class, inversedBy: 'refunds')]
        #[ORM\JoinColumn(nullable: false)]
        private readonly Payment $payment,
        #[ORM\Column(length: 100)]
        private readonly string $reference,
        #[ORM\Column]
        private readonly int $amount,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private readonly \DateTimeImmutable $createdAt,
    ) {
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function payment(): Payment
    {
        return $this->payment;
    }

    public function reference(): string
    {
        return $this->reference;
    }

    public function amount(): int
    {
        return $this->amount;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
