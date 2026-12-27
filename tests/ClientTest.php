<?php

declare(strict_types=1);

namespace Rayo\SmsSdk\Tests;

use DateTimeImmutable;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Rayo\SmsSdk\Client;
use Rayo\SmsSdk\Exceptions\RayoException;
use Rayo\SmsSdk\Models\BalanceResponse;
use Rayo\SmsSdk\Models\DeleteScheduleResponse;
use Rayo\SmsSdk\Models\DeliveryStatus;
use Rayo\SmsSdk\Models\Message;
use Rayo\SmsSdk\Models\MessagesQuery;
use Rayo\SmsSdk\Models\MessagesResponse;
use Rayo\SmsSdk\Models\PreviewSmsRequest;
use Rayo\SmsSdk\Models\PreviewSmsResponse;
use Rayo\SmsSdk\Models\ScheduleStateChangeResponse;
use Rayo\SmsSdk\Models\SenderId;
use Rayo\SmsSdk\Models\SenderIdsQuery;
use Rayo\SmsSdk\Models\SenderIdsResponse;
use Rayo\SmsSdk\Models\SmsCreditSale;
use Rayo\SmsSdk\Models\SmsCreditSalesQuery;
use Rayo\SmsSdk\Models\SmsCreditSalesResponse;
use Rayo\SmsSdk\Models\SmsDeliveryStatusItem;
use Rayo\SmsSdk\Models\SmsRequest;
use Rayo\SmsSdk\Models\SmsSchedule;
use Rayo\SmsSdk\Models\SmsResponse;

class ClientTest extends TestCase
{
    private const TEST_API_KEY = '00000000-0000-0000-0000-000000000000';
    private const TEST_BASE_URL = 'https://api.example.invalid';

    /**
     * @param Response[] $responses
     * @param array<int, array<string, mixed>> $history
     */
    private function createMockClient(array $responses, array &$history = [], string $baseUrl = self::TEST_BASE_URL): Client
    {
        $mock = new MockHandler($responses);
        $handlerStack = HandlerStack::create($mock);
        $handlerStack->push(Middleware::history($history));

        return new Client(self::TEST_API_KEY, $baseUrl, [
            'handler' => $handlerStack,
        ]);
    }

    public function testConstructorRequiresNonEmptyApiKey(): void
    {
        $this->expectException(RayoException::class);
        $this->expectExceptionMessage('API Key cannot be empty.');

        new Client('   ', self::TEST_BASE_URL);
    }

    public function testConstructorRequiresBaseUrl(): void
    {
        $this->expectException(RayoException::class);
        $this->expectExceptionMessage('Base URL is required');

        new Client(self::TEST_API_KEY);
    }

    public function testConstructorAcceptsOptionsArrayAsSecondArgument(): void
    {
        $client = new Client(self::TEST_API_KEY, [
            'base_url' => 'https://api.example.invalid',
            'timeout'  => 5.0,
        ]);

        $this->assertSame('https://api.example.invalid/v1/', $client->getBaseUrl());
    }

    public function testBaseUrlNormalization(): void
    {
        $client1 = new Client(self::TEST_API_KEY, 'https://api.example.invalid');
        $this->assertSame('https://api.example.invalid/v1/', $client1->getBaseUrl());

        $client2 = new Client(self::TEST_API_KEY, 'https://api.example.invalid/');
        $this->assertSame('https://api.example.invalid/v1/', $client2->getBaseUrl());

        $client3 = new Client(self::TEST_API_KEY, 'https://api.example.invalid/v1');
        $this->assertSame('https://api.example.invalid/v1/', $client3->getBaseUrl());

        $client4 = new Client(self::TEST_API_KEY, 'https://api.example.invalid/v1/');
        $this->assertSame('https://api.example.invalid/v1/', $client4->getBaseUrl());
    }

    public function testConstructorRejectsInvalidBaseUrl(): void
    {
        $this->expectException(RayoException::class);
        $this->expectExceptionMessage('Invalid base URL provided');

        new Client(self::TEST_API_KEY, 'not-a-valid-url');
    }

