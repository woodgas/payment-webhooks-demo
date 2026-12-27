<?php

declare(strict_types=1);

namespace App\Infrastructure\Console;

use App\Domain\Payment\Money;
use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentRepository;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:payment:create', 'Creates a pending payment to try the webhooks on.')]
final readonly class CreatePaymentCommand
{
    public function __construct(private PaymentRepository $payments)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('adyen, checkoutcom, mollie or paypal')] string $provider,
        #[Argument('Payment id on the provider side')] string $reference,
        #[Argument('Amount in minor units')] int $amount,
        #[Argument('ISO currency code')] string $currency = 'EUR',
    ): int {
        $this->payments->add(new Payment($provider, $reference, new Money($amount, $currency)));
        $io->success(\sprintf('Payment "%s" created.', $reference));

        return Command::SUCCESS;
    }
}
