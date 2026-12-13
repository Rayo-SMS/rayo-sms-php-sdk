<?php

declare(strict_types=1);

namespace Rayo\SmsSdk\Webhooks;

use Psr\Http\Message\ServerRequestInterface;
use Rayo\SmsSdk\Exceptions\RayoException;

/**
 * Verifies the signature of the delivery status callbacks, which are always `POST` requests with a JSON body.
 */
class WebhookSignatureVerifier
{
    private const CALLBACK_METHOD = 'post';
    private const MESSAGE_PARTS_JOIN_CHAR = ',';

    /**
     * Compute the expected HMAC-SHA256 hex digest for an incoming callback request.
     *
     * According to the API specification:
     * 1. Take the request method lower-cased, which is always 'post'.
     * 2. Take the value of the 'Content-Type' header.
     * 3. Take the request path (e.g. '/webhooks/sms'), which is '/' for a Callback URL without a path.
     * 4. Take the payload, which is the raw request body.
     * 5. Take the value of the 'Date' header.
     * 6. Join these 5 parts with ',' and compute HMAC-SHA256 hex digest with signing secret.
     *
     * @throws RayoException If the signing secret is empty or the method is not POST.
     */
    public static function computeSignature(
        string $signingSecret,
        string $method,
        string $requestPath,
        string $payload,
        string $dateHeader,
        string $contentType = ''
    ): string {
        if ($signingSecret === '') {
            throw new RayoException('Signing secret cannot be empty.');
        }

        if (!self::isCallbackMethod($method)) {
            throw new RayoException('Callbacks are always POST requests.');
        }

        // A PSR-7 URI returns an empty path for a URL without one, but the server signs the '/' that is requested.
        $effectiveRequestPath = $requestPath === '' ? '/' : $requestPath;

        $stringToSign = implode(self::MESSAGE_PARTS_JOIN_CHAR, [
            self::CALLBACK_METHOD,
            $contentType,
            $effectiveRequestPath,
            $payload,
            $dateHeader,
        ]);

        return hash_hmac('sha256', $stringToSign, $signingSecret);
    }

    /**
     * Verify a callback signature in constant time. A request that is not a POST is never valid.
     *
     * @throws RayoException
     */
    public static function verify(
        string $incomingSignature,
        string $signingSecret,
        string $method,
        string $requestPath,
        string $payload,
        string $dateHeader,
        string $contentType = ''
    ): bool {
        if (trim($incomingSignature) === '' || !self::isCallbackMethod($method)) {
            return false;
        }

        $expected = self::computeSignature(
            $signingSecret,
            $method,
            $requestPath,
            $payload,
            $dateHeader,
            $contentType
        );

        return hash_equals($expected, trim($incomingSignature));
    }

    /**
     * Verify a callback signature or throw a RayoException if invalid.
     *
     * @throws RayoException
     */
    public static function verifyOrThrow(
        string $incomingSignature,
        string $signingSecret,
        string $method,
        string $requestPath,
        string $payload,
        string $dateHeader,
        string $contentType = ''
    ): void {
        if (!self::verify(
            $incomingSignature,
            $signingSecret,
            $method,
            $requestPath,
            $payload,
            $dateHeader,
            $contentType
        )) {
            throw new RayoException('Invalid webhook callback signature.');
        }
    }

    /**
     * Verify a PSR-7 ServerRequestInterface callback request. A request that is not a POST is never valid.
     *
     * @param ServerRequestInterface $request
     * @param string $signingSecret
     * @param string $signatureHeaderName Header carrying the signature (e.g. from your provider's documentation)
     * @throws RayoException
     */
    public static function verifyPsr7Request(
        ServerRequestInterface $request,
        string $signingSecret,
        string $signatureHeaderName
    ): bool {
        if (trim($signatureHeaderName) === '') {
            throw new RayoException('Signature header name cannot be empty.');
        }

        $incomingSignature = $request->getHeaderLine($signatureHeaderName);
        if ($incomingSignature === '') {
            return false;
        }

        return self::verify(
            $incomingSignature,
            $signingSecret,
            $request->getMethod(),
            $request->getUri()->getPath(),
            (string) $request->getBody(),
            $request->getHeaderLine('Date'),
            $request->getHeaderLine('Content-Type')
        );
    }

    private static function isCallbackMethod(string $method): bool
    {
        return strtolower(trim($method)) === self::CALLBACK_METHOD;
    }
}
