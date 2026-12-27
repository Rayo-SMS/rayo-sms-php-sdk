<?php

declare(strict_types=1);

namespace Rayo\SmsSdk\Support;

use Rayo\SmsSdk\Exceptions\RayoException;

/**
 * Validation of the text of an SMS, which is the same for sending and for previewing it.
 *
 * @internal
 */
final class SmsBody
{
    public const MAXIMUM_LENGTH = 1000;

    private function __construct()
    {
    }

    /**
     * @throws RayoException
     */
    public static function assertValid(string $smsBody): void
    {
        if (trim($smsBody) === '') {
            throw new RayoException("The 'smsBody' field is required.");
        }

        $length = function_exists('mb_strlen')
            ? mb_strlen($smsBody, 'UTF-8')
            : strlen($smsBody);

        if ($length > self::MAXIMUM_LENGTH) {
            throw new RayoException(sprintf(
                "The 'smsBody' field cannot exceed %d characters.",
                self::MAXIMUM_LENGTH
            ));
        }
    }
}
