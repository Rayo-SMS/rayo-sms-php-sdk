<?php

declare(strict_types=1);

namespace Rayo\SmsSdk\Models;

use JsonSerializable;
use Rayo\SmsSdk\Exceptions\RayoException;
use Rayo\SmsSdk\Support\ListQuery;

/**
 * Query parameters of `GET /v1/sender_ids`. Every parameter is optional.
 */
class SenderIdsQuery implements JsonSerializable
{
    public const SORT_ASC = ListQuery::SORT_ASC;
    public const SORT_DESC = ListQuery::SORT_DESC;
    public const MIN_LIMIT = ListQuery::MIN_LIMIT;
    public const MAX_LIMIT = ListQuery::MAX_LIMIT;

    private const ALLOWED_FIELDS = ['sort', 'limit', 'usable', 'cursor'];

    private ?string $sort;
    private ?int $limit;
    private ?bool $usable;
    private ?string $cursor;

    /**
     * @param string|null $sort 'asc' (the server's default) for the oldest sender ids first, 'desc' for the newest
     *                          first.
     * @param int|null $limit The maximum number of sender ids in a page, from 1 to 100 (the server's default is 25).
     * @param bool|null $usable true for only the sender ids that you can send an SMS from, which are active and
     *                          confirmed; false for only the others; null for all of them.
     * @param string|null $cursor The `pagination.nextCursor` of the previous page; null for the first page.
     * @throws RayoException
     */
    public function __construct(
        ?string $sort = null,
        ?int $limit = null,
        ?bool $usable = null,
        ?string $cursor = null
    ) {
        $this->sort = ListQuery::normalizeSort($sort);
        $this->limit = ListQuery::normalizeLimit($limit);
        $this->usable = $usable;
        $this->cursor = ListQuery::normalizeCursor($cursor);
    }

    /**
     * @param array<string, mixed> $data Keys: sort, limit, usable, cursor.
     * @throws RayoException
     */
    public static function fromArray(array $data): self
    {
        ListQuery::assertKnownFields($data, self::ALLOWED_FIELDS, 'sender ids');
        ListQuery::assertStringFields($data, ['sort', 'cursor']);

        if (isset($data['limit']) && !is_int($data['limit'])) {
            throw new RayoException("The 'limit' field must be an integer.");
        }

        if (isset($data['usable']) && !is_bool($data['usable'])) {
            throw new RayoException("The 'usable' field must be a boolean.");
        }

        return new self(
            $data['sort'] ?? null,
            $data['limit'] ?? null,
            $data['usable'] ?? null,
            $data['cursor'] ?? null
        );
    }

    /**
     * Return a copy of this query that asks for the page at the given cursor, keeping
     * the same sort and `usable` as the API requires.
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

    public function getLimit(): ?int
    {
        return $this->limit;
    }

    public function getUsable(): ?bool
    {
        return $this->usable;
    }

    public function getCursor(): ?string
    {
        return $this->cursor;
    }

    /**
     * The query string parameters, leaving out the ones that are not set. `usable` is
     * written as 'true' or 'false', as the API expects.
     *
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return array_filter([
            'sort'   => $this->sort,
            'limit'  => $this->limit !== null ? (string) $this->limit : null,
            'usable' => $this->usable !== null ? ($this->usable ? 'true' : 'false') : null,
            'cursor' => $this->cursor,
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
