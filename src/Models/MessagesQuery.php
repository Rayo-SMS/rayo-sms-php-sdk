<?php

declare(strict_types=1);

namespace Rayo\SmsSdk\Models;

use DateTimeInterface;
use JsonSerializable;
use Rayo\SmsSdk\Exceptions\RayoException;
use Rayo\SmsSdk\Support\ListQuery;

/**
 * Query parameters of `GET /v1/messages`. Every parameter is optional, and the filters combine:
 * a message is returned only when it matches every filter that is set.
 *
 * The window includes `dateFrom` and excludes `dateTo`, so the `dateTo` of one period
 * can be the `dateFrom` of the next without returning a message twice.
 *
 * The constructor has many optional parameters: pass them by name, e.g.
 * `new MessagesQuery(sort: MessagesQuery::SORT_DESC, status: [DeliveryStatus::NOT_DELIVERED])`.
 */
class MessagesQuery implements JsonSerializable
{
    public const SORT_ASC = ListQuery::SORT_ASC;
    public const SORT_DESC = ListQuery::SORT_DESC;
    public const MIN_LIMIT = 1;
    public const MAX_LIMIT = 100;
    public const MAX_SMS_SERVER_REQUEST_IDS = 100;

    private const ALLOWED_FIELDS = [
        'sort',
        'limit',
        'dateFrom',
        'dateTo',
        'status',
        'mobileNumber',
        'clientRequestId',
        'smsServerRequestId',
        'smsRequestScheduleId',
        'returnMessageContent',
        'cursor',
    ];
    private const MOBILE_NUMBER_PATTERN = '/\A\+?[0-9]{1,50}\z/';

    private ?string $sort;
    private ?int $limit;
    private ?string $dateFrom;
    private ?string $dateTo;
    /** @var string[]|null */
    private ?array $status;
    private ?string $mobileNumber;
    private ?string $clientRequestId;
    /** @var string[]|null */
    private ?array $smsServerRequestId;
    private ?string $smsRequestScheduleId;
    private ?bool $returnMessageContent;
    private ?string $cursor;

    /**
     * @param string|null $sort 'asc' (the server's default) for the oldest messages first, 'desc' for the newest first.
     * @param int|null $limit The maximum number of messages in a page, from 1 to 100 (the server's default is 25).
     * @param DateTimeInterface|string|null $dateFrom Only messages created at or after this moment
     *                                                (RFC 3339 with offset).
     * @param DateTimeInterface|string|null $dateTo Only messages created before this moment (RFC 3339 with offset).
     * @param string[]|string|null $status Only messages in one of these DeliveryStatus values: an array, or a
     *                                     comma-separated string.
     * @param string|null $mobileNumber Only messages sent to a mobile number that ends with these digits
     *                                  (optionally after a '+').
     * @param string|null $clientRequestId Only messages whose clientRequestId is exactly this value (case-sensitive).
     * @param string[]|string|null $smsServerRequestId Only messages of these requests: up to 100 smsServerRequestIds,
     *                                                 as an array or a comma-separated string.
     * @param string|null $smsRequestScheduleId Only messages sent by this schedule.
     * @param bool|null $returnMessageContent true to also return the text of each message and whether it has been
     *                                        masked; false or null (the server's default) to leave both out.
     * @param string|null $cursor The `pagination.nextCursor` of the previous page; null for the first page.
     * @throws RayoException
     */
    public function __construct(
        ?string $sort = null,
        ?int $limit = null,
        $dateFrom = null,
        $dateTo = null,
        $status = null,
        ?string $mobileNumber = null,
        ?string $clientRequestId = null,
        $smsServerRequestId = null,
        ?string $smsRequestScheduleId = null,
        ?bool $returnMessageContent = null,
        ?string $cursor = null
    ) {
        $this->sort = ListQuery::normalizeSort($sort);
        $this->limit = self::normalizeLimit($limit);
        $this->dateFrom = ListQuery::normalizeDateTime($dateFrom, 'dateFrom');
        $this->dateTo = ListQuery::normalizeDateTime($dateTo, 'dateTo');
        ListQuery::assertWindow($this->dateFrom, $this->dateTo);
        $this->status = self::normalizeStatus($status);
        $this->mobileNumber = self::normalizeMobileNumber($mobileNumber);
        $this->clientRequestId = self::normalizeClientRequestId($clientRequestId);
        $this->smsServerRequestId = self::normalizeSmsServerRequestId($smsServerRequestId);
        $this->smsRequestScheduleId = self::normalizeSmsRequestScheduleId($smsRequestScheduleId);
        $this->returnMessageContent = $returnMessageContent;
        $this->cursor = ListQuery::normalizeCursor($cursor);
    }

    /**
     * @param array<string, mixed> $data Keys: sort, limit, dateFrom, dateTo, status, mobileNumber, clientRequestId,
     *                                   smsServerRequestId, smsRequestScheduleId, returnMessageContent, cursor.
     * @throws RayoException
     */
    public static function fromArray(array $data): self
    {
        ListQuery::assertKnownFields($data, self::ALLOWED_FIELDS, 'messages');
        ListQuery::assertStringFields($data, [
            'sort',
            'mobileNumber',
            'clientRequestId',
            'smsRequestScheduleId',
            'cursor',
        ]);

        if (isset($data['limit']) && !is_int($data['limit'])) {
            throw new RayoException("The 'limit' field must be an integer.");
        }

        if (isset($data['returnMessageContent']) && !is_bool($data['returnMessageContent'])) {
            throw new RayoException("The 'returnMessageContent' field must be a boolean.");
        }

        return new self(
            $data['sort'] ?? null,
            $data['limit'] ?? null,
            $data['dateFrom'] ?? null,
            $data['dateTo'] ?? null,
            $data['status'] ?? null,
            $data['mobileNumber'] ?? null,
            $data['clientRequestId'] ?? null,
            $data['smsServerRequestId'] ?? null,
            $data['smsRequestScheduleId'] ?? null,
            $data['returnMessageContent'] ?? null,
            $data['cursor'] ?? null
        );
    }

