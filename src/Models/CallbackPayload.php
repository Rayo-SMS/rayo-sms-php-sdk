<?php

declare(strict_types=1);

namespace Rayo\SmsSdk\Models;

use ArrayAccess;
use JsonSerializable;
use Rayo\SmsSdk\Exceptions\RayoException;

/**
 * The delivery status report that the server sends to your Callback URL, as the JSON body of a `POST` request.
 *
 * Every id is a string: `smsServerRequestId` and `internalSmsOutDeliveryId` are UUIDs. Callbacks sent
 * before they became UUIDs carried them as JSON numbers, which are still returned as strings.
 */
class CallbackPayload implements ArrayAccess, JsonSerializable
{
    private string $smsServerRequestId;
    private ?string $clientRequestId;
    private string $internalSmsOutDeliveryId;
    private string $senderId;
    private string $mobileNumber;
    private string $status;
    private ?string $errorDescription;
    private ?string $requestTimestamp;
    private ?string $requestedTimestampInUserTimeZone;
    private ?string $lastStatusUpdatedTimestamp;
    private ?string $lastStatusUpdatedTimestampUtc;
    private ?string $lastStatusUpdatedTimestampInUserTimeZone;
    private ?string $timeZone;
    /** @var array<string, mixed> */
    private array $rawData;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(array $data)
    {
        $this->rawData = $data;
        $this->smsServerRequestId = isset($data['smsServerRequestId']) ? (string) $data['smsServerRequestId'] : '';
        $this->clientRequestId = isset($data['clientRequestId']) ? (string) $data['clientRequestId'] : null;
        $this->internalSmsOutDeliveryId = isset($data['internalSmsOutDeliveryId']) ? (string) $data['internalSmsOutDeliveryId'] : '';
        $this->senderId = isset($data['senderId']) ? (string) $data['senderId'] : '';
        $this->mobileNumber = isset($data['mobileNumber']) ? (string) $data['mobileNumber'] : '';
        $this->status = isset($data['status']) ? (string) $data['status'] : '';
        $this->errorDescription = isset($data['errorDescription']) ? (string) $data['errorDescription'] : null;

        // The server sends both: 'requestTimestamp' (UTC RFC 3339) is preferred, and 'requestedTimestamp' (legacy
        // RFC 822) is only a fallback.
        $timestamp = $data['requestTimestamp'] ?? $data['requestedTimestamp'] ?? null;
        $this->requestTimestamp = $timestamp !== null ? (string) $timestamp : null;

        $this->requestedTimestampInUserTimeZone = isset($data['requestedTimestampInUserTimeZone'])
            ? (string) $data['requestedTimestampInUserTimeZone']
            : null;
        $this->lastStatusUpdatedTimestamp = isset($data['lastStatusUpdatedTimestamp'])
            ? (string) $data['lastStatusUpdatedTimestamp']
            : null;
        $this->lastStatusUpdatedTimestampUtc = isset($data['lastStatusUpdatedTimestampUtc'])
            ? (string) $data['lastStatusUpdatedTimestampUtc']
            : null;
        $this->lastStatusUpdatedTimestampInUserTimeZone = isset($data['lastStatusUpdatedTimestampInUserTimeZone'])
            ? (string) $data['lastStatusUpdatedTimestampInUserTimeZone']
            : null;
        $this->timeZone = isset($data['timeZone']) ? (string) $data['timeZone'] : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data);
    }

    /**
     * @throws RayoException
     */
    public static function fromJson(string $json): self
    {
        $decoded = json_decode($json, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            throw new RayoException('Failed to parse callback JSON payload.');
        }

        return new self($decoded);
    }

    /**
     * Identifier (a UUID) of the request that sent the SMS: the `smsServerRequestId` that sendSms() returned.
     */
    public function getSmsServerRequestId(): string
    {
        return $this->smsServerRequestId;
    }

    /**
     * The `clientRequestId` given when the SMS was sent, or `null` if it was sent without one (the callback
     * leaves it out).
     */
    public function getClientRequestId(): ?string
    {
        return $this->clientRequestId;
    }

    /**
     * Identifier (a UUID) of the SMS sent out: the `id` that `GET /v1/messages` returns.
     */
    public function getInternalSmsOutDeliveryId(): string
    {
        return $this->internalSmsOutDeliveryId;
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

    public function getStatus(): string
    {
        return $this->status;
    }

    /**
     * The error description of the SMS, or `null` when none has been recorded (the callback leaves it out).
     */
    public function getErrorDescription(): ?string
    {
        return $this->errorDescription;
    }

    /**
     * When the SMS request was received, as a UTC RFC 3339 timestamp. A payload without `requestTimestamp` returns
     * its `requestedTimestamp` instead, which is a legacy RFC 822 timestamp.
     */
    public function getRequestTimestamp(): ?string
    {
        return $this->requestTimestamp;
    }

    /**
     * When the SMS request was received, as an RFC 3339 timestamp in the time zone of getTimeZone().
     */
    public function getRequestedTimestampInUserTimeZone(): ?string
    {
        return $this->requestedTimestampInUserTimeZone;
    }

    /**
     * When the status last changed, as a legacy RFC 822 timestamp. Use getLastStatusUpdatedTimestampUtc() for the
     * format that getRequestTimestamp() returns.
     */
    public function getLastStatusUpdatedTimestamp(): ?string
    {
        return $this->lastStatusUpdatedTimestamp;
    }

    /**
     * When the status last changed, as a UTC RFC 3339 timestamp.
     */
    public function getLastStatusUpdatedTimestampUtc(): ?string
    {
        return $this->lastStatusUpdatedTimestampUtc;
    }

    /**
     * When the status last changed, as an RFC 3339 timestamp in the time zone of getTimeZone().
     */
    public function getLastStatusUpdatedTimestampInUserTimeZone(): ?string
    {
        return $this->lastStatusUpdatedTimestampInUserTimeZone;
    }

    /**
     * IANA name of the user's time zone (e.g. `Europe/Amsterdam`), used for the `...InUserTimeZone` timestamps.
     */
    public function getTimeZone(): ?string
    {
        return $this->timeZone;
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
        throw new RayoException('CallbackPayload is immutable.');
    }

    /**
     * @param mixed $offset
     * @throws RayoException
     */
    #[\ReturnTypeWillChange]
    public function offsetUnset($offset): void
    {
        throw new RayoException('CallbackPayload is immutable.');
    }
}
