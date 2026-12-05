<?php

declare(strict_types=1);

namespace Rayo\SmsSdk\Support;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * RFC 3339 date-time helpers shared by the request models.
 *
 * @internal
 */
final class Rfc3339
{
    private const PATTERN = '/\A\d{4}-(?:0[1-9]|1[0-2])-(?:0[1-9]|[12]\d|3[01])'
        . 'T(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d(?:\.\d+)?'
        . '(?:Z|[+-](?:[01]\d|2[0-3]):[0-5]\d)\z/';

    private function __construct()
    {
    }

    /**
     * Format a date object as an RFC 3339 date-time with its offset.
     *
     * Offsets with seconds cannot be written in RFC 3339, so such dates are converted to UTC.
     * Microseconds are kept when present.
     */
    public static function format(DateTimeInterface $value): string
    {
        $normalized = DateTimeImmutable::createFromInterface($value);
        if ($normalized->getOffset() % 60 !== 0) {
            $normalized = $normalized->setTimezone(new DateTimeZone('UTC'));
        }

        $format = $normalized->format('u') === '000000'
            ? DateTimeInterface::ATOM
            : 'Y-m-d\TH:i:s.uP';

        return $normalized->format($format);
    }

    /**
     * Whether the string is an RFC 3339 date-time that carries an offset and names a date that exists.
     */
    public static function isValid(string $value): bool
    {
        if (!preg_match(self::PATTERN, $value)) {
            return false;
        }

        try {
            new DateTimeImmutable($value);
        } catch (\Exception $exception) {
            return false;
        }

        $errors = DateTimeImmutable::getLastErrors();

        return $errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0);
    }
}
