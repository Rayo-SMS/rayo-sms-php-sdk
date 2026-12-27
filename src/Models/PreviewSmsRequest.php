<?php

declare(strict_types=1);

namespace Rayo\SmsSdk\Models;

use JsonSerializable;
use Rayo\SmsSdk\Exceptions\RayoException;
use Rayo\SmsSdk\Support\SmsBody;

/**
 * Request of `POST /v1/preview_sms`: the text of an SMS and, optionally, one mobile number, whose country sets the
 * price.
 */
class PreviewSmsRequest implements JsonSerializable
{
    private const ALLOWED_FIELDS = ['smsBody', 'toMobileNumber'];

    private string $smsBody;
    private ?string $toMobileNumber;

    /**
     * @param string $smsBody The text of the SMS, up to SmsRequest::MAXIMUM_SMS_LENGTH characters.
     * @param string|null $toMobileNumber One mobile number, whose country sets the price; null for the price of the
     *                                    country of your account.
     * @throws RayoException
     */
    public function __construct(string $smsBody, ?string $toMobileNumber = null)
    {
        $this->smsBody = $smsBody;
        $this->toMobileNumber = $toMobileNumber === null ? null : trim($toMobileNumber);

        SmsBody::assertValid($this->smsBody);

        if ($this->toMobileNumber === '') {
            throw new RayoException(
                "The 'toMobileNumber' field cannot be empty. Omit it to get the price of the country of your account."
            );
        }
    }

    /**
     * @param array<string, mixed> $data Keys: smsBody, toMobileNumber.
     * @throws RayoException
     */
    public static function fromArray(array $data): self
    {
        // The API refuses them too. If a toGroup was ignored, the price would look like the one of the group.
        $unexpectedFields = array_values(array_diff(array_keys($data), self::ALLOWED_FIELDS));
        if ($unexpectedFields !== []) {
            throw new RayoException(sprintf(
                'Unexpected preview field%s: %s.',
                count($unexpectedFields) === 1 ? '' : 's',
                implode(', ', $unexpectedFields)
            ));
        }

        $toMobileNumber = $data['toMobileNumber'] ?? null;
        if ($toMobileNumber !== null && !is_string($toMobileNumber)) {
            throw new RayoException("The 'toMobileNumber' field must be a string with one mobile number.");
        }

        return new self(
            isset($data['smsBody']) ? (string) $data['smsBody'] : '',
            $toMobileNumber
        );
    }

    public function getSmsBody(): string
    {
        return $this->smsBody;
    }

    public function getToMobileNumber(): ?string
    {
        return $this->toMobileNumber;
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        $payload = ['smsBody' => $this->smsBody];

        if ($this->toMobileNumber !== null) {
            $payload['toMobileNumber'] = $this->toMobileNumber;
        }

        return $payload;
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
