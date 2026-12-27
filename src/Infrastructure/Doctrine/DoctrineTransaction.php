<?php

declare(strict_types=1);

namespace App\Infrastructure\Doctrine;

use App\Application\Transaction;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

final readonly class DoctrineTransaction implements Transaction
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ManagerRegistry $registry,
    ) {
    }

    public function run(callable $callback): void
    {
        try {
            $this->entityManager->wrapInTransaction($callback);
            $this->entityManager->clear();
        } catch (\Throwable $error) {
            // Doctrine closes the entity manager after a failure. A long-running worker needs a fresh one.
            $this->registry->resetManager();

            throw $error;
        }
    }
}
