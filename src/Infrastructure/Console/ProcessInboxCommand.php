<?php

declare(strict_types=1);

namespace App\Infrastructure\Console;

use App\Application\Inbox\Inbox;
use App\Application\ProcessInboxEvent;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:inbox:process', 'Applies stored webhooks to payments. Safe to run from cron and in parallel.')]
final class ProcessInboxCommand extends Command
{
    private const int BATCH_SIZE = 100;

    public function __construct(
        private readonly Inbox $inbox,
        private readonly ProcessInboxEvent $processInboxEvent,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $ids = $this->inbox->dueIds($this->clock->now(), self::BATCH_SIZE);

        foreach ($ids as $id) {
            ($this->processInboxEvent)($id);
        }

        (new SymfonyStyle($input, $output))->success(\sprintf('Handled %d event(s).', \count($ids)));

        return Command::SUCCESS;
    }
}
