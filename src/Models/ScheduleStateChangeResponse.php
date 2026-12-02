<?php

declare(strict_types=1);

namespace Rayo\SmsSdk\Models;

use ArrayAccess;
use JsonSerializable;
use Rayo\SmsSdk\Exceptions\RayoException;

/**
 * Response of `PUT /v1/sms_request_schedules/{id}/disable` and
 * `PUT /v1/sms_request_schedules/{id}/enable`.
 */
class ScheduleStateChangeResponse implements ArrayAccess, JsonSerializable
{
    public const STATE_ACTIVE = 'active';
    public const STATE_DISABLED = 'disabled';
    public const STATE_EXPIRED = 'expired';

    private ?string $username;
    private string $resultCode;
    private string $resultDescription;
    private ?string $smsRequestScheduleId;
    private ?string $smsRequestScheduleState;
    /** @var array<string, mixed> */
    private array $rawData;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(array $data)
    {
        $this->rawData = $data;
        $result = isset($data['result']) && is_array($data['result']) ? $data['result'] : $data;

        $this->username = isset($result['username']) ? (string) $result['username'] : null;
        $this->resultCode = isset($result['resultCode']) ? (string) $result['resultCode'] : '';
        $this->resultDescription = isset($result['resultDescription']) ? (string) $result['resultDescription'] : '';
        $this->smsRequestScheduleId = isset($result['smsRequestScheduleId']) ? (string) $result['smsRequestScheduleId'] : null;
        $this->smsRequestScheduleState = isset($result['smsRequestScheduleState'])
            ? (string) $result['smsRequestScheduleState']
            : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data);
    }

    public function isSuccess(): bool
    {
        return $this->resultCode === '1' && $this->resultDescription === 'SUCCESS';
    }

    public function getUsername(): ?string
    {
        return $this->username;
    }

    public function getResultCode(): string
    {
        return $this->resultCode;
    }

    public function getResultDescription(): string
    {
        return $this->resultDescription;
    }

    public function getSmsRequestScheduleId(): ?string
    {
        return $this->smsRequestScheduleId;
    }

    /**
     * The state of the schedule after the request: `active`, `disabled` or `expired`.
     */
    public function getSmsRequestScheduleState(): ?string
    {
        return $this->smsRequestScheduleState;
    }

    public function isActive(): bool
    {
        return $this->smsRequestScheduleState === self::STATE_ACTIVE;
    }

    public function isDisabled(): bool
    {
        return $this->smsRequestScheduleState === self::STATE_DISABLED;
    }

    /**
     * True when enabling a recurring schedule found that its `endsAt` had already passed,
     * so the schedule moved to `expired` instead of `active`.
     */
    public function isExpired(): bool
    {
        return $this->smsRequestScheduleState === self::STATE_EXPIRED;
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
        throw new RayoException('ScheduleStateChangeResponse is immutable.');
    }

    /**
     * @param mixed $offset
     * @throws RayoException
     */
    #[\ReturnTypeWillChange]
    public function offsetUnset($offset): void
    {
        throw new RayoException('ScheduleStateChangeResponse is immutable.');
    }
}
