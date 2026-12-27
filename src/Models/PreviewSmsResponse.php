<?php

declare(strict_types=1);

namespace Rayo\SmsSdk\Models;

use ArrayAccess;
use JsonSerializable;
use Rayo\SmsSdk\Exceptions\RayoException;

/**
 * Response of `POST /v1/preview_sms`: the parts that an SMS needs and the credits that it costs for one recipient.
 */
class PreviewSmsResponse implements ArrayAccess, JsonSerializable
{
    public const ENCODING_GSM = 'gsm';
    public const ENCODING_UNICODE = 'unicode';

    private string $requestId;
    private string $destinationCountry;
    private string $encoding;
    private int $characters;
    private int $parts;
    private float $creditsPerPart;
    private float $credits;
    /** @var array<string, mixed> */
    private array $rawData;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(array $data)
    {
        $this->rawData = $data;
        $this->requestId = isset($data['requestId']) ? (string) $data['requestId'] : '';
        $this->destinationCountry = isset($data['destinationCountry']) ? (string) $data['destinationCountry'] : '';
        $this->encoding = isset($data['encoding']) ? (string) $data['encoding'] : '';
        $this->characters = isset($data['characters']) ? (int) $data['characters'] : 0;
        $this->parts = isset($data['parts']) ? (int) $data['parts'] : 0;
        $this->creditsPerPart = isset($data['creditsPerPart']) ? (float) $data['creditsPerPart'] : 0.0;
        $this->credits = isset($data['credits']) ? (float) $data['credits'] : 0.0;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data);
    }

    public function getRequestId(): string
    {
        return $this->requestId;
    }

    /**
     * The country that the price is for, as an ISO 3166-1 alpha-2 code (e.g. `GR`).
     */
    public function getDestinationCountry(): string
    {
        return $this->destinationCountry;
    }

    /**
     * How the text is sent, which sets how many characters fit in a part: one of the ENCODING_* constants.
     */
    public function getEncoding(): string
    {
        return $this->encoding;
    }

    /**
     * The characters that count towards the parts. It can differ from the length of the text: some characters count as
     * 2 or more, and the API replaces or removes some characters of a text of more than 70.
     */
    public function getCharacters(): int
    {
        return $this->characters;
    }

    /**
     * The number of parts that the SMS needs.
     */
    public function getParts(): int
    {
        return $this->parts;
    }

    /**
     * The credits that one part costs in the country of getDestinationCountry().
     */
    public function getCreditsPerPart(): float
    {
        return $this->creditsPerPart;
    }

    /**
     * The credits that the SMS costs for one recipient.
     */
    public function getCredits(): float
    {
        return $this->credits;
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
        throw new RayoException('PreviewSmsResponse is immutable.');
    }

    /**
     * @param mixed $offset
     * @throws RayoException
     */
    #[\ReturnTypeWillChange]
    public function offsetUnset($offset): void
    {
        throw new RayoException('PreviewSmsResponse is immutable.');
    }
}
