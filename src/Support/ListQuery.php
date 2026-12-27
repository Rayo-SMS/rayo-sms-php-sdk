<?php

declare(strict_types=1);

namespace Rayo\SmsSdk\Support;

use DateTimeImmutable;
use DateTimeInterface;
use Rayo\SmsSdk\Exceptions\RayoException;

/**
 * Validation of the parameters that the list endpoints share: the sort, the size of the page, the
 * date-time window (dateFrom included, dateTo excluded) and the opaque pagination cursor.
 *
 * @internal
 */
final class ListQuery
{
    public const SORT_ASC = 'asc';
    public const SORT_DESC = 'desc';
    public const MIN_LIMIT = 1;
    public const MAX_LIMIT = 100;

    private function __construct()
    {
    }

    /**
     * @throws RayoException
     */
    public static function normalizeSort(?string $sort): ?string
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
     * @throws RayoException
     */
    public static function normalizeLimit(?int $limit): ?int
    {
        if ($limit !== null && ($limit < self::MIN_LIMIT || $limit > self::MAX_LIMIT)) {
            throw new RayoException(sprintf(
                "The 'limit' field must be from %d to %d.",
                self::MIN_LIMIT,
                self::MAX_LIMIT
            ));
        }

        return $limit;
    }

    /**
     * @param mixed $value
     * @throws RayoException
     */
    public static function normalizeDateTime($value, string $field): ?string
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
    public static function assertWindow(?string $dateFrom, ?string $dateTo): void
    {
        if (
            $dateFrom !== null
            && $dateTo !== null
            && new DateTimeImmutable($dateFrom) >= new DateTimeImmutable($dateTo)
        ) {
            throw new RayoException("The 'dateFrom' field must be before 'dateTo'.");
        }
    }

    /**
     * @throws RayoException
     */
    public static function normalizeCursor(?string $cursor): ?string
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

    /**
     * Reject the keys of an associative array query that the endpoint does not take.
     *
     * @param array<string, mixed> $data
     * @param string[] $allowedFields
     * @throws RayoException
     */
    public static function assertKnownFields(array $data, array $allowedFields, string $queryName): void
    {
        $unexpectedFields = array_values(array_diff(array_keys($data), $allowedFields));
        if ($unexpectedFields !== []) {
            throw new RayoException(sprintf(
                'Unexpected %s query field%s: %s.',
                $queryName,
                count($unexpectedFields) === 1 ? '' : 's',
                implode(', ', $unexpectedFields)
            ));
        }
    }

    /**
     * @param array<string, mixed> $data
     * @param string[] $fields
     * @throws RayoException
     */
    public static function assertStringFields(array $data, array $fields): void
    {
        foreach ($fields as $field) {
            if (isset($data[$field]) && !is_string($data[$field])) {
                throw new RayoException(sprintf("The '%s' field must be a string.", $field));
            }
        }
    }
}
