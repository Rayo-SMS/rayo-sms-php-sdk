<?php

declare(strict_types=1);

namespace Rayo\SmsSdk\Models;

use ArrayAccess;
use JsonSerializable;
use Rayo\SmsSdk\Exceptions\RayoException;

/**
 * One page of sender ids returned by `GET /v1/sender_ids`.
 */
class SenderIdsResponse implements ArrayAccess, JsonSerializable
{
    private string $requestId;
    private string $timeZone;
    /** @var SenderId[] */
    private array $senderIds;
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

        $this->senderIds = [];
        if (isset($data['senderIds']) && is_array($data['senderIds'])) {
            foreach ($data['senderIds'] as $row) {
                if (is_array($row)) {
                    $this->senderIds[] = SenderId::fromArray($row);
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
     * @return SenderId[]
     */
    public function getSenderIds(): array
    {
        return $this->senderIds;
    }

    /**
     * The maximum number of sender ids in a page: the query's limit, or the server's default of 25.
     */
    public function getLimit(): int
    {
        return $this->limit;
    }

    /**
     * The sort of this page: SenderIdsQuery::SORT_ASC or SenderIdsQuery::SORT_DESC.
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
        throw new RayoException('SenderIdsResponse is immutable.');
    }

    /**
     * @param mixed $offset
     * @throws RayoException
     */
    #[\ReturnTypeWillChange]
    public function offsetUnset($offset): void
    {
        throw new RayoException('SenderIdsResponse is immutable.');
    }
}
