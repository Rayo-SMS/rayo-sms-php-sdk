<?php

declare(strict_types=1);

namespace Rayo\SmsSdk\Models;

use ArrayAccess;
use JsonSerializable;
use Rayo\SmsSdk\Exceptions\RayoException;

/**
 * One page of credit orders returned by `GET /v1/sms_credit_sales`.
 */
class SmsCreditSalesResponse implements ArrayAccess, JsonSerializable
{
    private string $requestId;
    private string $timeZone;
    /** @var SmsCreditSale[] */
    private array $smsCreditSales;
    private int $limit;
    private string $sort;
    private bool $hasMore;
    private ?string $nextCursor;
    /** @var array<string, mixed> */
    private array $rawData;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(array $data)
    {
        $this->rawData = $data;
        $this->requestId = isset($data['requestId']) ? (string) $data['requestId'] : '';
        $this->timeZone = isset($data['timeZone']) ? (string) $data['timeZone'] : '';

        $this->smsCreditSales = [];
        if (isset($data['smsCreditSales']) && is_array($data['smsCreditSales'])) {
            foreach ($data['smsCreditSales'] as $row) {
                if (is_array($row)) {
                    $this->smsCreditSales[] = SmsCreditSale::fromArray($row);
                }
            }
        }

        $pagination = isset($data['pagination']) && is_array($data['pagination']) ? $data['pagination'] : [];
        $this->limit = isset($pagination['limit']) ? (int) $pagination['limit'] : 0;
        $this->sort = isset($pagination['sort']) ? (string) $pagination['sort'] : '';
        $this->nextCursor = isset($pagination['nextCursor']) && $pagination['nextCursor'] !== ''
            ? (string) $pagination['nextCursor']
            : null;
        $this->hasMore = isset($pagination['hasMore'])
            ? (bool) $pagination['hasMore']
            : $this->nextCursor !== null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data);
    }

    public function getRequestId(): string
    {
        return $this->requestId;
    }

    /**
     * The IANA time zone of your account, used for the `...InUserTimeZone` timestamps.
     */
    public function getTimeZone(): string
    {
        return $this->timeZone;
    }

    /**
     * @return SmsCreditSale[]
     */
    public function getSmsCreditSales(): array
    {
        return $this->smsCreditSales;
    }

    /**
     * The maximum number of orders in a page.
     */
    public function getLimit(): int
    {
        return $this->limit;
    }

    /**
     * The sort of this page: SmsCreditSalesQuery::SORT_ASC or SmsCreditSalesQuery::SORT_DESC.
     */
    public function getSort(): string
    {
        return $this->sort;
    }

    public function hasMore(): bool
    {
        return $this->hasMore;
    }

    /**
     * The cursor for the next page, or null on the last page. Treat it as opaque.
     */
    public function getNextCursor(): ?string
    {
        return $this->nextCursor;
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
        throw new RayoException('SmsCreditSalesResponse is immutable.');
    }

    /**
     * @param mixed $offset
     * @throws RayoException
     */
    #[\ReturnTypeWillChange]
    public function offsetUnset($offset): void
    {
        throw new RayoException('SmsCreditSalesResponse is immutable.');
    }
}