    public function testBearerPrefixInApiKeyIsNotDuplicated(): void
    {
        $history = [];
        $mock = new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'request_id' => 'req-1',
                'balance'    => ['credits' => 100.0],
            ])),
        ]);
        $handlerStack = HandlerStack::create($mock);
        $handlerStack->push(Middleware::history($history));

        $client = new Client('Bearer ' . self::TEST_API_KEY, self::TEST_BASE_URL, [
            'handler' => $handlerStack,
        ]);

        $client->getBalance();

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('Bearer ' . self::TEST_API_KEY, $request->getHeaderLine('Authorization'));
    }

    public function testSendSmsWithArrayPayload(): void
    {
        $history = [];
        $responsePayload = [
            'result' => [
                'username'             => 'demo_user',
                'resultCode'           => '1',
                'resultDescription'    => 'SUCCESS',
                'clientRequestId'      => 'req-9543212',
                'smsServerRequestId'   => 'cc479845-0f15-4ae7-b645-6ef6489868c1',
                'smsRequestScheduleId' => null,
            ],
            'error' => null,
        ];

        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode($responsePayload)),
        ], $history);

        $response = $client->sendSms([
            'fromLabel'                 => 'SENDERID',
            'toMobileNumber'            => '306900000001',
            'smsBody'                   => 'Hello from PHP SDK!',
            'clientRequestId'           => 'req-9543212',
            'callbackWhenProcessedFlag' => true,
            'simulateSendFlag'          => true,
            'concatFlag'                => true,
        ]);

        $this->assertInstanceOf(SmsResponse::class, $response);
        $this->assertTrue($response->isSuccess());
        $this->assertFalse($response->isScheduled());
        $this->assertSame('demo_user', $response->getUsername());
        $this->assertSame('1', $response->getResultCode());
        $this->assertSame('SUCCESS', $response->getResultDescription());
        $this->assertSame('req-9543212', $response->getClientRequestId());
        $this->assertSame('cc479845-0f15-4ae7-b645-6ef6489868c1', $response->getSmsServerRequestId());
        $this->assertNull($response->getSmsRequestScheduleId());
        $this->assertNull($response->getError());

        // ArrayAccess compatibility
        $this->assertSame('cc479845-0f15-4ae7-b645-6ef6489868c1', $response['result']['smsServerRequestId']);

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('https://api.example.invalid/v1/send_sms', (string) $request->getUri());
        $this->assertSame('Bearer ' . self::TEST_API_KEY, $request->getHeaderLine('Authorization'));
        $this->assertSame('application/json', $request->getHeaderLine('Accept'));

        $sentBody = json_decode((string) $request->getBody(), true);
        $this->assertSame([
            'fromLabel'                 => 'SENDERID',
            'smsBody'                   => 'Hello from PHP SDK!',
            'toMobileNumber'            => '306900000001',
            'clientRequestId'           => 'req-9543212',
            'callbackWhenProcessedFlag' => true,
            'simulateSendFlag'          => true,
            'concatFlag'                => true,
        ], $sentBody);
    }

    public function testSendSmsWithCallbackIdAndSchedule(): void
    {
        $history = [];
        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode([
                'result' => [
                    'username'             => 'demo_user',
                    'resultCode'           => '1',
                    'resultDescription'    => 'SUCCESS',
                    'clientRequestId'      => null,
                    'smsServerRequestId'   => null,
                    'smsRequestScheduleId' => 'e0b107da-669a-40f5-b4d0-24fc70409307',
                ],
                'error' => null,
            ])),
        ], $history);

        $response = $client->sendSms([
            'fromLabel'                 => 'SENDERID',
            'toMobileNumber'            => '306900000001',
            'smsBody'                   => 'Hello from PHP SDK!',
            'callbackWhenProcessedFlag' => true,
            'callbackId'                => '019b17c4-7c52-7d3a-9f5e-2b6a1c8d4e70',
            'schedule'                  => ['type' => 'one_off', 'startsAt' => '2026-12-13T11:34:29+02:00'],
        ]);

        $this->assertTrue($response->isScheduled());
        $this->assertSame([
            'fromLabel'                 => 'SENDERID',
            'smsBody'                   => 'Hello from PHP SDK!',
            'toMobileNumber'            => '306900000001',
            'callbackWhenProcessedFlag' => true,
            'callbackId'                => '019b17c4-7c52-7d3a-9f5e-2b6a1c8d4e70',
            'schedule'                  => ['type' => 'one_off', 'startsAt' => '2026-12-13T11:34:29+02:00'],
        ], json_decode((string) $history[0]['request']->getBody(), true));
    }

    public function testSendSmsRejectsEmptyCallbackIdWithoutSendingRequest(): void
    {
        $history = [];
        $client = $this->createMockClient([], $history);

        try {
            $client->sendSms([
                'fromLabel'                 => 'SENDERID',
                'toMobileNumber'            => '306900000001',
                'smsBody'                   => 'Test',
                'callbackWhenProcessedFlag' => true,
                'callbackId'                => false,
            ]);
            $this->fail('Expected RayoException to be thrown.');
        } catch (RayoException $e) {
            $this->assertStringContainsString("The 'callbackId' field cannot be empty.", $e->getMessage());
        }

        $this->assertCount(0, $history);
    }

    public function testSendSmsError422WithUnknownCallbackId(): void
    {
        $client = $this->createMockClient([
            new Response(422, ['Content-Type' => 'application/json'], (string) json_encode([
                'result' => [
                    'username'             => 'demo_user',
                    'resultCode'           => '0',
                    'resultDescription'    => 'ERROR: callbackId is not the id of one of your callbacks',
                    'clientRequestId'      => null,
                    'smsServerRequestId'   => null,
                    'smsRequestScheduleId' => null,
                ],
                'error' => 'Callback is not found',
            ])),
        ]);

        try {
            $client->sendSms([
                'fromLabel'                 => 'SENDERID',
                'toMobileNumber'            => '306900000001',
                'smsBody'                   => 'Test',
                'callbackWhenProcessedFlag' => true,
                'callbackId'                => '00000000-0000-0000-0000-000000000000',
            ]);
            $this->fail('Expected RayoException to be thrown.');
        } catch (RayoException $e) {
            $this->assertSame(422, $e->getStatusCode());
            $this->assertSame('Callback is not found', $e->getErrorMessage());
            $this->assertSame('0', $e->getResultCode());
            $this->assertSame('ERROR: callbackId is not the id of one of your callbacks', $e->getResultDescription());
        }
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function refusedSendProvider(): array
    {
        $schedule = ['type' => 'one_off', 'startsAt' => '2026-12-13T11:34:29+02:00'];
        $scheduleError = 'Cannot create the SMS Request Schedule';
        $recipientsError = 'Recipients are missing';
        $recipientsDescription = 'ERROR: at least one of toMobileNumber and toGroup must have a recipient';
        $invalidError = 'Recipients are invalid';
        $invalidDescription = 'ERROR: toMobileNumber has no mobile number that we can send to: '
            . '+33639980001 (The country of the mobile number is not supported), 30690 (It is not a valid mobile number)';

        return [
            'schedule to an unknown group' => [
                ['toGroup' => 'Newsletter;Unknown', 'schedule' => $schedule],
                $scheduleError,
                'ERROR: To group is not Group of User',
            ],
            'schedule from an inactive sender ID' => [
                ['toMobileNumber' => '306900000001', 'schedule' => $schedule],
                $scheduleError,
                'ERROR: From label is not active',
            ],
            'schedule from an unconfirmed sender ID' => [
                ['toMobileNumber' => '306900000001', 'schedule' => $schedule],
                $scheduleError,
                'ERROR: From label is not confirmed',
            ],
            'schedule with only separators as recipients' => [
                ['toMobileNumber' => ';,', 'toGroup' => ';', 'schedule' => $schedule],
                $recipientsError,
                $recipientsDescription,
            ],
            'immediate send with only separators as recipients' => [
                ['toMobileNumber' => ';,', 'toGroup' => ';'],
                $recipientsError,
                $recipientsDescription,
            ],
            'schedule without any valid mobile number' => [
                ['toMobileNumber' => '+33639980001;30690', 'schedule' => $schedule],
                $invalidError,
                $invalidDescription,
            ],
            'immediate send without any valid mobile number' => [
                ['toMobileNumber' => '+33639980001;30690'],
                $invalidError,
                $invalidDescription,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('refusedSendProvider')]
    public function testSendSmsError422WithRefusedSenderOrRecipients(
        array $payload,
        string $error,
        string $resultDescription
    ): void {
        $history = [];
        $client = $this->createMockClient([
            new Response(422, ['Content-Type' => 'application/json'], (string) json_encode([
                'result' => [
                    'username'             => 'demo_user',
                    'resultCode'           => '0',
                    'resultDescription'    => $resultDescription,
                    'clientRequestId'      => null,
                    'smsServerRequestId'   => null,
                    'smsRequestScheduleId' => null,
                ],
                'error' => $error,
            ])),
        ], $history);

        try {
            $client->sendSms(['fromLabel' => 'SENDERID', 'smsBody' => 'Test'] + $payload);
            $this->fail('Expected RayoException to be thrown.');
        } catch (RayoException $e) {
            $this->assertSame(422, $e->getStatusCode());
            $this->assertSame($error, $e->getErrorMessage());
            $this->assertSame('0', $e->getResultCode());
            $this->assertSame($resultDescription, $e->getResultDescription());
        }

        $this->assertCount(1, $history);
        $this->assertEquals(
            ['fromLabel' => 'SENDERID', 'smsBody' => 'Test'] + $payload,
            json_decode((string) $history[0]['request']->getBody(), true)
        );
    }

    public function testSendSmsWithModelAndRecurringSchedule(): void
    {
        $history = [];
        $scheduledTime = new DateTimeImmutable('2026-12-13T11:34:29+02:00');
        $responsePayload = [
            'result' => [
                'username'             => 'demo_user',
                'resultCode'           => '1',
                'resultDescription'    => 'SUCCESS',
                'clientRequestId'      => 'sched-1',
                'smsServerRequestId'   => null,
                'smsRequestScheduleId' => 'e0b107da-669a-40f5-b4d0-24fc70409307',
            ],
            'error' => null,
        ];

        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode($responsePayload)),
        ], $history);

        $smsRequest = new SmsRequest(
            'SENDERID',
            'Scheduled promotional message',
            ['306900000001', '306900000002'],
            ['VIP Customers', 'Newsletter'],
            'sched-1',
            false,
            true,
            true,
            SmsSchedule::recurring(
                'cron(30 9 ? * MON-FRI *)',
                'Europe/Athens',
                $scheduledTime,
                new DateTimeImmutable('2027-03-01T09:30:00+02:00')
            )
        );

        $response = $client->sendSms($smsRequest);

        $this->assertTrue($response->isSuccess());
        $this->assertTrue($response->isScheduled());
        $this->assertNull($response->getSmsServerRequestId());
        $this->assertSame('e0b107da-669a-40f5-b4d0-24fc70409307', $response->getSmsRequestScheduleId());

        $sentBody = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('306900000001;306900000002', $sentBody['toMobileNumber']);
        $this->assertSame('VIP Customers;Newsletter', $sentBody['toGroup']);
        $this->assertSame([
            'type' => 'recurring',
            'startsAt' => '2026-12-13T11:34:29+02:00',
            'expression' => 'cron(30 9 ? * MON-FRI *)',
            'timezone' => 'Europe/Athens',
            'endsAt' => '2027-03-01T09:30:00+02:00',
        ], $sentBody['schedule']);
    }

    public function testPreviewSms(): void
    {
        $history = [];
        $responsePayload = [
            'requestId'          => '7d6939ec-7213-4bf9-9b41-2902b54cfa71',
            'destinationCountry' => 'GR',
            'encoding'           => 'unicode',
            'characters'         => 71,
            'parts'              => 2,
            'creditsPerPart'     => 1.5,
            'credits'            => 3.0,
        ];

        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode($responsePayload)),
        ], $history);

        $smsBody = str_repeat('a', 69) . '😀';
        $preview = $client->previewSms(['smsBody' => $smsBody, 'toMobileNumber' => '306900000001']);

        $this->assertInstanceOf(PreviewSmsResponse::class, $preview);
        $this->assertSame('7d6939ec-7213-4bf9-9b41-2902b54cfa71', $preview->getRequestId());
        $this->assertSame('GR', $preview->getDestinationCountry());
        $this->assertSame(PreviewSmsResponse::ENCODING_UNICODE, $preview->getEncoding());
        $this->assertSame(71, $preview->getCharacters());
        $this->assertSame(2, $preview->getParts());
        $this->assertSame(1.5, $preview->getCreditsPerPart());
        $this->assertSame(3.0, $preview->getCredits());

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('https://api.example.invalid/v1/preview_sms', (string) $request->getUri());
        $this->assertSame('Bearer ' . self::TEST_API_KEY, $request->getHeaderLine('Authorization'));
        $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));
        $this->assertSame(
            ['smsBody' => $smsBody, 'toMobileNumber' => '306900000001'],
            json_decode((string) $request->getBody(), true)
        );
    }

    public function testPreviewSmsWithModelAndWithoutMobileNumber(): void
    {
        $history = [];
        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode([
                'requestId'          => 'req-1',
                'destinationCountry' => 'GR',
                'encoding'           => 'gsm',
                'characters'         => 23,
                'parts'              => 1,
                'creditsPerPart'     => 1.0,
                'credits'            => 1.0,
            ])),
        ], $history);

        $preview = $client->previewSms(new PreviewSmsRequest('Your order has shipped.'));

        $this->assertSame(PreviewSmsResponse::ENCODING_GSM, $preview->getEncoding());
        $this->assertSame(1.0, $preview->getCredits());
        // The API refuses unknown properties, so nothing else may be sent.
        $this->assertSame(
            ['smsBody' => 'Your order has shipped.'],
            json_decode((string) $history[0]['request']->getBody(), true)
        );
    }

    public function testPreviewSmsRejectsInvalidPayloadWithoutSendingRequest(): void
    {
        $history = [];
        $client = $this->createMockClient([], $history);

        try {
            $client->previewSms(['smsBody' => 'Hello', 'toGroup' => 'Newsletter']);
            $this->fail('Expected RayoException to be thrown.');
        } catch (RayoException $e) {
            $this->assertSame('Unexpected preview field: toGroup.', $e->getMessage());
        }

        $this->assertCount(0, $history);
    }

    public function testPreviewSmsRejectsPayloadOfAnotherType(): void
    {
        $client = $this->createMockClient([]);

        $this->expectException(RayoException::class);
        $this->expectExceptionMessage('Payload must be an instance of PreviewSmsRequest or an associative array.');

        $client->previewSms('Hello');
    }

    public function testPreviewSmsError422WithUnsupportedCountry(): void
    {
        $error = 'To mobile number has the country code of a country that is not supported';
        $client = $this->createMockClient([
            new Response(422, ['Content-Type' => 'application/json'], (string) json_encode([
                'result' => [
                    'username'          => 'demo_user',
                    'resultCode'        => '0',
                    'resultDescription' => 'ERROR: ' . $error,
                ],
                'error' => $error,
            ])),
        ]);

        try {
            $client->previewSms(['smsBody' => 'Hello', 'toMobileNumber' => '+33639980001']);
            $this->fail('Expected RayoException to be thrown.');
        } catch (RayoException $e) {
            $this->assertSame(422, $e->getStatusCode());
            $this->assertSame($error, $e->getErrorMessage());
            $this->assertSame('0', $e->getResultCode());
            $this->assertSame('ERROR: ' . $error, $e->getResultDescription());
        }
    }

    public function testGetBalance(): void
    {
        $history = [];
        $responsePayload = [
            'request_id' => '7d6939ec-7213-4bf9-9b41-2902b54cfa71',
            'balance'    => [
                'credits' => 4240.5,
            ],
        ];

        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode($responsePayload)),
        ], $history);

        $balance = $client->getBalance();

        $this->assertInstanceOf(BalanceResponse::class, $balance);
        $this->assertSame('7d6939ec-7213-4bf9-9b41-2902b54cfa71', $balance->getRequestId());
        $this->assertSame(4240.5, $balance->getCredits());
        $this->assertSame(4240.5, $balance['balance']['credits']);

        $request = $history[0]['request'];
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('https://api.example.invalid/v1/balance_in_credits', (string) $request->getUri());
    }

    public function testCheckStatusByServerRequestId(): void
    {
        $history = [];
        $responsePayload = [
            [
                'smsServerRequestId'       => 'cc479845-0f15-4ae7-b645-6ef6489868c1',
                'clientRequestId'          => '20240316203045',
                'internalSmsOutDeliveryId' => '019ae21c-46c0-7c3a-9b1e-5f0e8a3d2c71',
                'mobileNumber'             => '306900000001',
                'status'                   => DeliveryStatus::DELIVERED,
            ],
            [
                'smsServerRequestId'       => 'cc479845-0f15-4ae7-b645-6ef6489868c1',
                'clientRequestId'          => '20240316203045',
                'internalSmsOutDeliveryId' => '019ae21c-46c0-7c3a-9b1e-5f0e8a3d2c72',
                'mobileNumber'             => '306900000002',
                'status'                   => DeliveryStatus::SENT,
            ],
        ];

        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode($responsePayload)),
        ], $history);

        $statuses = $client->checkStatusByServerRequestId('cc479845-0f15-4ae7-b645-6ef6489868c1');

        $this->assertCount(2, $statuses);
        $this->assertContainsOnlyInstancesOf(SmsDeliveryStatusItem::class, $statuses);

        $this->assertSame('cc479845-0f15-4ae7-b645-6ef6489868c1', $statuses[0]->getSmsServerRequestId());
        $this->assertSame('20240316203045', $statuses[0]->getClientRequestId());
        $this->assertSame('019ae21c-46c0-7c3a-9b1e-5f0e8a3d2c71', $statuses[0]->getInternalSmsOutDeliveryId());
        $this->assertSame('306900000001', $statuses[0]->getMobileNumber());
        $this->assertSame(DeliveryStatus::DELIVERED, $statuses[0]->getStatus());
        $this->assertTrue($statuses[0]->isDelivered());
        $this->assertTrue($statuses[0]->isFinalStatus());

        $this->assertFalse($statuses[1]->isDelivered());
        $this->assertFalse($statuses[1]->isFinalStatus());

        $request = $history[0]['request'];
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame(
            'https://api.example.invalid/v1/check_status?smsServerRequestId=cc479845-0f15-4ae7-b645-6ef6489868c1',
            (string) $request->getUri()
        );
    }

    public function testCheckStatusByClientRequestId(): void
    {
        $history = [];
        $responsePayload = [
            [
                'smsServerRequestId'       => 'cc479845-0f15-4ae7-b645-6ef6489868c1',
                'clientRequestId'          => 'client-123',
                'internalSmsOutDeliveryId' => '019ae21c-46c0-7c3a-9b1e-5f0e8a3d2c71',
                'mobileNumber'             => '306900000001',
                'status'                   => DeliveryStatus::NEW,
            ],
        ];

        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode($responsePayload)),
        ], $history);

        $statuses = $client->checkStatusByClientRequestId('client-123');

        $this->assertCount(1, $statuses);
        $this->assertSame('client-123', $statuses[0]->getClientRequestId());

        $request = $history[0]['request'];
        $this->assertSame(
            'https://api.example.invalid/v1/check_status?clientRequestId=client-123',
            (string) $request->getUri()
        );
    }

    public function testCheckStatusReturnsNullClientRequestIdForRequestSentWithoutOne(): void
    {
        $responsePayload = [
            [
                'smsServerRequestId'       => 'cc479845-0f15-4ae7-b645-6ef6489868c1',
                'clientRequestId'          => null,
                'internalSmsOutDeliveryId' => '019ae21c-46c0-7c3a-9b1e-5f0e8a3d2c71',
                'mobileNumber'             => '306900000001',
                'status'                   => DeliveryStatus::SENT,
            ],
        ];

        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode($responsePayload)),
        ]);

        $statuses = $client->checkStatusByServerRequestId('cc479845-0f15-4ae7-b645-6ef6489868c1');

        $this->assertCount(1, $statuses);
        $this->assertNull($statuses[0]->getClientRequestId());
        $this->assertSame('cc479845-0f15-4ae7-b645-6ef6489868c1', $statuses[0]->getSmsServerRequestId());
    }

    public function testCheckStatusByClientRequestIdReturnsMessagesOfEveryMatchingRequest(): void
    {
        $responsePayload = [
            [
                'smsServerRequestId'       => 'cc479845-0f15-4ae7-b645-6ef6489868c1',
                'clientRequestId'          => 'client-123',
                'internalSmsOutDeliveryId' => '019ae21c-46c0-7c3a-9b1e-5f0e8a3d2c71',
                'mobileNumber'             => '306900000001',
                'status'                   => DeliveryStatus::DELIVERED,
            ],
            [
                'smsServerRequestId'       => 'b2f1c3d4-5e6f-4a7b-8c9d-0e1f2a3b4c5d',
                'clientRequestId'          => 'client-123',
                'internalSmsOutDeliveryId' => '019ae21c-46c0-7c3a-9b1e-5f0e8a3d2c72',
                'mobileNumber'             => '306900000001',
                'status'                   => DeliveryStatus::SENT,
            ],
        ];

        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode($responsePayload)),
        ]);

        $statuses = $client->checkStatusByClientRequestId('client-123');

        $this->assertCount(2, $statuses);
        $this->assertSame('cc479845-0f15-4ae7-b645-6ef6489868c1', $statuses[0]->getSmsServerRequestId());
        $this->assertSame('b2f1c3d4-5e6f-4a7b-8c9d-0e1f2a3b4c5d', $statuses[1]->getSmsServerRequestId());
        $this->assertSame('client-123', $statuses[0]->getClientRequestId());
        $this->assertSame('client-123', $statuses[1]->getClientRequestId());
    }

    public function testCheckStatusThrowsWhenNeitherIdentifierProvided(): void
    {
        $client = $this->createMockClient([]);

        $this->expectException(RayoException::class);
        $this->expectExceptionMessage("Either 'smsServerRequestId' or 'clientRequestId' must be provided.");

        $client->checkStatus();
    }

    public function testCheckStatusThrowsWhenBothIdentifiersProvided(): void
    {
        $client = $this->createMockClient([]);

        $this->expectException(RayoException::class);
        $this->expectExceptionMessage("Provide either 'smsServerRequestId' or 'clientRequestId', not both.");

        $client->checkStatus('server-id', 'client-id');
    }

    public function testDeleteSchedule(): void
    {
        $history = [];
        $scheduleId = 'e0b107da-669a-40f5-b4d0-24fc70409307';
        $responsePayload = [
            'result' => [
                'username'             => 'demo_user',
                'resultCode'           => '1',
                'resultDescription'    => 'SUCCESS',
                'smsRequestScheduleId' => $scheduleId,
            ],
        ];

        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode($responsePayload)),
        ], $history);

        $response = $client->deleteSchedule($scheduleId);

        $this->assertInstanceOf(DeleteScheduleResponse::class, $response);
        $this->assertTrue($response->isSuccess());
        $this->assertSame('demo_user', $response->getUsername());
        $this->assertSame('1', $response->getResultCode());
        $this->assertSame('SUCCESS', $response->getResultDescription());
        $this->assertSame($scheduleId, $response->getSmsRequestScheduleId());

        $request = $history[0]['request'];
        $this->assertSame('DELETE', $request->getMethod());
        $this->assertSame(
            'https://api.example.invalid/v1/sms_request_schedules/' . $scheduleId,
            (string) $request->getUri()
        );
    }

    public function testDeleteScheduleRejectsEmptyId(): void
    {
        $client = $this->createMockClient([]);

        $this->expectException(RayoException::class);
        $this->expectExceptionMessage('Schedule ID cannot be empty.');

        $client->deleteSchedule('   ');
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function scheduleStateChangeProvider(): array
    {
        return [
            'disable'                         => ['disableSchedule', 'disable', 'disabled'],
            'disable via operationId alias'   => ['disableSmsRequestSchedule', 'disable', 'disabled'],
            'enable'                          => ['enableSchedule', 'enable', 'active'],
            'enable via operationId alias'    => ['enableSmsRequestSchedule', 'enable', 'active'],
            'enable of an ended recurring'    => ['enableSchedule', 'enable', 'expired'],
        ];
    }

    #[DataProvider('scheduleStateChangeProvider')]
    public function testScheduleStateChange(string $method, string $action, string $state): void
    {
        $history = [];
        $scheduleId = 'e0b107da-669a-40f5-b4d0-24fc70409307';
        $responsePayload = [
            'result' => [
                'username'                => 'demo_user',
                'resultCode'              => '1',
                'resultDescription'       => 'SUCCESS',
                'smsRequestScheduleId'    => $scheduleId,
                'smsRequestScheduleState' => $state,
            ],
        ];

        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode($responsePayload)),
        ], $history);

        $response = $client->{$method}(' ' . $scheduleId . ' ');

        $this->assertInstanceOf(ScheduleStateChangeResponse::class, $response);
        $this->assertTrue($response->isSuccess());
        $this->assertSame('demo_user', $response->getUsername());
        $this->assertSame($scheduleId, $response->getSmsRequestScheduleId());
        $this->assertSame($state, $response->getSmsRequestScheduleState());

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('PUT', $request->getMethod());
        $this->assertSame(
            'https://api.example.invalid/v1/sms_request_schedules/' . $scheduleId . '/' . $action,
            (string) $request->getUri()
        );
        $this->assertSame('Bearer ' . self::TEST_API_KEY, $request->getHeaderLine('Authorization'));
        $this->assertSame('', (string) $request->getBody());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function scheduleStateChangeMethodProvider(): array
    {
        return [
            'disable' => ['disableSchedule'],
            'enable'  => ['enableSchedule'],
        ];
    }

    #[DataProvider('scheduleStateChangeMethodProvider')]
    public function testScheduleStateChangeRejectsEmptyId(string $method): void
    {
        $history = [];
        $client = $this->createMockClient([], $history);

        try {
            $client->{$method}('   ');
            $this->fail('Expected RayoException to be thrown.');
        } catch (RayoException $e) {
            $this->assertSame('Schedule ID cannot be empty.', $e->getMessage());
        }

        $this->assertCount(0, $history);
    }

    public function testScheduleStateChangeUrlEncodesId(): void
    {
        $history = [];
        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode(['result' => []])),
        ], $history);

        $client->disableSchedule('a/b c');

        $this->assertSame(
            'https://api.example.invalid/v1/sms_request_schedules/a%2Fb%20c/disable',
            (string) $history[0]['request']->getUri()
        );
    }

    public function testDisableScheduleError422(): void
    {
        $message = 'Problem disabling SMS Request Schedule: error only an active schedule can be disabled';
        $client = $this->createMockClient([
            new Response(422, ['Content-Type' => 'application/json'], (string) json_encode(['error' => $message])),
        ]);

        try {
            $client->disableSchedule('e0b107da-669a-40f5-b4d0-24fc70409307');
            $this->fail('Expected RayoException to be thrown.');
        } catch (RayoException $e) {
            $this->assertSame(422, $e->getStatusCode());
            $this->assertSame($message, $e->getErrorMessage());
            $this->assertSame('API Request Failed: ' . $message, $e->getMessage());
        }
    }

    public function testEnableScheduleError422WithInactiveSender(): void
    {
        $message = 'Problem enabling SMS Request Schedule: error From label is not active';
        $client = $this->createMockClient([
            new Response(422, ['Content-Type' => 'application/json'], (string) json_encode(['error' => $message])),
        ]);

        try {
            $client->enableSchedule('e0b107da-669a-40f5-b4d0-24fc70409307');
            $this->fail('Expected RayoException to be thrown.');
        } catch (RayoException $e) {
            $this->assertSame(422, $e->getStatusCode());
            $this->assertSame($message, $e->getErrorMessage());
            $this->assertSame('API Request Failed: ' . $message, $e->getMessage());
        }
    }

    public function testEnableScheduleError404(): void
    {
        $client = $this->createMockClient([
            new Response(404, [], ''),
        ]);

        try {
            $client->enableSchedule('00000000-0000-0000-0000-000000000001');
            $this->fail('Expected RayoException to be thrown.');
        } catch (RayoException $e) {
            $this->assertSame(404, $e->getStatusCode());
            $this->assertStringContainsString('Not Found (404)', $e->getMessage());
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function scheduleOperationProvider(): array
    {
        return [
            'delete'  => ['deleteSchedule', 'DELETE'],
            'disable' => ['disableSchedule', 'PUT'],
            'enable'  => ['enableSchedule', 'PUT'],
        ];
    }

    #[DataProvider('scheduleOperationProvider')]
    public function testScheduleOperationTemporaryFailureThrowsServerErrorWithoutRetrying(
        string $method,
        string $httpMethod
    ): void {
        $history = [];
        $client = $this->createMockClient([
            new Response(500, ['Content-Type' => 'application/json'], (string) json_encode([
                'status' => 500,
                'error'  => 'Internal Server Error',
            ])),
        ], $history);

        try {
            $client->{$method}('e0b107da-669a-40f5-b4d0-24fc70409307');
            $this->fail('Expected RayoException to be thrown.');
        } catch (RayoException $e) {
            $this->assertSame(500, $e->getStatusCode());
            $this->assertSame('Internal Server Error', $e->getErrorMessage());
            $this->assertSame('API Request Failed: Internal Server Error', $e->getMessage());
            $this->assertSame(['status' => 500, 'error' => 'Internal Server Error'], $e->getErrorPayload());
        }

        $this->assertCount(1, $history);
        $this->assertSame($httpMethod, $history[0]['request']->getMethod());
    }

    #[DataProvider('scheduleOperationProvider')]
    public function testScheduleOperationGatewayErrorWithoutJsonBodyKeepsStatus(
        string $method,
        string $httpMethod
    ): void {
        $history = [];
        $client = $this->createMockClient([
            new Response(503, ['Content-Type' => 'text/html'], '<html><body>Service Unavailable</body></html>'),
        ], $history);

        try {
            $client->{$method}('e0b107da-669a-40f5-b4d0-24fc70409307');
            $this->fail('Expected RayoException to be thrown.');
        } catch (RayoException $e) {
            $this->assertSame(503, $e->getStatusCode());
            $this->assertNull($e->getErrorPayload());
            $this->assertNull($e->getErrorMessage());
        }

        $this->assertCount(1, $history);
        $this->assertSame($httpMethod, $history[0]['request']->getMethod());
    }

    public function testDeleteScheduleError422WithDeliveryHistory(): void
    {
        $message = 'Problem destroying SMS Request Schedule: error cannot delete a schedule with delivery history';
        $client = $this->createMockClient([
            new Response(422, ['Content-Type' => 'application/json'], (string) json_encode(['error' => $message])),
        ]);

        try {
            $client->deleteSchedule('e0b107da-669a-40f5-b4d0-24fc70409307');
            $this->fail('Expected RayoException to be thrown.');
        } catch (RayoException $e) {
            $this->assertSame(422, $e->getStatusCode());
            $this->assertSame($message, $e->getErrorMessage());
            $this->assertSame('API Request Failed: ' . $message, $e->getMessage());
        }
    }

    /**
     * @param array<int, array<string, mixed>> $sales
     * @return array<string, mixed>
     */
    private static function smsCreditSalesPage(array $sales, ?string $nextCursor, string $sort = 'asc'): array
    {
        return [
            'requestId'      => '7d6939ec-7213-4bf9-9b41-2902b54cfa71',
            'timeZone'       => 'Europe/Athens',
            'smsCreditSales' => $sales,
            'pagination'     => [
                'limit'      => 25,
                'sort'       => $sort,
                'hasMore'    => $nextCursor !== null,
                'nextCursor' => $nextCursor,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function smsCreditSaleRow(string $id): array
    {
        return [
            'id'                      => $id,
            'amount'                  => 40.0,
            'vatPercentage'           => 24,
            'vatAmount'               => 9.6,
            'amountPaid'              => 49.6,
            'currency'                => 'EUR',
            'numberOfCredits'         => 1000,
            'paymentMethod'           => 'credit_or_debit_card',
            'acknowledged'            => true,
            'soldAtUtc'               => '2026-12-01T08:15:30Z',
            'soldAtInUserTimeZone'    => '2026-12-01T10:15:30+02:00',
            'createdAtUtc'            => '2026-12-01T08:15:30Z',
            'createdAtInUserTimeZone' => '2026-12-01T10:15:30+02:00',
        ];
    }

    public function testListSmsCreditSales(): void
    {
        $history = [];
        $saleId = '019ae21c-46c0-7c3a-9b1e-5f0e8a3d2c71';
        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode(
                self::smsCreditSalesPage([self::smsCreditSaleRow($saleId)], 'next-page-cursor', 'desc')
            )),
        ], $history);

        $page = $client->listSmsCreditSales([
            'sort'     => 'desc',
            'dateFrom' => '2026-12-01T00:00:00+02:00',
            'dateTo'   => new DateTimeImmutable('2027-01-01T00:00:00+02:00'),
        ]);

        $this->assertInstanceOf(SmsCreditSalesResponse::class, $page);
        $this->assertSame('7d6939ec-7213-4bf9-9b41-2902b54cfa71', $page->getRequestId());
        $this->assertSame('Europe/Athens', $page->getTimeZone());
        $this->assertSame(25, $page->getLimit());
        $this->assertSame('desc', $page->getSort());
        $this->assertTrue($page->hasMore());
        $this->assertSame('next-page-cursor', $page->getNextCursor());
        $this->assertCount(1, $page->getSmsCreditSales());
        $this->assertSame($saleId, $page->getSmsCreditSales()[0]->getId());
        $this->assertSame($saleId, $page['smsCreditSales'][0]['id']);

        $request = $history[0]['request'];
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('/v1/sms_credit_sales', $request->getUri()->getPath());
        // The + of an offset must reach the server as %2B, not as a space.
        $this->assertSame(
            'sort=desc&dateFrom=2026-12-01T00%3A00%3A00%2B02%3A00&dateTo=2027-01-01T00%3A00%3A00%2B02%3A00',
            $request->getUri()->getQuery()
        );
        $this->assertSame('Bearer ' . self::TEST_API_KEY, $request->getHeaderLine('Authorization'));
        $this->assertSame('application/json', $request->getHeaderLine('Accept'));
    }

    public function testListSmsCreditSalesWithoutQuerySendsNoParameters(): void
    {
        $history = [];
        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode(
                self::smsCreditSalesPage([], null)
            )),
        ], $history);

        $page = $client->listSmsCreditSales();

        $this->assertSame([], $page->getSmsCreditSales());
        $this->assertFalse($page->hasMore());
        $this->assertNull($page->getNextCursor());
        $this->assertSame('https://api.example.invalid/v1/sms_credit_sales', (string) $history[0]['request']->getUri());
    }

    public function testListSmsCreditSalesAcceptsQueryModel(): void
    {
        $history = [];
        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode(
                self::smsCreditSalesPage([], null)
            )),
        ], $history);

        $client->listSmsCreditSales(new SmsCreditSalesQuery(SmsCreditSalesQuery::SORT_ASC, null, null, 'abc-cursor'));

        $this->assertSame('sort=asc&cursor=abc-cursor', $history[0]['request']->getUri()->getQuery());
    }

    public function testListSmsCreditSalesRejectsInvalidQueryWithoutSendingRequest(): void
    {
        $history = [];
        $client = $this->createMockClient([], $history);

        try {
            $client->listSmsCreditSales(['dateFrom' => '2026-12-01']);
            $this->fail('Expected RayoException to be thrown.');
        } catch (RayoException $e) {
            $this->assertStringContainsString("The 'dateFrom' field must be an RFC 3339 date-time", $e->getMessage());
        }

        $this->assertSame([], $history);
    }

    public function testListSmsCreditSalesRejectsNonArrayQuery(): void
    {
        $client = $this->createMockClient([]);

        $this->expectException(RayoException::class);
        $this->expectExceptionMessage('Query must be an instance of SmsCreditSalesQuery or an associative array.');

        $client->listSmsCreditSales('sort=desc');
    }

    public function testListSmsCreditSalesError422(): void
    {
        $error = 'cursor was issued for sort=asc; send the same sort with it';
        $client = $this->createMockClient([
            new Response(422, ['Content-Type' => 'application/json'], (string) json_encode([
                'result' => [
                    'username'          => 'demo_user',
                    'resultCode'        => '0',
                    'resultDescription' => 'ERROR: ' . $error,
                ],
                'error' => $error,
            ])),
        ]);

        try {
            $client->listSmsCreditSales(['sort' => 'desc', 'cursor' => 'asc-cursor']);
            $this->fail('Expected RayoException to be thrown.');
        } catch (RayoException $e) {
            $this->assertSame(422, $e->getStatusCode());
            $this->assertSame($error, $e->getErrorMessage());
            $this->assertSame('0', $e->getResultCode());
        }
    }

    public function testIterateSmsCreditSalesFollowsCursorsWithSameQuery(): void
    {
        $history = [];
        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode(self::smsCreditSalesPage(
                [self::smsCreditSaleRow('00000000-0000-0000-0000-000000000001'), self::smsCreditSaleRow('00000000-0000-0000-0000-000000000002')],
                'cursor-page-2',
                'desc'
            ))),
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode(self::smsCreditSalesPage(
                [self::smsCreditSaleRow('00000000-0000-0000-0000-000000000003')],
                null,
                'desc'
            ))),
        ], $history);

        $sales = $client->iterateSmsCreditSales(['sort' => 'desc', 'dateFrom' => '2026-11-30T22:00:00Z']);
        $ids = array_map(static fn (SmsCreditSale $sale): string => $sale->getId(), iterator_to_array($sales));

        $this->assertSame([
            '00000000-0000-0000-0000-000000000001',
            '00000000-0000-0000-0000-000000000002',
            '00000000-0000-0000-0000-000000000003',
        ], $ids);
        $this->assertCount(2, $history);
        $this->assertSame('sort=desc&dateFrom=2026-11-30T22%3A00%3A00Z', $history[0]['request']->getUri()->getQuery());
        $this->assertSame(
            'sort=desc&dateFrom=2026-11-30T22%3A00%3A00Z&cursor=cursor-page-2',
            $history[1]['request']->getUri()->getQuery()
        );
    }

    public function testIterateSmsCreditSalesFetchesPagesLazily(): void
    {
        $history = [];
        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode(
                self::smsCreditSalesPage([self::smsCreditSaleRow('00000000-0000-0000-0000-000000000001')], 'cursor-page-2')
            )),
        ], $history);

        $sales = $client->iterateSmsCreditSales();
        $this->assertSame([], $history);

        $this->assertSame('00000000-0000-0000-0000-000000000001', $sales->current()->getId());
        $this->assertCount(1, $history);
    }

    public function testIterateSmsCreditSalesValidatesQueryWhenCalled(): void
    {
        $client = $this->createMockClient([]);

        $this->expectException(RayoException::class);
        $this->expectExceptionMessage("The 'sort' field must be 'asc' or 'desc'.");

        $client->iterateSmsCreditSales(['sort' => 'newest']);
    }

    /**
     * @param array<int, array<string, mixed>> $senderIds
     * @return array<string, mixed>
     */
    private static function senderIdsPage(array $senderIds, ?string $nextCursor, string $sort = 'asc', int $limit = 25): array
    {
        return [
            'requestId'  => '7d6939ec-7213-4bf9-9b41-2902b54cfa71',
            'timeZone'   => 'Europe/Athens',
            'senderIds'  => $senderIds,
            'pagination' => [
                'limit'      => $limit,
                'sort'       => $sort,
                'hasMore'    => $nextCursor !== null,
                'nextCursor' => $nextCursor,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function senderIdRow(string $id): array
    {
        return [
            'id'                      => $id,
            'label'                   => 'MYBRAND',
            'type'                    => 'text',
            'usable'                  => true,
            'active'                  => true,
            'confirmationState'       => 'confirmed',
            'createdAtUtc'            => '2026-12-01T08:15:30Z',
            'createdAtInUserTimeZone' => '2026-12-01T10:15:30+02:00',
        ];
    }

    public function testListSenderIds(): void
    {
        $history = [];
        $senderIdId = '01a230ac-54d0-7c3a-9b1e-5f0e8a3d2c71';
        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode(
                self::senderIdsPage([self::senderIdRow($senderIdId)], 'next-page-cursor', 'desc', 100)
            )),
        ], $history);

        $page = $client->listSenderIds(['sort' => 'desc', 'limit' => 100, 'usable' => true]);

        $this->assertInstanceOf(SenderIdsResponse::class, $page);
        $this->assertSame('7d6939ec-7213-4bf9-9b41-2902b54cfa71', $page->getRequestId());
        $this->assertSame('Europe/Athens', $page->getTimeZone());
        $this->assertSame(100, $page->getLimit());
        $this->assertSame('desc', $page->getSort());
        $this->assertTrue($page->hasMore());
        $this->assertSame('next-page-cursor', $page->getNextCursor());
        $this->assertCount(1, $page->getSenderIds());
        $this->assertSame($senderIdId, $page->getSenderIds()[0]->getId());
        $this->assertSame('MYBRAND', $page->getSenderIds()[0]->getLabel());
        $this->assertSame($senderIdId, $page['senderIds'][0]['id']);

        $request = $history[0]['request'];
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('/v1/sender_ids', $request->getUri()->getPath());
        $this->assertSame('sort=desc&limit=100&usable=true', $request->getUri()->getQuery());
        $this->assertSame('Bearer ' . self::TEST_API_KEY, $request->getHeaderLine('Authorization'));
        $this->assertSame('application/json', $request->getHeaderLine('Accept'));
    }

    public function testListSenderIdsWithoutQuerySendsNoParameters(): void
    {
        $history = [];
        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode(self::senderIdsPage([], null))),
        ], $history);

        $page = $client->listSenderIds();

        $this->assertSame([], $page->getSenderIds());
        $this->assertFalse($page->hasMore());
        $this->assertNull($page->getNextCursor());
        $this->assertSame('https://api.example.invalid/v1/sender_ids', (string) $history[0]['request']->getUri());
    }

    public function testListSenderIdsAcceptsQueryModel(): void
    {
        $history = [];
        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode(self::senderIdsPage([], null))),
        ], $history);

        $client->listSenderIds(new SenderIdsQuery(usable: false, cursor: 'abc-cursor'));

        $this->assertSame('usable=false&cursor=abc-cursor', $history[0]['request']->getUri()->getQuery());
    }

    public function testListSenderIdsRejectsInvalidQueryWithoutSendingRequest(): void
    {
        $history = [];
        $client = $this->createMockClient([], $history);

        try {
            $client->listSenderIds(['usable' => 'yes']);
            $this->fail('Expected RayoException to be thrown.');
        } catch (RayoException $e) {
            $this->assertSame("The 'usable' field must be a boolean.", $e->getMessage());
        }

        $this->assertSame([], $history);
    }

    public function testListSenderIdsRejectsNonArrayQuery(): void
    {
        $client = $this->createMockClient([]);

        $this->expectException(RayoException::class);
        $this->expectExceptionMessage('Query must be an instance of SenderIdsQuery or an associative array.');

        $client->listSenderIds('usable=true');
    }

    public function testListSenderIdsError422(): void
    {
        $error = 'cursor was issued for sort=asc; send the same sort with it';
        $client = $this->createMockClient([
            new Response(422, ['Content-Type' => 'application/json'], (string) json_encode([
                'result' => [
                    'username'          => 'demo_user',
                    'resultCode'        => '0',
                    'resultDescription' => 'ERROR: ' . $error,
                ],
                'error' => $error,
            ])),
        ]);

        try {
            $client->listSenderIds(['sort' => 'desc', 'cursor' => 'asc-cursor']);
            $this->fail('Expected RayoException to be thrown.');
        } catch (RayoException $e) {
            $this->assertSame(422, $e->getStatusCode());
            $this->assertSame($error, $e->getErrorMessage());
            $this->assertSame('0', $e->getResultCode());
            $this->assertSame('ERROR: ' . $error, $e->getResultDescription());
        }
    }

    public function testIterateSenderIdsFollowsCursorsWithSameQuery(): void
    {
        $history = [];
        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode(self::senderIdsPage(
                [self::senderIdRow('00000000-0000-0000-0000-000000000001'), self::senderIdRow('00000000-0000-0000-0000-000000000002')],
                'cursor-page-2',
                'desc',
                2
            ))),
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode(self::senderIdsPage(
                [self::senderIdRow('00000000-0000-0000-0000-000000000003')],
                null,
                'desc',
                2
            ))),
        ], $history);

        $senderIds = $client->iterateSenderIds(['sort' => 'desc', 'limit' => 2, 'usable' => true]);
        $ids = array_map(static fn (SenderId $senderId): string => $senderId->getId(), iterator_to_array($senderIds));

        $this->assertSame([
            '00000000-0000-0000-0000-000000000001',
            '00000000-0000-0000-0000-000000000002',
            '00000000-0000-0000-0000-000000000003',
        ], $ids);
        $this->assertCount(2, $history);
        $this->assertSame('sort=desc&limit=2&usable=true', $history[0]['request']->getUri()->getQuery());
        $this->assertSame(
            'sort=desc&limit=2&usable=true&cursor=cursor-page-2',
            $history[1]['request']->getUri()->getQuery()
        );
    }

    public function testIterateSenderIdsFetchesPagesLazily(): void
    {
        $history = [];
        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode(
                self::senderIdsPage([self::senderIdRow('00000000-0000-0000-0000-000000000001')], 'cursor-page-2')
            )),
        ], $history);

        $senderIds = $client->iterateSenderIds();
        $this->assertSame([], $history);

        $this->assertSame('00000000-0000-0000-0000-000000000001', $senderIds->current()->getId());
        $this->assertCount(1, $history);
    }

    public function testIterateSenderIdsValidatesQueryWhenCalled(): void
    {
        $client = $this->createMockClient([]);

        $this->expectException(RayoException::class);
        $this->expectExceptionMessage("The 'limit' field must be from 1 to 100.");

        $client->iterateSenderIds(['limit' => 101]);
    }

    /**
     * @param array<int, array<string, mixed>> $messages
     * @return array<string, mixed>
     */
    private static function messagesPage(array $messages, ?string $nextCursor, string $sort = 'asc', int $limit = 25): array
    {
        return [
            'requestId'  => '7d6939ec-7213-4bf9-9b41-2902b54cfa71',
            'timeZone'   => 'Europe/Athens',
            'messages'   => $messages,
            'pagination' => [
                'limit'      => $limit,
                'sort'       => $sort,
                'hasMore'    => $nextCursor !== null,
                'nextCursor' => $nextCursor,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function messageRow(string $id): array
    {
        return [
            'id'                                => $id,
            'smsServerRequestId'                => '4e5aa0c6-58c1-4e3b-a54f-0b3e5d5b9c1d',
            'smsRequestScheduleId'              => null,
            'clientRequestId'                   => 'order-42',
            'senderId'                          => 'SENDERID',
            'mobileNumber'                      => '306900000001',
            'status'                            => 'delivered',
            'errorDescription'                  => null,
            'credits'                           => 1.0,
            'createdAtUtc'                      => '2026-12-01T08:15:30Z',
            'createdAtInUserTimeZone'           => '2026-12-01T10:15:30+02:00',
            'lastStatusUpdatedAtUtc'            => '2026-12-01T08:15:42Z',
            'lastStatusUpdatedAtInUserTimeZone' => '2026-12-01T10:15:42+02:00',
        ];
    }

    public function testListMessages(): void
    {
        $history = [];
        $messageId = '019ae21c-46c0-7c3a-9b1e-5f0e8a3d2c71';
        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode(
                self::messagesPage([self::messageRow($messageId)], 'next-page-cursor', 'desc', 100)
            )),
        ], $history);

        $page = $client->listMessages([
            'sort'                 => 'desc',
            'limit'                => 100,
            'dateFrom'             => '2026-12-01T00:00:00+02:00',
            'dateTo'               => new DateTimeImmutable('2027-01-01T00:00:00+02:00'),
            'status'               => [DeliveryStatus::NOT_DELIVERED, DeliveryStatus::ERROR],
            'mobileNumber'         => '+306900000001',
            'returnMessageContent' => true,
        ]);

        $this->assertInstanceOf(MessagesResponse::class, $page);
        $this->assertSame('7d6939ec-7213-4bf9-9b41-2902b54cfa71', $page->getRequestId());
        $this->assertSame('Europe/Athens', $page->getTimeZone());
        $this->assertSame(100, $page->getLimit());
        $this->assertSame('desc', $page->getSort());
        $this->assertTrue($page->hasMore());
        $this->assertSame('next-page-cursor', $page->getNextCursor());
        $this->assertCount(1, $page->getMessages());
        $this->assertSame($messageId, $page->getMessages()[0]->getId());
        $this->assertSame('4e5aa0c6-58c1-4e3b-a54f-0b3e5d5b9c1d', $page->getMessages()[0]->getSmsServerRequestId());
        $this->assertSame($messageId, $page['messages'][0]['id']);

        $request = $history[0]['request'];
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('/v1/messages', $request->getUri()->getPath());
        // The + of an offset or of a mobile number must reach the server as %2B, not as a space.
        $this->assertSame(
            'sort=desc&limit=100&dateFrom=2026-12-01T00%3A00%3A00%2B02%3A00&dateTo=2027-01-01T00%3A00%3A00%2B02%3A00'
            . '&status=not_delivered%2Cerror&mobileNumber=%2B306900000001&returnMessageContent=true',
            $request->getUri()->getQuery()
        );
        $this->assertSame('Bearer ' . self::TEST_API_KEY, $request->getHeaderLine('Authorization'));
        $this->assertSame('application/json', $request->getHeaderLine('Accept'));
    }

    public function testListMessagesWithoutQuerySendsNoParameters(): void
    {
        $history = [];
        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode(self::messagesPage([], null))),
        ], $history);

        $page = $client->listMessages();

        $this->assertSame([], $page->getMessages());
        $this->assertFalse($page->hasMore());
        $this->assertNull($page->getNextCursor());
        $this->assertSame('https://api.example.invalid/v1/messages', (string) $history[0]['request']->getUri());
    }

    public function testListMessagesAcceptsQueryModel(): void
    {
        $history = [];
        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode(self::messagesPage([], null))),
        ], $history);

        $client->listMessages(new MessagesQuery(
            clientRequestId: 'order 42',
            smsServerRequestId: ['4e5aa0c6-58c1-4e3b-a54f-0b3e5d5b9c1d', '019ae21c-0000-7000-8000-000000000001'],
            smsRequestScheduleId: 'e0b107da-669a-40f5-b4d0-24fc70409307',
            returnMessageContent: false,
            cursor: 'abc-cursor'
        ));

        $this->assertSame(
            'clientRequestId=order%2042'
            . '&smsServerRequestId=4e5aa0c6-58c1-4e3b-a54f-0b3e5d5b9c1d%2C019ae21c-0000-7000-8000-000000000001'
            . '&smsRequestScheduleId=e0b107da-669a-40f5-b4d0-24fc70409307&returnMessageContent=false&cursor=abc-cursor',
            $history[0]['request']->getUri()->getQuery()
        );
    }

    public function testListMessagesRejectsInvalidQueryWithoutSendingRequest(): void
    {
        $history = [];
        $client = $this->createMockClient([], $history);

        try {
            $client->listMessages(['limit' => 500]);
            $this->fail('Expected RayoException to be thrown.');
        } catch (RayoException $e) {
            $this->assertSame("The 'limit' field must be from 1 to 100.", $e->getMessage());
        }

        $this->assertSame([], $history);
    }

    public function testListMessagesRejectsNonArrayQuery(): void
    {
        $client = $this->createMockClient([]);

        $this->expectException(RayoException::class);
        $this->expectExceptionMessage('Query must be an instance of MessagesQuery or an associative array.');

        $client->listMessages('sort=desc');
    }

    public function testListMessagesError422(): void
    {
        $error = 'smsServerRequestId must be a comma-separated list of UUIDs';
        $client = $this->createMockClient([
            new Response(422, ['Content-Type' => 'application/json'], (string) json_encode([
                'result' => [
                    'username'          => 'demo_user',
                    'resultCode'        => '0',
                    'resultDescription' => 'ERROR: ' . $error,
                ],
                'error' => $error,
            ])),
        ]);

        try {
            $client->listMessages(['smsServerRequestId' => '1396522']);
            $this->fail('Expected RayoException to be thrown.');
        } catch (RayoException $e) {
            $this->assertSame(422, $e->getStatusCode());
            $this->assertSame($error, $e->getErrorMessage());
            $this->assertSame('0', $e->getResultCode());
            $this->assertSame('ERROR: ' . $error, $e->getResultDescription());
        }
    }

    public function testListMessagesError401(): void
    {
        $client = $this->createMockClient([new Response(401, [], '')]);

        try {
            $client->listMessages();
            $this->fail('Expected RayoException to be thrown.');
        } catch (RayoException $e) {
            $this->assertSame(401, $e->getStatusCode());
        }
    }

    public function testIterateMessagesFollowsCursorsWithSameQuery(): void
    {
        $history = [];
        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode(self::messagesPage(
                [self::messageRow('00000000-0000-0000-0000-000000000001'), self::messageRow('00000000-0000-0000-0000-000000000002')],
                'cursor-page-2',
                'desc',
                2
            ))),
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode(self::messagesPage(
                [self::messageRow('00000000-0000-0000-0000-000000000003')],
                null,
                'desc',
                2
            ))),
        ], $history);

        $messages = $client->iterateMessages(['sort' => 'desc', 'limit' => 2, 'status' => 'delivered']);
        $ids = array_map(static fn (Message $message): string => $message->getId(), iterator_to_array($messages));

        $this->assertSame([
            '00000000-0000-0000-0000-000000000001',
            '00000000-0000-0000-0000-000000000002',
            '00000000-0000-0000-0000-000000000003',
        ], $ids);
        $this->assertCount(2, $history);
        $this->assertSame('sort=desc&limit=2&status=delivered', $history[0]['request']->getUri()->getQuery());
        $this->assertSame(
            'sort=desc&limit=2&status=delivered&cursor=cursor-page-2',
            $history[1]['request']->getUri()->getQuery()
        );
    }

    public function testIterateMessagesFetchesPagesLazily(): void
    {
        $history = [];
        $client = $this->createMockClient([
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode(
                self::messagesPage([self::messageRow('00000000-0000-0000-0000-000000000001')], 'cursor-page-2')
            )),
        ], $history);

        $messages = $client->iterateMessages();
        $this->assertSame([], $history);

        $this->assertSame('00000000-0000-0000-0000-000000000001', $messages->current()->getId());
        $this->assertCount(1, $history);
    }

    public function testIterateMessagesValidatesQueryWhenCalled(): void
    {
        $client = $this->createMockClient([]);

        $this->expectException(RayoException::class);
        $this->expectExceptionMessage("The 'status' field must hold only delivery statuses");

        $client->iterateMessages(['status' => 'bounced']);
    }

    public function testError422UnprocessableEntityParsesStructuredDetails(): void
    {
        $errorBody = [
            'result' => [
                'username'             => 'demo_user',
                'resultCode'           => '0',
                'resultDescription'    => 'ERROR: From label does not belong to User',
                'clientRequestId'      => 'req-1',
                'smsServerRequestId'   => null,
                'smsRequestScheduleId' => null,
            ],
            'error' => 'Cannot save the SMS Request',
        ];

        $client = $this->createMockClient([
            new Response(422, ['Content-Type' => 'application/json'], (string) json_encode($errorBody)),
        ]);

        try {
            $client->sendSms([
                'fromLabel'      => 'UNKNOWN',
                'toMobileNumber' => '306900000001',
                'smsBody'        => 'Test',
            ]);
            $this->fail('Expected RayoException to be thrown.');
        } catch (RayoException $e) {
            $this->assertSame(422, $e->getStatusCode());
            $this->assertSame('Cannot save the SMS Request', $e->getErrorMessage());
            $this->assertSame('0', $e->getResultCode());
            $this->assertSame('ERROR: From label does not belong to User', $e->getResultDescription());
            $this->assertStringContainsString('Cannot save the SMS Request', $e->getMessage());
            $this->assertStringContainsString('ERROR: From label does not belong to User', $e->getMessage());
            $this->assertIsArray($e->getErrorPayload());
        }
    }

    public function testError401UnauthorizedWithEmptyBody(): void
    {
        $client = $this->createMockClient([
            new Response(401, [], ''),
        ]);

        try {
            $client->getBalance();
            $this->fail('Expected RayoException to be thrown.');
        } catch (RayoException $e) {
            $this->assertSame(401, $e->getStatusCode());
            $this->assertStringContainsString('Unauthorized (401)', $e->getMessage());
        }
    }

    public function testError404NotFoundOnCheckStatus(): void
    {
        $client = $this->createMockClient([
            new Response(404, ['Content-Type' => 'application/json'], (string) json_encode([
                'error' => 'No record(s) found',
            ])),
        ]);

        try {
            $client->checkStatusByClientRequestId('unknown-id');
            $this->fail('Expected RayoException to be thrown.');
        } catch (RayoException $e) {
            $this->assertSame(404, $e->getStatusCode());
            $this->assertSame('No record(s) found', $e->getErrorMessage());
        }
    }
}
