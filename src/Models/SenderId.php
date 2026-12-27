<?php

declare(strict_types=1);

namespace Rayo\SmsSdk\Models;

use ArrayAccess;
use JsonSerializable;
use Rayo\SmsSdk\Exceptions\RayoException;

/**
 * One sender id of `GET /v1/sender_ids`.
 */
class SenderId implements ArrayAccess, JsonSerializable
{
    public const TYPE_TEXT = 'text';
    public const TYPE_MOBILE_NUMBER = 'mobile_number';

    public const CONFIRMATION_STATE_CONFIRMED = 'confirmed';
    public const CONFIRMATION_STATE_PENDING_CONFIRMATION = 'pending_confirmation';
    public const CONFIRMATION_STATE_EXPIRED = 'expired';

    private string $id;
    private string $label;
    private string $type;
    private bool $usable;
    private bool $active;
    private string $confirmationState;
    private string $createdAtUtc;
    private string $createdAtInUserTimeZone;
    /** @var array<string, mixed> */
    private array $rawData;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(array $data)
    {
        $this->rawData = $data;
        $this->id = isset($data['id']) ? (string) $data['id'] : '';
        $this->label = isset($data['label']) ? (string) $data['label'] : '';
        $this->type = isset($data['type']) ? (string) $data['type'] : '';
        $this->usable = isset($data['usable']) && (bool) $data['usable'];
        $this->active = isset($data['active']) && (bool) $data['active'];
        $this->confirmationState = isset($data['confirmationState']) ? (string) $data['confirmationState'] : '';
        $this->createdAtUtc = isset($data['createdAtUtc']) ? (string) $data['createdAtUtc'] : '';
        $this->createdAtInUserTimeZone = isset($data['createdAtInUserTimeZone']) ? (string) $data['createdAtInUserTimeZone'] : '';
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data);
    }

    /**
     * Unique identifier of the sender id. To send an SMS from it, use getLabel() instead.
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * What the recipients see as the sender. Send it as `fromLabel` when you send an SMS.
     */
    public function getLabel(): string
    {
        return $this->label;
    }

    /**
     * TYPE_MOBILE_NUMBER when the label has only digits, optionally after a `+`; otherwise TYPE_TEXT.
     */
    public function getType(): string
    {
        return $this->type;
    }

    /**
     * Whether you can send an SMS from it, because it is active and confirmed.
     */
    public function isUsable(): bool
    {
        return $this->usable;
    }

    /**
     * False when it has been deactivated in the web application.
     */
    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * One of the CONFIRMATION_STATE_* constants. A mobile number waits for its confirmation with the code that is
     * sent to it, and expires when the code is not used in time. A text needs no confirmation.
     */
    public function getConfirmationState(): string
    {
        return $this->confirmationState;
    }

    /**
     * When the sender id was created, as a UTC RFC 3339 timestamp. `sort` orders by this.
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
        throw new RayoException('SenderId is immutable.');
    }

    /**
     * @param mixed $offset
     * @throws RayoException
     */
    #[\ReturnTypeWillChange]
    public function offsetUnset($offset): void
    {
        throw new RayoException('SenderId is immutable.');
    }
}
