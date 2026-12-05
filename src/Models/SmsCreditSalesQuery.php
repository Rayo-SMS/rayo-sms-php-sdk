<?php

declare(strict_types=1);

namespace Rayo\SmsSdk\Models;

use DateTimeInterface;
use JsonSerializable;
use Rayo\SmsSdk\Exceptions\RayoException;
use Rayo\SmsSdk\Support\ListQuery;

/**
 * Query parameters of `GET /v1/sms_credit_sales`. Every parameter is optional.
 *
 * The window includes `dateFrom` and excludes `dateTo`, so the `dateTo` of one period
 * can be the `dateFrom` of the next without returning an order twice.
 */
class SmsCreditSalesQuery implements JsonSerializable
{
    public const SORT_ASC = ListQuery::SORT_ASC;
    public const SORT_DESC = ListQuery::SORT_DESC;

    private const ALLOWED_FIELDS = ['sort', 'dateFrom', 'dateTo', 'cursor'];

    private ?string $sort;
    private ?string $dateFrom;
    private ?string $dateTo;
    private ?string $cursor;

    /**
     * @param string|null $sort 'asc' (the server's default) for the oldest orders first, 'desc' for the newest first.
     * @param DateTimeInterface|string|null $dateFrom Only orders sold at or after this moment (RFC 3339 with offset).
     * @param DateTimeInterface|string|null $dateTo Only orders sold before this moment (RFC 3339 with offset).
     * @param string|null $cursor The `pagination.nextCursor` of the previous page; null for the first page.
     * @throws RayoException
     */
    public function __construct(?string $sort = null, $dateFrom = null, $dateTo = null, ?string $cursor = null)
    {
        $this->sort = ListQuery::normalizeSort($sort);
        $this->dateFrom = ListQuery::normalizeDateTime($dateFrom, 'dateFrom');
        $this->dateTo = ListQuery::normalizeDateTime($dateTo, 'dateTo');
        $this->cursor = ListQuery::normalizeCursor($cursor);
        ListQuery::assertWindow($this->dateFrom, $this->dateTo);
    }

    /**
     * @param array<string, mixed> $data Keys: sort, dateFrom, dateTo, cursor.
     * @throws RayoException
     */
    public static function fromArray(array $data): self
    {
        ListQuery::assertKnownFields($data, self::ALLOWED_FIELDS, 'SMS credit sales');
        ListQuery::assertStringFields($data, ['sort', 'cursor']);

        return new self(
            $data['sort'] ?? null,
            $data['dateFrom'] ?? null,
            $data['dateTo'] ?? null,
            $data['cursor'] ?? null
        );
    }

    /**
     * Return a copy of this query that asks for the page at the given cursor, keeping
     * the same sort and date window as the API requires.
     *
     * @throws RayoException
     */
    public function withCursor(?string $cursor): self
    {
        $copy = clone $this;
        $copy->cursor = ListQuery::normalizeCursor($cursor);

        return $copy;
    }

    public function getSort(): ?string
    {
        return $this->sort;
    }

    public function getDateFrom(): ?string
    {
        return $this->dateFrom;
    }

    public function getDateTo(): ?string
    {
        return $this->dateTo;
    }

    public function getCursor(): ?string
    {
        return $this->cursor;
    }

    /**
     * The query string parameters, leaving out the ones that are not set.
     *
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return array_filter([
            'sort'     => $this->sort,
            'dateFrom' => $this->dateFrom,
            'dateTo'   => $this->dateTo,
            'cursor'   => $this->cursor,
        ], static fn (?string $value): bool => $value !== null);
    }

    /**
     * @return array<string, string>
     */
    #[\ReturnTypeWillChange]
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
