<?php

declare(strict_types=1);

namespace Rayo\SmsSdk\Models;

use ArrayAccess;
use JsonSerializable;
use Rayo\SmsSdk\Exceptions\RayoException;

/**
 * One outgoing SMS message of `GET /v1/messages`, with its delivery status.
 */
class Message implements ArrayAccess, JsonSerializable
{
    private string $id;
    private ?string $smsServerRequestId;
    private ?string $smsRequestScheduleId;
    private ?string $clientRequestId;
    private string $senderId;
    private string $mobileNumber;
    private ?string $message;
    private bool $masked;
    private string $status;
    private ?string $errorDescription;
    private float $credits;
    private string $createdAtUtc;
    private string $createdAtInUserTimeZone;
    private string $lastStatusUpdatedAtUtc;
    private string $lastStatusUpdatedAtInUserTimeZone;
    /** @var array<string, mixed> */
    private array $rawData;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(array $data)
    {
        $this->rawData = $data;
        $this->id = isset($data['id']) ? (string) $data['id'] : '';
        $this->smsServerRequestId = isset($data['smsServerRequestId']) ? (string) $data['smsServerRequestId'] : null;
        $this->smsRequestScheduleId = isset($data['smsRequestScheduleId'])
            ? (string) $data['smsRequestScheduleId']
            : null;
        $this->clientRequestId = isset($data['clientRequestId']) ? (string) $data['clientRequestId'] : null;
        $this->senderId = isset($data['senderId']) ? (string) $data['senderId'] : '';
        $this->mobileNumber = isset($data['mobileNumber']) ? (string) $data['mobileNumber'] : '';
        $this->message = isset($data['message']) ? (string) $data['message'] : null;
        $this->masked = isset($data['masked']) && (bool) $data['masked'];
        $this->status = isset($data['status']) ? (string) $data['status'] : '';
        $this->errorDescription = isset($data['errorDescription']) ? (string) $data['errorDescription'] : null;
        $this->credits = isset($data['credits']) ? (float) $data['credits'] : 0.0;
        $this->createdAtUtc = isset($data['createdAtUtc']) ? (string) $data['createdAtUtc'] : '';
        $this->createdAtInUserTimeZone = isset($data['createdAtInUserTimeZone'])
            ? (string) $data['createdAtInUserTimeZone']
            : '';
        $this->lastStatusUpdatedAtUtc = isset($data['lastStatusUpdatedAtUtc'])
            ? (string) $data['lastStatusUpdatedAtUtc']
            : '';
        $this->lastStatusUpdatedAtInUserTimeZone = isset($data['lastStatusUpdatedAtInUserTimeZone'])
            ? (string) $data['lastStatusUpdatedAtInUserTimeZone']
            : '';
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data);
    }

    /**
     * Unique identifier of the message. The delivery status callback sends it as `internalSmsOutDeliveryId`.
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Identifier of the request that sent the message, as returned by sendSms() and sent by the
     * delivery status callback. Null for some messages sent before June 2016, which have no request on record.
     */
    public function getSmsServerRequestId(): ?string
    {
        return $this->smsServerRequestId;
    }

    /**
     * Identifier of the schedule that sent the message, or null if it was not scheduled.
     */
    public function getSmsRequestScheduleId(): ?string
    {
        return $this->smsRequestScheduleId;
    }

    /**
     * The identifier you gave when you sent the message, or null if you gave none.
     */
    public function getClientRequestId(): ?string
    {
        return $this->clientRequestId;
    }

    /**
     * The label that the SMS was sent from, as it was given in `fromLabel`. To find its sender id, compare it with
     * SenderId::getLabel(), not with SenderId::getId(), and ignore the letter case, as the API does.
     */
    public function getSenderId(): string
    {
        return $this->senderId;
    }

    /**
     * The mobile number that the SMS was sent to. When the API couldn't send to it, because it isn't valid or its
     * country is not supported, it is as you gave it, without spaces and punctuation, so it can start with `+` or `00`.
     */
    public function getMobileNumber(): string
    {
        return $this->mobileNumber;
    }

    /**
     * Whether the response carries the text of the message: only when the query set `returnMessageContent` to true.
     */
    public function hasMessageContent(): bool
    {
        return array_key_exists('message', $this->rawData);
    }

    /**
     * The text of the message, or a row of `*` once it has been masked. Null unless the query set
     * `returnMessageContent` to true.
     */
    public function getMessage(): ?string
    {
        return $this->message;
    }

    /**
     * Whether the text of the message has been masked. Always false unless the query set
     * `returnMessageContent` to true.
     */
    public function isMasked(): bool
    {
        return $this->masked;
    }

    /**
     * One of the DeliveryStatus constants.
     */
    public function getStatus(): string
    {
        return $this->status;
    }

    public function getErrorDescription(): ?string
    {
        return $this->errorDescription;
    }

    /**
     * The credits charged for the message. A message is charged once it has been sent out
     * (sent, delivered, not_delivered, unknown_delivery); before that, or if it could not be sent, it is 0.
     */
    public function getCredits(): float
    {
        return $this->credits;
    }

    /**
     * When the message was created, as a UTC RFC 3339 timestamp. `sort`, `dateFrom` and `dateTo` use this.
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
     * When the status last changed, as a UTC RFC 3339 timestamp.
     */
    public function getLastStatusUpdatedAtUtc(): string
    {
        return $this->lastStatusUpdatedAtUtc;
    }

    public function getLastStatusUpdatedAtInUserTimeZone(): string
    {
        return $this->lastStatusUpdatedAtInUserTimeZone;
    }

    public function isDelivered(): bool
    {
        return $this->status === DeliveryStatus::DELIVERED;
    }

    public function isFinalStatus(): bool
    {
        return DeliveryStatus::isFinal($this->status);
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
        throw new RayoException('Message is immutable.');
    }

    /**
     * @param mixed $offset
     * @throws RayoException
     */
    #[\ReturnTypeWillChange]
    public function offsetUnset($offset): void
    {
        throw new RayoException('Message is immutable.');
    }
}
