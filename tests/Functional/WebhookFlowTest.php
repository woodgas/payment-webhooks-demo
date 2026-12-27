<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Application\Inbox\InboxEvent;
use App\Application\Inbox\InboxStatus;
use App\Domain\Payment\Money;
use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The whole path: HTTP request, inbox table, worker, payment. Runs on a real MySQL.
 */
final class WebhookFlowTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private const string START = '2026-01-01 12:00:00';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        self::mockTime(self::START);

        $this->client = self::createClient();
        $this->client->disableReboot();

        $connection = $this->entityManager()->getConnection();
        $connection->executeStatement('DELETE FROM refund');
        $connection->executeStatement('DELETE FROM payment');
        $connection->executeStatement('DELETE FROM inbox_event');
    }

    public function testCaptureThenRefund(): void
    {
        $this->createPayment();
        $this->send($this->capture('evt_1'));
        $this->send($this->refund('evt_2', 're_1', 2000));

        self::assertSame(PaymentStatus::Pending, $this->payment()->status(), 'The request itself must not change the payment.');

        $this->process();

        self::assertSame(PaymentStatus::PartiallyRefunded, $this->payment()->status());
        self::assertSame(2000, $this->payment()->refundedAmount());
    }

    public function testRepeatedWebhookIsAcceptedButStoredOnce(): void
    {
        $this->createPayment();
        $this->send($this->capture('evt_1'));
        $this->send($this->capture('evt_1'));

        self::assertCount(1, $this->entityManager()->getRepository(InboxEvent::class)->findAll());
    }

    public function testEventIdsAreCaseSensitive(): void
    {
        $this->createPayment();
        $this->send($this->capture('evt_a'));
        $this->send($this->capture('evt_A'));

        self::assertCount(2, $this->entityManager()->getRepository(InboxEvent::class)->findAll());
    }

    public function testOneRefundInTwoEventsIsAppliedOnce(): void
    {
        $this->createPayment();
        $this->send($this->capture('evt_1'));
        $this->send($this->refund('evt_2', 're_1', 2000));
        $this->send($this->refund('evt_3', 're_1', 2000));
        $this->process();

        self::assertSame(2000, $this->payment()->refundedAmount());
        self::assertSame(InboxStatus::Processed, $this->inboxEvent('evt_3')->status());
    }

    public function testRefundThatArrivesFirstIsRetriedAfterTheCapture(): void
    {
        $this->createPayment();
        $this->send($this->refund('evt_2', 're_1', 5000));
        $this->process();

        self::assertSame(InboxStatus::Pending, $this->inboxEvent('evt_2')->status());
        self::assertSame(1, $this->inboxEvent('evt_2')->attempts());

        $this->send($this->capture('evt_1'));
        $this->process();
        self::assertSame(PaymentStatus::Captured, $this->payment()->status());

        self::mockTime('+60 seconds');
        $this->process();
        self::assertSame(PaymentStatus::Refunded, $this->payment()->status());
    }

    public function testImpossibleRefundFailsWithoutRetriesAndDoesNotBlockOthers(): void
    {
        $this->createPayment();
        $this->send($this->capture('evt_1'));
        $this->send($this->refund('evt_2', 're_1', 5001));
        $this->send($this->refund('evt_3', 're_2', 1000));
        $this->process();

        self::assertSame(InboxStatus::Failed, $this->inboxEvent('evt_2')->status());
        self::assertSame(1000, $this->payment()->refundedAmount());
    }

    public function testRejectedRequestsAreNotStored(): void
    {
        $this->client->request('POST', '/webhooks/checkoutcom', server: ['HTTP_CKO_SIGNATURE' => 'wrong'], content: $this->capture('evt_1'));
        self::assertResponseStatusCodeSame(401);

        $this->client->request('POST', '/webhooks/other', content: '{}');
        self::assertResponseStatusCodeSame(404);

        $this->send('{', expectedStatus: 400);

        self::assertCount(0, $this->entityManager()->getRepository(InboxEvent::class)->findAll());
    }

    public function testMollieStateIsFetchedByTheWorker(): void
    {
        $this->createPayment('mollie', 'tr_1');
        $mollie = new MockHttpClient(new JsonMockResponse([
            'status' => 'paid',
            'amount' => ['value' => '50.00', 'currency' => 'EUR'],
            '_embedded' => ['refunds' => [
                ['id' => 're_1', 'status' => 'refunded', 'amount' => ['value' => '20.00', 'currency' => 'EUR']],
            ]],
        ]));
        self::getContainer()->set(HttpClientInterface::class, $mollie);

        $this->client->request('POST', '/webhooks/mollie', content: 'id=tr_1');
        self::assertResponseStatusCodeSame(200);
        self::assertSame(0, $mollie->getRequestsCount());

        $this->process();

        self::assertSame(1, $mollie->getRequestsCount());
        self::assertSame(2000, $this->payment('tr_1')->refundedAmount());
    }

    private function createPayment(string $provider = 'checkoutcom', string $reference = 'pay_1'): void
    {
        $this->entityManager()->persist(new Payment($provider, $reference, new Money(5000, 'EUR')));
        $this->entityManager()->flush();
    }

    private function capture(string $eventId): string
    {
        return json_encode([
            'id' => $eventId,
            'type' => 'payment_captured',
            'data' => ['id' => 'pay_1', 'amount' => 5000, 'currency' => 'EUR'],
        ], \JSON_THROW_ON_ERROR);
    }

    private function refund(string $eventId, string $refundId, int $amount): string
    {
        return json_encode([
            'id' => $eventId,
            'type' => 'payment_refunded',
            'data' => ['id' => 'pay_1', 'action_id' => $refundId, 'amount' => $amount, 'currency' => 'EUR'],
        ], \JSON_THROW_ON_ERROR);
    }

    private function send(string $body, int $expectedStatus = 200): void
    {
        $this->client->request(
            'POST',
            '/webhooks/checkoutcom',
            server: ['HTTP_CKO_SIGNATURE' => hash_hmac('sha256', $body, 'local-secret')],
            content: $body,
        );

        self::assertResponseStatusCodeSame($expectedStatus);
    }

    private function process(): void
    {
        $tester = new CommandTester((new Application(self::bootedKernel()))->find('app:inbox:process'));
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();
    }

    private function payment(string $reference = 'pay_1'): Payment
    {
        return $this->reload(Payment::class, ['reference' => $reference]);
    }

    private function inboxEvent(string $eventId): InboxEvent
    {
        return $this->reload(InboxEvent::class, ['eventId' => $eventId]);
    }

    /**
     * @template T of object
     *
     * @param class-string<T>       $class
     * @param array<string, string> $criteria
     *
     * @return T
     */
    private function reload(string $class, array $criteria): object
    {
        $this->entityManager()->clear();

        return $this->entityManager()->getRepository($class)->findOneBy($criteria)
            ?? throw new \LogicException(\sprintf('%s not found.', $class));
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }

    private static function bootedKernel(): KernelInterface
    {
        return self::$kernel ?? throw new \LogicException('Kernel is not booted.');
    }
}
