<?php

declare(strict_types=1);

namespace Rayo\SmsSdk\Models;

use ArrayAccess;
use JsonSerializable;
use Rayo\SmsSdk\Exceptions\RayoException;

/**
 * One credit order (SMS credit sale) of `GET /v1/sms_credit_sales`.
 */
class SmsCreditSale implements ArrayAccess, JsonSerializable
{
    public const PAYMENT_METHOD_CREDIT_OR_DEBIT_CARD = 'credit_or_debit_card';
    public const PAYMENT_METHOD_BANK_DEPOSIT = 'bank_deposit';
    public const PAYMENT_METHOD_UNKNOWN = 'unknown';

    private string $id;
    private float $amount;
    private int $vatPercentage;
    private float $vatAmount;
    private float $amountPaid;
    private string $currency;
    private int $numberOfCredits;
    private string $paymentMethod;
    private bool $acknowledged;
    private string $soldAtUtc;
    private string $soldAtInUserTimeZone;
    private string $createdAtUtc;
    private string $createdAtInUserTimeZone;
    private ?string $sourceSmsCreditSaleId;
    /** @var array<string, mixed> */
    private array $rawData;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(array $data)
    {
        $this->rawData = $data;
        $this->id = isset($data['id']) ? (string) $data['id'] : '';
        $this->amount = isset($data['amount']) ? (float) $data['amount'] : 0.0;
        $this->vatPercentage = isset($data['vatPercentage']) ? (int) $data['vatPercentage'] : 0;
        $this->vatAmount = isset($data['vatAmount']) ? (float) $data['vatAmount'] : 0.0;
        $this->amountPaid = isset($data['amountPaid']) ? (float) $data['amountPaid'] : 0.0;
        $this->currency = isset($data['currency']) ? (string) $data['currency'] : '';
        $this->numberOfCredits = isset($data['numberOfCredits']) ? (int) $data['numberOfCredits'] : 0;
        $this->paymentMethod = isset($data['paymentMethod']) ? (string) $data['paymentMethod'] : '';
        $this->acknowledged = isset($data['acknowledged']) && (bool) $data['acknowledged'];
        $this->soldAtUtc = isset($data['soldAtUtc']) ? (string) $data['soldAtUtc'] : '';
        $this->soldAtInUserTimeZone = isset($data['soldAtInUserTimeZone']) ? (string) $data['soldAtInUserTimeZone'] : '';
        $this->createdAtUtc = isset($data['createdAtUtc']) ? (string) $data['createdAtUtc'] : '';
        $this->createdAtInUserTimeZone = isset($data['createdAtInUserTimeZone']) ? (string) $data['createdAtInUserTimeZone'] : '';
        $this->sourceSmsCreditSaleId = isset($data['sourceSmsCreditSaleId']) ? (string) $data['sourceSmsCreditSaleId'] : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data);
    }

    public function getId(): string
    {
        return $this->id;
    }

    /**
     * The amount, excluding VAT.
     */
    public function getAmount(): float
    {
        return $this->amount;
    }

    /**
     * The VAT rate of the order, from 0 to 100, fixed when the order was registered.
     */
    public function getVatPercentage(): int
    {
        return $this->vatPercentage;
    }

    public function getVatAmount(): float
    {
        return $this->vatAmount;
    }

    /**
     * The amount including VAT: getAmount() plus getVatAmount().
     */
    public function getAmountPaid(): float
    {
        return $this->amountPaid;
    }

    /**
     * ISO 4217 code of the currency of the amounts.
     */
    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getNumberOfCredits(): int
    {
        return $this->numberOfCredits;
    }

    /**
     * One of the PAYMENT_METHOD_* constants.
     */
    public function getPaymentMethod(): string
    {
        return $this->paymentMethod;
    }

    public function isAcknowledged(): bool
    {
        return $this->acknowledged;
    }

    /**
     * When the order was sold, as a UTC RFC 3339 timestamp. `dateFrom` and `dateTo` filter on this.
     */
    public function getSoldAtUtc(): string
    {
        return $this->soldAtUtc;
    }

    public function getSoldAtInUserTimeZone(): string
    {
        return $this->soldAtInUserTimeZone;
    }

    /**
     * When the order was created, as a UTC RFC 3339 timestamp. `sort` orders by this.
     */
    public function getCreatedAtUtc(): string
    {
        return $this->createdAtUtc;
    }

    public function getCreatedAtInUserTimeZone(): string
    {
        return $this->createdAtInUserTimeZone;
    }

    /**
     * Only for brand owners: for an order that records credits transferred from your balance
     * to one of your users, the id of that user's order. Null for your own orders, and always
     * null for accounts that are not brand owners.
     */
    public function getSourceSmsCreditSaleId(): ?string
    {
        return $this->sourceSmsCreditSaleId;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->rawData;
    }

    /**
     * @return array<string, mixed>
     */
    #[\ReturnTypeWillChange]
    public function jsonSerialize(): array
    {
        return $this->rawData;
    }

    /**
     * @param mixed $offset
     */
    #[\ReturnTypeWillChange]
    public function offsetExists($offset): bool
    {
        return array_key_exists($offset, $this->rawData);
    }

    /**
     * @param mixed $offset
     * @return mixed
     */
    #[\ReturnTypeWillChange]
    public function offsetGet($offset)
    {
        return $this->rawData[$offset] ?? null;
    }

    /**
     * @param mixed $offset
     * @param mixed $value
     * @throws RayoException
     */
    #[\ReturnTypeWillChange]
    public function offsetSet($offset, $value): void
    {
        throw new RayoException('SmsCreditSale is immutable.');
    }

    /**
     * @param mixed $offset
     * @throws RayoException
     */
    #[\ReturnTypeWillChange]
    public function offsetUnset($offset): void
    {
        throw new RayoException('SmsCreditSale is immutable.');
    }
}
