<?php

declare(strict_types=1);

namespace Rayo\SmsSdk\Models;

use DateTimeImmutable;
use DateTimeInterface;
use JsonSerializable;
use Rayo\SmsSdk\Exceptions\RayoException;
use Rayo\SmsSdk\Support\Rfc3339;

/**
 * Query parameters of `GET /v1/sms_credit_sales`. Every parameter is optional.
 *
 * The window includes `dateFrom` and excludes `dateTo`, so the `dateTo` of one period
 * can be the `dateFrom` of the next without returning an order twice.
 */
class SmsCreditSalesQuery implements JsonSerializable
{
    public const SORT_ASC = 'asc';
    public const SORT_DESC = 'desc';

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
        $this->sort = self::normalizeSort($sort);
        $this->dateFrom = self::normalizeDateTime($dateFrom, 'dateFrom');
        $this->dateTo = self::normalizeDateTime($dateTo, 'dateTo');
        $this->cursor = self::normalizeCursor($cursor);

        if (
            $this->dateFrom !== null
            && $this->dateTo !== null
            && new DateTimeImmutable($this->dateFrom) >= new DateTimeImmutable($this->dateTo)
        ) {
            throw new RayoException("The 'dateFrom' field must be before 'dateTo'.");
        }
    }

    /**
     * @param array<string, mixed> $data Keys: sort, dateFrom, dateTo, cursor.
     * @throws RayoException
     */
    public static function fromArray(array $data): self
    {
        $unexpectedFields = array_values(array_diff(array_keys($data), self::ALLOWED_FIELDS));
        if ($unexpectedFields !== []) {
            throw new RayoException(sprintf(
                'Unexpected SMS credit sales query field%s: %s.',
                count($unexpectedFields) === 1 ? '' : 's',
                implode(', ', $unexpectedFields)
            ));
        }

        foreach (['sort', 'cursor'] as $field) {
            if (isset($data[$field]) && !is_string($data[$field])) {
                throw new RayoException(sprintf("The '%s' field must be a string.", $field));
            }
        }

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
        $copy->cursor = self::normalizeCursor($cursor);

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

    /**
     * @throws RayoException
     */
    private static function normalizeSort(?string $sort): ?string
    {
        if ($sort === null) {
            return null;
        }

        $trimmed = trim($sort);
        if ($trimmed !== self::SORT_ASC && $trimmed !== self::SORT_DESC) {
            throw new RayoException("The 'sort' field must be 'asc' or 'desc'.");
        }

        return $trimmed;
    }

    /**
     * @param mixed $value
     * @throws RayoException
     */
    private static function normalizeDateTime($value, string $field): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof DateTimeInterface) {
            return Rfc3339::format($value);
        }

        if (is_string($value) && Rfc3339::isValid(trim($value))) {
            return trim($value);
        }

        throw new RayoException(sprintf(
            "The '%s' field must be an RFC 3339 date-time with an offset (e.g. 2026-12-01T00:00:00+02:00) or a DateTimeInterface.",
            $field
        ));
    }

    /**
     * @throws RayoException
     */
    private static function normalizeCursor(?string $cursor): ?string
    {
        if ($cursor === null) {
            return null;
        }

        $trimmed = trim($cursor);
        if ($trimmed === '') {
            throw new RayoException("The 'cursor' field cannot be empty. Omit it to get the first page.");
        }

        return $trimmed;
    }
}
