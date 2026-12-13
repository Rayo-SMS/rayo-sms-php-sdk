<?php

declare(strict_types=1);

namespace Rayo\SmsSdk\Models;

use JsonSerializable;
use Rayo\SmsSdk\Exceptions\RayoException;

class SmsRequest implements JsonSerializable
{
    public const MAXIMUM_SMS_LENGTH = 1000;

    private string $fromLabel;
    private string $smsBody;
    private ?string $toMobileNumber;
    private ?string $toGroup;
    private ?string $clientRequestId;
    private ?bool $callbackWhenProcessedFlag;
    private ?bool $simulateSendFlag;
    private ?bool $concatFlag;
    private ?SmsSchedule $schedule;
    private ?string $callbackId;

    /**
     * @param string|string[]|null $toMobileNumber
     * @param string|string[]|null $toGroup
     * @param SmsSchedule|array<string, mixed>|null $schedule
     * @param string|null $callbackId Id of the callback that receives the delivery statuses; see getCallbackId()
     * @throws RayoException
     */
    public function __construct(
        string $fromLabel,
        string $smsBody,
        $toMobileNumber = null,
        $toGroup = null,
        ?string $clientRequestId = null,
        ?bool $callbackWhenProcessedFlag = null,
        ?bool $simulateSendFlag = null,
        ?bool $concatFlag = null,
        $schedule = null,
        ?string $callbackId = null
    ) {
        $this->fromLabel = trim($fromLabel);
        $this->smsBody = $smsBody;
        $this->toMobileNumber = self::normalizeMobileNumbers($toMobileNumber);
        $this->toGroup = self::normalizeGroups($toGroup);
        $this->clientRequestId = $clientRequestId;
        $this->callbackWhenProcessedFlag = $callbackWhenProcessedFlag;
        $this->simulateSendFlag = $simulateSendFlag;
        $this->concatFlag = $concatFlag;
        $this->schedule = self::normalizeSchedule($schedule);
        $this->callbackId = $callbackId === null ? null : trim($callbackId);

        $this->validate();
    }

    /**
     * @param array<string, mixed> $data
     * @throws RayoException
     */
    public static function fromArray(array $data): self
    {
        if (array_key_exists('scheduledAt', $data)) {
            throw new RayoException("The 'scheduledAt' field is no longer supported. Use the 'schedule' field.");
        }

        $fromLabel = isset($data['fromLabel']) ? (string) $data['fromLabel'] : '';
        $smsBody = isset($data['smsBody']) ? (string) $data['smsBody'] : '';

        return new self(
            $fromLabel,
            $smsBody,
            $data['toMobileNumber'] ?? null,
            $data['toGroup'] ?? null,
            isset($data['clientRequestId']) ? (string) $data['clientRequestId'] : null,
            isset($data['callbackWhenProcessedFlag']) ? self::assertBool($data['callbackWhenProcessedFlag'], 'callbackWhenProcessedFlag') : null,
            isset($data['simulateSendFlag']) ? self::assertBool($data['simulateSendFlag'], 'simulateSendFlag') : null,
            isset($data['concatFlag']) ? self::assertBool($data['concatFlag'], 'concatFlag') : null,
            $data['schedule'] ?? null,
            isset($data['callbackId']) ? (string) $data['callbackId'] : null
        );
    }

    /**
     * @throws RayoException
     */
    public function validate(): void
    {
        if ($this->fromLabel === '') {
            throw new RayoException("The 'fromLabel' field is required.");
        }

        if (trim($this->smsBody) === '') {
            throw new RayoException("The 'smsBody' field is required.");
        }

        $bodyLength = function_exists('mb_strlen')
            ? mb_strlen($this->smsBody, 'UTF-8')
            : strlen($this->smsBody);

        if ($bodyLength > self::MAXIMUM_SMS_LENGTH) {
            throw new RayoException(sprintf(
                "The 'smsBody' field cannot exceed %d characters.",
                self::MAXIMUM_SMS_LENGTH
            ));
        }

        $hasMobile = $this->toMobileNumber !== null && trim($this->toMobileNumber) !== '';
        $hasGroup = $this->toGroup !== null && trim($this->toGroup) !== '';

        if (!$hasMobile && !$hasGroup) {
            throw new RayoException("Either 'toMobileNumber' or 'toGroup' must be provided.");
        }

        // The API treats an empty id as not given, so the statuses would silently go to the default callback.
        if ($this->callbackId === '') {
            throw new RayoException("The 'callbackId' field cannot be empty. Omit it to use the default callback.");
        }
    }

