<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Application\Webhook\InvalidPayload;
use App\Domain\Payment\Money;
use Symfony\Component\Intl\Currencies;

/**
 * Typed access to JSON we did not write ourselves.
 */
final readonly class Payload
{
    /** Database columns hold 100 characters, and some gateways add a prefix. */
    private const int MAX_IDENTIFIER_LENGTH = 80;

    /**
     * @param array<mixed> $data
     */
    private function __construct(private array $data)
    {
    }

    public static function fromJson(string $json): self
    {
        try {
            $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new InvalidPayload('Body is not valid JSON.', previous: $error);
        }

        return new self(is_array($data) ? $data : throw new InvalidPayload('Body must be a JSON object.'));
    }

    public function text(string $field): string
    {
        $value = $this->data[$field] ?? null;

        if (! is_string($value) || $value === '') {
            throw new InvalidPayload("Field \"{$field}\" must be a non-empty string.");
        }

        return $value;
    }

    public function identifier(string $field): string
    {
        $value = $this->text($field);

        if (strlen($value) > self::MAX_IDENTIFIER_LENGTH) {
            throw new InvalidPayload("Field \"{$field}\" is too long for an id.");
        }

        return $value;
    }

    public function optionalText(string $field): string
    {
        $value = $this->data[$field] ?? '';

        return is_string($value) ? $value : throw new InvalidPayload("Field \"{$field}\" must be a string.");
    }

    public function integer(string $field): int
    {
        $value = $this->data[$field] ?? null;

        return is_int($value) ? $value : throw new InvalidPayload("Field \"{$field}\" must be an integer.");
    }

    public function object(string $field): self
    {
        $value = $this->data[$field] ?? null;

        return new self(is_array($value) ? $value : throw new InvalidPayload("Field \"{$field}\" must be an object."));
    }

    /**
     * @return list<self> empty when the field is missing
     */
    public function objects(string $field): array
    {
        $objects = [];

        foreach ($this->has($field) ? $this->object($field)->data : [] as $value) {
            $objects[] = new self(is_array($value) ? $value : throw new InvalidPayload("Field \"{$field}\" must be a list of objects."));
        }

        return $objects;
    }

    public function has(string $field): bool
    {
        return isset($this->data[$field]);
    }

    public function toJson(): string
    {
        return json_encode($this->data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * For providers that send amounts in minor units, such as 1050.
     */
    public function minorAmount(string $amountField, string $currencyField): Money
    {
        return $this->money($this->integer($amountField), $this->text($currencyField));
    }

    /**
     * For providers that send amounts as text, such as "10.50". Floats are avoided on purpose.
     */
    public function decimalAmount(string $amountField, string $currencyField): Money
    {
        $amount = $this->text($amountField);
        $currency = $this->text($currencyField);
        $digits = Currencies::exists($currency)
            ? Currencies::getFractionDigits($currency)
            : throw new InvalidPayload("Unknown currency \"{$currency}\".");

        if (preg_match('/^(\d{1,12})(?:\.(\d+))?$/D', $amount, $matches) !== 1) {
            throw new InvalidPayload("Amount \"{$amount}\" is not a decimal number.");
        }

        $fraction = rtrim($matches[2] ?? '', '0');

        if (strlen($fraction) > $digits) {
            throw new InvalidPayload("Amount \"{$amount}\" is too precise for {$currency}.");
        }

        return $this->money((int) ($matches[1].str_pad($fraction, $digits, '0')), $currency);
    }

    private function money(int $amount, string $currency): Money
    {
        try {
            return new Money($amount, $currency);
        } catch (\InvalidArgumentException $error) {
            throw new InvalidPayload($error->getMessage(), previous: $error);
        }
    }
}
