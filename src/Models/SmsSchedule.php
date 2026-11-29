<?php

declare(strict_types=1);

namespace Rayo\SmsSdk\Models;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use JsonSerializable;
use Rayo\SmsSdk\Exceptions\RayoException;

class SmsSchedule implements JsonSerializable
{
    public const TYPE_ONE_OFF = 'one_off';
    public const TYPE_RECURRING = 'recurring';

    private string $type;
    private string $startsAt;
    private ?string $expression;
    private ?string $timezone;
    private ?string $endsAt;

    private function __construct(
        string $type,
        string $startsAt,
        ?string $expression = null,
        ?string $timezone = null,
        ?string $endsAt = null
    ) {
        $this->type = $type;
        $this->startsAt = $startsAt;
        $this->expression = $expression;
        $this->timezone = $timezone;
        $this->endsAt = $endsAt;
    }

    /**
     * @param DateTimeInterface|string $startsAt
     * @throws RayoException
     */
    public static function oneOff($startsAt): self
    {
        return new self(self::TYPE_ONE_OFF, self::normalizeDateTime($startsAt, 'startsAt'));
    }

    /**
     * @param DateTimeInterface|string $startsAt
     * @param DateTimeInterface|string|null $endsAt
     * @throws RayoException
     */
    public static function recurring(
        string $expression,
        string $timezone,
        $startsAt,
        $endsAt = null
    ): self {
        $expression = trim($expression);
        $timezone = trim($timezone);
        $startsAt = self::normalizeDateTime($startsAt, 'startsAt');
        $endsAt = $endsAt === null ? null : self::normalizeDateTime($endsAt, 'endsAt');

        if ($expression === '') {
            throw new RayoException("The schedule 'expression' field is required.");
        }

        if (!preg_match('/\A(?:cron|rate)\(.+\)\z/', $expression)) {
            throw new RayoException("The schedule 'expression' field must use cron(...) or rate(...) syntax.");
        }

        if ($timezone === '') {
            throw new RayoException("The schedule 'timezone' field is required.");
        }

        if ($endsAt !== null && new DateTimeImmutable($endsAt) <= new DateTimeImmutable($startsAt)) {
            throw new RayoException("The schedule 'endsAt' field must be after 'startsAt'.");
        }

        return new self(self::TYPE_RECURRING, $startsAt, $expression, $timezone, $endsAt);
    }

    /**
     * @param array<string, mixed> $data
     * @throws RayoException
     */
    public static function fromArray(array $data): self
    {
        $type = isset($data['type']) && is_string($data['type']) ? trim($data['type']) : '';

        if ($type === self::TYPE_ONE_OFF) {
            self::assertAllowedFields($data, ['type', 'startsAt']);

            if (!array_key_exists('startsAt', $data)) {
                throw new RayoException("The schedule 'startsAt' field is required.");
            }

            return self::oneOff($data['startsAt']);
        }

        if ($type === self::TYPE_RECURRING) {
            self::assertAllowedFields($data, ['type', 'expression', 'timezone', 'startsAt', 'endsAt']);

            if (!array_key_exists('expression', $data)) {
                throw new RayoException("The schedule 'expression' field is required.");
            }

            if (!is_string($data['expression'])) {
                throw new RayoException("The schedule 'expression' field must be a string.");
            }

            if (!array_key_exists('timezone', $data)) {
                throw new RayoException("The schedule 'timezone' field is required.");
            }

            if (!is_string($data['timezone'])) {
                throw new RayoException("The schedule 'timezone' field must be a string.");
            }

            if (!array_key_exists('startsAt', $data)) {
                throw new RayoException("The schedule 'startsAt' field is required.");
            }

            return self::recurring(
                $data['expression'],
                $data['timezone'],
                $data['startsAt'],
                $data['endsAt'] ?? null
            );
        }

        throw new RayoException("The schedule 'type' field must be 'one_off' or 'recurring'.");
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getStartsAt(): string
    {
        return $this->startsAt;
    }

    public function getExpression(): ?string
    {
        return $this->expression;
    }

    public function getTimezone(): ?string
    {
        return $this->timezone;
    }

    public function getEndsAt(): ?string
    {
        return $this->endsAt;
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        $schedule = [
            'type' => $this->type,
            'startsAt' => $this->startsAt,
        ];

        if ($this->expression !== null) {
            $schedule['expression'] = $this->expression;
            $schedule['timezone'] = (string) $this->timezone;
        }

        if ($this->endsAt !== null) {
            $schedule['endsAt'] = $this->endsAt;
        }

        return $schedule;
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
     * @param mixed $value
     * @throws RayoException
     */
    private static function normalizeDateTime($value, string $field): string
    {
        if ($value instanceof DateTimeInterface) {
            $normalized = DateTimeImmutable::createFromInterface($value);
            if ($normalized->getOffset() % 60 !== 0) {
                $normalized = $normalized->setTimezone(new DateTimeZone('UTC'));
            }

            $format = $normalized->format('u') === '000000'
                ? DateTimeInterface::ATOM
                : 'Y-m-d\TH:i:s.uP';

            return $normalized->format($format);
        }

        if (!is_string($value)) {
            throw new RayoException(sprintf(
                "The schedule '%s' field must be an ISO-8601 string or DateTimeInterface.",
                $field
            ));
        }

        $trimmed = trim($value);
        $rfc3339Pattern = '/\A\d{4}-(?:0[1-9]|1[0-2])-(?:0[1-9]|[12]\d|3[01])'
            . 'T(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d(?:\.\d+)?'
            . '(?:Z|[+-](?:[01]\d|2[0-3]):[0-5]\d)\z/';
        if ($trimmed === '' || !preg_match($rfc3339Pattern, $trimmed)) {
            throw new RayoException(sprintf(
                "The schedule '%s' field must be a valid RFC 3339 date-time.",
                $field
            ));
        }

        try {
            new DateTimeImmutable($trimmed);
        } catch (\Exception $exception) {
            throw new RayoException(
                sprintf("The schedule '%s' field must be a valid RFC 3339 date-time.", $field),
                0,
                $exception
            );
        }

        $errors = DateTimeImmutable::getLastErrors();
        if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
            throw new RayoException(sprintf(
                "The schedule '%s' field must be a valid RFC 3339 date-time.",
                $field
            ));
        }

        return $trimmed;
    }

    /**
     * @param array<string, mixed> $data
     * @param string[] $allowedFields
     * @throws RayoException
     */
    private static function assertAllowedFields(array $data, array $allowedFields): void
    {
        $unexpectedFields = array_values(array_diff(array_keys($data), $allowedFields));
        if ($unexpectedFields === []) {
            return;
        }

        throw new RayoException(sprintf(
            'Unexpected schedule field%s: %s.',
            count($unexpectedFields) === 1 ? '' : 's',
            implode(', ', $unexpectedFields)
        ));
    }
}
