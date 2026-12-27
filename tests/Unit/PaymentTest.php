<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Payment\Money;
use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentNotReady;
use App\Domain\Payment\PaymentRejectedEvent;
use App\Domain\Payment\PaymentStatus;
use PHPUnit\Framework\TestCase;

final class PaymentTest extends TestCase
{
    public function testPartialRefundsAddUpToFullRefund(): void
    {
        $payment = $this->capturedPayment();

        $payment->refund('re_1', new Money(2000, 'EUR'), new \DateTimeImmutable());
        self::assertSame(PaymentStatus::PartiallyRefunded, $payment->status());

        $payment->refund('re_2', new Money(3000, 'EUR'), new \DateTimeImmutable());
        self::assertSame(PaymentStatus::Refunded, $payment->status());
        self::assertSame(5000, $payment->refundedAmount());
    }

    public function testSameRefundIsCountedOnce(): void
    {
        $payment = $this->capturedPayment();

        $payment->refund('re_1', new Money(2000, 'EUR'), new \DateTimeImmutable());
        $payment->refund('re_1', new Money(2000, 'EUR'), new \DateTimeImmutable());

        self::assertSame(2000, $payment->refundedAmount());
    }

    public function testRefundCannotExceedWhatIsLeft(): void
    {
        $payment = $this->capturedPayment();
        $payment->refund('re_1', new Money(4000, 'EUR'), new \DateTimeImmutable());

        $this->expectException(PaymentRejectedEvent::class);
        $payment->refund('re_2', new Money(1001, 'EUR'), new \DateTimeImmutable());
    }

    public function testRefundInAnotherCurrencyIsRejected(): void
    {
        $this->expectException(PaymentRejectedEvent::class);
        $this->capturedPayment()->refund('re_1', new Money(100, 'USD'), new \DateTimeImmutable());
    }

    public function testRefundBeforeCaptureHasToWait(): void
    {
        $this->expectException(PaymentNotReady::class);
        $this->pendingPayment()->refund('re_1', new Money(100, 'EUR'), new \DateTimeImmutable());
    }

    public function testCaptureWithAnotherAmountIsRejected(): void
    {
        $this->expectException(PaymentRejectedEvent::class);
        $this->pendingPayment()->capture(new Money(4999, 'EUR'));
    }

    public function testLateFailureDoesNotUndoCapture(): void
    {
        $payment = $this->capturedPayment();
        $payment->fail();

        self::assertSame(PaymentStatus::Captured, $payment->status());
    }

    public function testRepeatedCaptureDoesNotUndoRefund(): void
    {
        $payment = $this->capturedPayment();
        $payment->refund('re_1', new Money(5000, 'EUR'), new \DateTimeImmutable());
        $payment->capture(new Money(5000, 'EUR'));

        self::assertSame(PaymentStatus::Refunded, $payment->status());
    }

    private function pendingPayment(): Payment
    {
        return new Payment('checkoutcom', 'pay_1', new Money(5000, 'EUR'));
    }

    private function capturedPayment(): Payment
    {
        $payment = $this->pendingPayment();
        $payment->capture(new Money(5000, 'EUR'));

        return $payment;
    }
}
