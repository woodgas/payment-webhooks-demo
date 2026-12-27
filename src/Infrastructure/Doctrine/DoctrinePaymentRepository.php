<?php

declare(strict_types=1);

namespace App\Infrastructure\Doctrine;

use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentNotReady;
use App\Domain\Payment\PaymentRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrinePaymentRepository implements PaymentRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function add(Payment $payment): void
    {
        $this->entityManager->persist($payment);
        $this->entityManager->flush();
    }

    public function getForUpdate(string $provider, string $reference): Payment
    {
        $payment = $this->entityManager->createQueryBuilder()
            ->select('payment')
            ->from(Payment::class, 'payment')
            ->where('payment.provider = :provider')
            ->andWhere('payment.reference = :reference')
            ->setParameter('provider', $provider)
            ->setParameter('reference', $reference)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();

        return $payment instanceof Payment ? $payment : throw PaymentNotReady::notFound($provider, $reference);
    }
}
