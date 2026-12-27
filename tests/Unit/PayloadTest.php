<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Application\Webhook\InvalidPayload;
use App\Infrastructure\Payload;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PayloadTest extends TestCase
{
    #[DataProvider('amounts')]
    public function testDecimalAmountBecomesMinorUnits(string $value, string $currency, int $expected): void
    {
        self::assertSame($expected, $this->payload($value, $currency)->decimalAmount('value', 'currency')->amount);
    }

    /**
     * @return iterable<array{string, string, int}>
     */
    public static function amounts(): iterable
    {
        yield ['10.50', 'EUR', 1050];
        yield ['10.5', 'EUR', 1050];
        yield ['19.99', 'EUR', 1999];
        yield ['500', 'JPY', 500];
        yield ['1.234', 'KWD', 1234];
    }

    #[DataProvider('invalidAmounts')]
    public function testInvalidAmountIsRejected(string $value, string $currency): void
    {
        $this->expectException(InvalidPayload::class);
        $this->payload($value, $currency)->decimalAmount('value', 'currency');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidAmounts(): iterable
    {
        yield 'too precise' => ['10.505', 'EUR'];
        yield 'negative' => ['-1.00', 'EUR'];
        yield 'not a number' => ['ten', 'EUR'];
        yield 'unknown currency' => ['1.00', 'ABC'];
    }

    private function payload(string $value, string $currency): Payload
    {
        return Payload::fromJson(json_encode(['value' => $value, 'currency' => $currency], \JSON_THROW_ON_ERROR));
    }
}