    public function getFromLabel(): string
    {
        return $this->fromLabel;
    }

    public function getSmsBody(): string
    {
        return $this->smsBody;
    }

    public function getToMobileNumber(): ?string
    {
        return $this->toMobileNumber;
    }

    public function getToGroup(): ?string
    {
        return $this->toGroup;
    }

    public function getClientRequestId(): ?string
    {
        return $this->clientRequestId;
    }

    public function getCallbackWhenProcessedFlag(): ?bool
    {
        return $this->callbackWhenProcessedFlag;
    }

    public function getSimulateSendFlag(): ?bool
    {
        return $this->simulateSendFlag;
    }

    public function getConcatFlag(): ?bool
    {
        return $this->concatFlag;
    }

    public function getSchedule(): ?SmsSchedule
    {
        return $this->schedule;
    }

    /**
     * Id of the callback, one of those in the application settings, that receives the delivery statuses of this
     * request. `null` uses the default callback. It has an effect only when `callbackWhenProcessedFlag` is `true`.
     */
    public function getCallbackId(): ?string
    {
        return $this->callbackId;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $payload = [
            'fromLabel' => $this->fromLabel,
            'smsBody'   => $this->smsBody,
        ];

        if ($this->toMobileNumber !== null && $this->toMobileNumber !== '') {
            $payload['toMobileNumber'] = $this->toMobileNumber;
        }

        if ($this->toGroup !== null && $this->toGroup !== '') {
            $payload['toGroup'] = $this->toGroup;
        }

        if ($this->clientRequestId !== null) {
            $payload['clientRequestId'] = $this->clientRequestId;
        }

        if ($this->callbackWhenProcessedFlag !== null) {
            $payload['callbackWhenProcessedFlag'] = $this->callbackWhenProcessedFlag;
        }

        if ($this->callbackId !== null) {
            $payload['callbackId'] = $this->callbackId;
        }

        if ($this->simulateSendFlag !== null) {
            $payload['simulateSendFlag'] = $this->simulateSendFlag;
        }

        if ($this->concatFlag !== null) {
            $payload['concatFlag'] = $this->concatFlag;
        }

        if ($this->schedule !== null) {
            $payload['schedule'] = $this->schedule->toArray();
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    #[\ReturnTypeWillChange]
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * @param mixed $toMobileNumber
     * @throws RayoException
     */
    private static function normalizeMobileNumbers($toMobileNumber): ?string
    {
        if ($toMobileNumber === null) {
            return null;
        }

        if (is_array($toMobileNumber)) {
            $cleaned = array_values(array_filter(array_map('trim', array_map('strval', $toMobileNumber)), static function (string $v): bool {
                return $v !== '';
            }));

            return $cleaned === [] ? null : implode(';', $cleaned);
        }

        if (is_string($toMobileNumber)) {
            $trimmed = trim($toMobileNumber);
            return $trimmed === '' ? null : $trimmed;
        }

        throw new RayoException("The 'toMobileNumber' field must be a string or an array of strings.");
    }

    /**
     * @param mixed $toGroup
     * @throws RayoException
     */
    private static function normalizeGroups($toGroup): ?string
    {
        if ($toGroup === null) {
            return null;
        }

        if (is_array($toGroup)) {
            $cleaned = array_values(array_filter(array_map('trim', array_map('strval', $toGroup)), static function (string $v): bool {
                return $v !== '';
            }));

            return $cleaned === [] ? null : implode(';', $cleaned);
        }

        if (is_string($toGroup)) {
            $trimmed = trim($toGroup);
            return $trimmed === '' ? null : $trimmed;
        }

        throw new RayoException("The 'toGroup' field must be a string or an array of strings.");
    }

    /**
     * @param mixed $schedule
     * @throws RayoException
     */
    private static function normalizeSchedule($schedule): ?SmsSchedule
    {
        if ($schedule === null) {
            return null;
        }

        if ($schedule instanceof SmsSchedule) {
            return $schedule;
        }

        if (is_array($schedule)) {
            return SmsSchedule::fromArray($schedule);
        }

        throw new RayoException("The 'schedule' field must be an SmsSchedule or an associative array.");
    }

    /**
     * @param mixed $value
     * @throws RayoException
     */
    private static function assertBool($value, string $fieldName): bool
    {
        if (!is_bool($value)) {
            throw new RayoException(sprintf("The '%s' field must be a boolean.", $fieldName));
        }

        return $value;
    }
}