    /**
     * Return a copy of this query that asks for the page at the given cursor, keeping
     * the same sort and filters as the API requires.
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

    public function getDateFrom(): ?string
    {
        return $this->dateFrom;
    }

    public function getDateTo(): ?string
    {
        return $this->dateTo;
    }

    /**
     * @return string[]|null
     */
    public function getStatus(): ?array
    {
        return $this->status;
    }

    public function getMobileNumber(): ?string
    {
        return $this->mobileNumber;
    }

    public function getClientRequestId(): ?string
    {
        return $this->clientRequestId;
    }

    /**
     * @return string[]|null
     */
    public function getSmsServerRequestId(): ?array
    {
        return $this->smsServerRequestId;
    }

    public function getSmsRequestScheduleId(): ?string
    {
        return $this->smsRequestScheduleId;
    }

    public function getReturnMessageContent(): ?bool
    {
        return $this->returnMessageContent;
    }

    public function getCursor(): ?string
    {
        return $this->cursor;
    }

    /**
     * The query string parameters, leaving out the ones that are not set. Lists are joined
     * with commas and booleans are written as 'true' or 'false', as the API expects.
     *
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return array_filter([
            'sort'                 => $this->sort,
            'limit'                => $this->limit !== null ? (string) $this->limit : null,
            'dateFrom'             => $this->dateFrom,
            'dateTo'               => $this->dateTo,
            'status'               => $this->status !== null ? implode(',', $this->status) : null,
            'mobileNumber'         => $this->mobileNumber,
            'clientRequestId'      => $this->clientRequestId,
            'smsServerRequestId'   => $this->smsServerRequestId !== null
                ? implode(',', $this->smsServerRequestId)
                : null,
            'smsRequestScheduleId' => $this->smsRequestScheduleId,
            'returnMessageContent' => $this->returnMessageContent !== null
                ? ($this->returnMessageContent ? 'true' : 'false')
                : null,
            'cursor'               => $this->cursor,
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
    private static function normalizeLimit(?int $limit): ?int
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
     * @param mixed $status
     * @return string[]|null
     * @throws RayoException
     */
    private static function normalizeStatus($status): ?array
    {
        $statuses = self::normalizeList($status, 'status');
        if ($statuses === null) {
            return null;
        }

        foreach ($statuses as $value) {
            if (!in_array($value, DeliveryStatus::all(), true)) {
                throw new RayoException(sprintf(
                    "The 'status' field must hold only delivery statuses (%s); got '%s'.",
                    implode(', ', DeliveryStatus::all()),
                    $value
                ));
            }
        }

        return $statuses;
    }

    /**
     * @throws RayoException
     */
    private static function normalizeMobileNumber(?string $mobileNumber): ?string
    {
        if ($mobileNumber === null) {
            return null;
        }

        $trimmed = trim($mobileNumber);
        if (!preg_match(self::MOBILE_NUMBER_PATTERN, $trimmed)) {
            throw new RayoException("The 'mobileNumber' field must be digits, optionally after a '+'.");
        }

        return $trimmed;
    }

    /**
     * Kept as given: the server matches it exactly.
     *
     * @throws RayoException
     */
    private static function normalizeClientRequestId(?string $clientRequestId): ?string
    {
        if ($clientRequestId !== null && trim($clientRequestId) === '') {
            throw new RayoException("The 'clientRequestId' field cannot be empty.");
        }

        return $clientRequestId;
    }

    /**
     * @param mixed $smsServerRequestId
     * @return string[]|null
     * @throws RayoException
     */
    private static function normalizeSmsServerRequestId($smsServerRequestId): ?array
    {
        $ids = self::normalizeList($smsServerRequestId, 'smsServerRequestId');
        if ($ids !== null && count($ids) > self::MAX_SMS_SERVER_REQUEST_IDS) {
            throw new RayoException(sprintf(
                "The 'smsServerRequestId' field can hold at most %d ids.",
                self::MAX_SMS_SERVER_REQUEST_IDS
            ));
        }

        return $ids;
    }

    /**
     * @throws RayoException
     */
    private static function normalizeSmsRequestScheduleId(?string $smsRequestScheduleId): ?string
    {
        if ($smsRequestScheduleId === null) {
            return null;
        }

        $trimmed = trim($smsRequestScheduleId);
        if ($trimmed === '') {
            throw new RayoException("The 'smsRequestScheduleId' field cannot be empty.");
        }

        return $trimmed;
    }

    /**
     * Turn an array of strings, or a comma-separated string, into a list of trimmed, non-empty values.
     *
     * @param mixed $value
     * @return string[]|null
     * @throws RayoException
     */
    private static function normalizeList($value, string $field): ?array
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value)) {
            $value = explode(',', $value);
        }

        if (!is_array($value) || $value === []) {
            throw new RayoException(sprintf(
                "The '%s' field must be a non-empty array of strings or a comma-separated string.",
                $field
            ));
        }

        $items = [];
        foreach ($value as $item) {
            if (!is_string($item) || trim($item) === '') {
                throw new RayoException(sprintf("The '%s' field cannot hold empty or non-string values.", $field));
            }
            $items[] = trim($item);
        }

        return $items;
    }
}
