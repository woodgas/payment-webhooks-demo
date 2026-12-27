<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Applying the same provider event twice must leave the payment unchanged.
 */
#[ORM\Entity]
#[ORM\Table(name: 'payment')]
#[ORM\UniqueConstraint(name: 'uniq_payment_reference', columns: ['provider', 'reference'])]
class Payment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null; // @phpstan-ignore property.unusedType (set by Doctrine)

    #[ORM\Column(length: 30, enumType: PaymentStatus::class)]
    private PaymentStatus $status = PaymentStatus::Pending;

    #[ORM\Column]
    private readonly int $amount;

    #[ORM\Column(length: 3)]
    private readonly string $currency;

    #[ORM\Column]
    private int $refundedAmount = 0;

    /** @var Collection<int, Refund> */
    #[ORM\OneToMany(targetEntity: Refund::class, mappedBy: 'payment', cascade: ['persist'])]
    private Collection $refunds;

    public function __construct(
        #[ORM\Column(length: 30)]
        private readonly string $provider,
        #[ORM\Column(length: 100)]
        private readonly string $reference,
        Money $total,
    ) {
        $this->amount = $total->amount;
        $this->currency = $total->currency;
        $this->refunds = new ArrayCollection();
    }

    public function capture(Money $captured): void
    {
        $total = new Money($this->amount, $this->currency);

        if (!$total->equals($captured)) {
            throw PaymentRejectedEvent::amountMismatch($total, $captured);
        }

        if ($this->isCaptured()) {
            return;
        }

        $this->status = PaymentStatus::Captured;
    }

    /**
     * A failure that arrives after the capture is an old event and must not undo it.
     */
    public function fail(): void
    {
        if (PaymentStatus::Pending === $this->status) {
            $this->status = PaymentStatus::Failed;
        }
    }

    /**
     * The provider may report one refund in several events, so refunds are matched by their own reference.
     */
    public function refund(string $refundReference, Money $refunded, \DateTimeImmutable $now): void
    {
        if (!$this->isCaptured()) {
            throw PaymentNotReady::notCaptured($this->reference);
        }

        if ($refunded->currency !== $this->currency) {
            throw PaymentRejectedEvent::currencyMismatch($this->currency, $refunded->currency);
        }

        if ($this->hasRefund($refundReference)) {
            return;
        }

        $available = $this->amount - $this->refundedAmount;

        if ($refunded->amount > $available) {
            throw PaymentRejectedEvent::refundExceedsBalance($refunded->amount, $available);
        }

        $this->refunds->add(new Refund($this, $refundReference, $refunded->amount, $now));
        $this->refundedAmount += $refunded->amount;
        $this->status = $this->refundedAmount === $this->amount
            ? PaymentStatus::Refunded
            : PaymentStatus::PartiallyRefunded;
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function provider(): string
    {
        return $this->provider;
    }

    public function status(): PaymentStatus
    {
        return $this->status;
    }

    public function refundedAmount(): int
    {
        return $this->refundedAmount;
    }

    private function isCaptured(): bool
    {
        return !\in_array($this->status, [PaymentStatus::Pending, PaymentStatus::Failed], true);
    }

    private function hasRefund(string $reference): bool
    {
        return $this->refunds->exists(
            static fn (int $key, Refund $refund): bool => $refund->reference() === $reference,
        );
    }
}
