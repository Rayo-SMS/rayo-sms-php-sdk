<?php

declare(strict_types=1);

namespace Rayo\SmsSdk\Tests;

use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Rayo\SmsSdk\Exceptions\RayoException;
use Rayo\SmsSdk\Webhooks\WebhookSignatureVerifier;

class WebhookSignatureVerifierTest extends TestCase
{
    private const TEST_SECRET = 'test-signing-secret-key';
    private const TEST_SIGNATURE_HEADER = 'X-Webhook-Signature';

    public function testPostCallbackSignatureVerification(): void
    {
        $method = 'POST';
        $contentType = 'application/json';
        $requestPath = '/webhooks/sms-delivery';
        $payload = '{"smsServerRequestId":"cc479845-0f15-4ae7-b645-6ef6489868c1","internalSmsOutDeliveryId":"019ae21c-46c0-7c3a-9b1e-5f0e8a3d2c71","status":"delivered"}';
        $dateHeader = 'Wed, 21 Oct 2026 07:55:00 GMT';

        $expectedStringToSign = implode(',', [
            'post',
            $contentType,
            $requestPath,
            $payload,
            $dateHeader,
        ]);
        $expectedSignature = hash_hmac('sha256', $expectedStringToSign, self::TEST_SECRET);

        $computed = WebhookSignatureVerifier::computeSignature(
            self::TEST_SECRET,
            $method,
            $requestPath,
            $payload,
            $dateHeader,
            $contentType
        );

        $this->assertSame($expectedSignature, $computed);
        $this->assertTrue(WebhookSignatureVerifier::verify(
            $expectedSignature,
            self::TEST_SECRET,
            $method,
            $requestPath,
            $payload,
            $dateHeader,
            $contentType
        ));
    }

    public function testVerifyRejectsGetRequests(): void
    {
        $requestPath = '/webhooks/sms-delivery';
        $queryString = 'mobileNumber=306900000001&status=delivered';
        $dateHeader = 'Wed, 21 Oct 2026 07:55:00 GMT';
        $signature = hash_hmac(
            'sha256',
            implode(',', ['get', '', $requestPath, $queryString, $dateHeader]),
            self::TEST_SECRET
        );

        $this->assertFalse(WebhookSignatureVerifier::verify(
            $signature,
            self::TEST_SECRET,
            'GET',
            $requestPath,
            $queryString,
            $dateHeader
        ));

        $request = new ServerRequest(
            'GET',
            'https://client.example.invalid' . $requestPath . '?' . $queryString,
            ['Date' => $dateHeader, self::TEST_SIGNATURE_HEADER => $signature]
        );

        $this->assertFalse(WebhookSignatureVerifier::verifyPsr7Request(
            $request,
            self::TEST_SECRET,
            self::TEST_SIGNATURE_HEADER
        ));
    }

    public function testVerifyOrThrowThrowsForCorrectlySignedGetRequests(): void
    {
        $requestPath = '/webhooks/sms-delivery';
        $queryString = 'mobileNumber=306900000001&status=delivered';
        $dateHeader = 'Wed, 21 Oct 2026 07:55:00 GMT';
        $signature = hash_hmac(
            'sha256',
            implode(',', ['get', '', $requestPath, $queryString, $dateHeader]),
            self::TEST_SECRET
        );

        $this->expectException(RayoException::class);
        $this->expectExceptionMessage('Invalid webhook callback signature.');

        WebhookSignatureVerifier::verifyOrThrow(
            $signature,
            self::TEST_SECRET,
            'GET',
            $requestPath,
            $queryString,
            $dateHeader
        );
    }

    public function testComputeSignatureThrowsForGetRequests(): void
    {
        $this->expectException(RayoException::class);
        $this->expectExceptionMessage('Callbacks are always POST requests.');

        WebhookSignatureVerifier::computeSignature(
            self::TEST_SECRET,
            'GET',
            '/webhooks/sms-delivery',
            'status=delivered',
            'Wed, 21 Oct 2026 07:55:00 GMT'
        );
    }

    public function testVerifyReturnsFalseForTamperedPayload(): void
    {
        $signature = WebhookSignatureVerifier::computeSignature(
            self::TEST_SECRET,
            'POST',
            '/callback',
            '{"status":"delivered"}',
            'Wed, 21 Oct 2026 07:55:00 GMT',
            'application/json'
        );

        $this->assertFalse(WebhookSignatureVerifier::verify(
            $signature,
            self::TEST_SECRET,
            'POST',
            '/callback',
            '{"status":"failure"}',
            'Wed, 21 Oct 2026 07:55:00 GMT',
            'application/json'
        ));
    }

    public function testVerifyOrThrowThrowsOnInvalidSignature(): void
    {
        $this->expectException(RayoException::class);
        $this->expectExceptionMessage('Invalid webhook callback signature.');

        WebhookSignatureVerifier::verifyOrThrow(
            'invalid-signature',
            self::TEST_SECRET,
            'POST',
            '/callback',
            '{}',
            'Wed, 21 Oct 2026 07:55:00 GMT',
            'application/json'
        );
    }

    public function testVerifyPsr7PostRequest(): void
    {
        $body = '{"smsServerRequestId":"cc479845-0f15-4ae7-b645-6ef6489868c1","internalSmsOutDeliveryId":"019ae21c-46c0-7c3a-9b1e-5f0e8a3d2c71","status":"delivered"}';
        $date = 'Wed, 21 Oct 2026 07:55:00 GMT';
        $signature = WebhookSignatureVerifier::computeSignature(
            self::TEST_SECRET,
            'POST',
            '/webhooks/callback',
            $body,
            $date,
            'application/json'
        );

        $request = new ServerRequest(
            'POST',
            'https://client.example.invalid/webhooks/callback',
            [
                'Content-Type'              => 'application/json',
                'Date'                      => $date,
                self::TEST_SIGNATURE_HEADER => $signature,
            ],
            $body
        );

        $this->assertTrue(WebhookSignatureVerifier::verifyPsr7Request(
            $request,
            self::TEST_SECRET,
            self::TEST_SIGNATURE_HEADER
        ));
    }

    public function testCallbackUrlWithoutPathIsSignedWithSlash(): void
    {
        $body = '{"status":"delivered"}';
        $date = 'Wed, 21 Oct 2026 07:55:00 GMT';
        $signature = hash_hmac('sha256', 'post,application/json,/,' . $body . ',' . $date, self::TEST_SECRET);

        foreach (['', '/'] as $requestPath) {
            $this->assertTrue(WebhookSignatureVerifier::verify(
                $signature,
                self::TEST_SECRET,
                'POST',
                $requestPath,
                $body,
                $date,
                'application/json'
            ));
        }

        $request = new ServerRequest(
            'POST',
            'https://client.example.invalid',
            [
                'Content-Type'              => 'application/json',
                'Date'                      => $date,
                self::TEST_SIGNATURE_HEADER => $signature,
            ],
            $body
        );

        $this->assertSame('', $request->getUri()->getPath());
        $this->assertTrue(WebhookSignatureVerifier::verifyPsr7Request(
            $request,
            self::TEST_SECRET,
            self::TEST_SIGNATURE_HEADER
        ));
    }
}
