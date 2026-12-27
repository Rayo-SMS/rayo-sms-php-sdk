<?php

declare(strict_types=1);

namespace Rayo\SmsSdk\Tests;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Rayo\SmsSdk\Exceptions\RayoException;
use Rayo\SmsSdk\Models\BalanceResponse;
use Rayo\SmsSdk\Models\CallbackPayload;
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

class ModelsTest extends TestCase
{
    public function testSmsRequestRequiresFromLabel(): void
    {
        $this->expectException(RayoException::class);
        $this->expectExceptionMessage("The 'fromLabel' field is required.");

        new SmsRequest('', 'Hello', '306900000001');
    }

    public function testSmsRequestRequiresSmsBody(): void
    {
        $this->expectException(RayoException::class);
        $this->expectExceptionMessage("The 'smsBody' field is required.");

        new SmsRequest('SENDER', '   ', '306900000001');
    }

    public function testSmsRequestEnforcesMaximumLength(): void
    {
        $this->expectException(RayoException::class);
        $this->expectExceptionMessage("The 'smsBody' field cannot exceed 1000 characters.");

        new SmsRequest('SENDER', str_repeat('a', 1001), '306900000001');
    }

    public function testSmsRequestRequiresMobileNumberOrGroup(): void
    {
        $this->expectException(RayoException::class);
        $this->expectExceptionMessage("Either 'toMobileNumber' or 'toGroup' must be provided.");

        new SmsRequest('SENDER', 'Hello world');
    }

    public function testSmsRequestAllowsGroupOnly(): void
    {
        $request = SmsRequest::fromArray([
            'fromLabel' => 'SENDER',
            'smsBody'   => 'Hello Group!',
            'toGroup'   => 'High Valued Customers;Promotion Customers',
        ]);

        $this->assertNull($request->getToMobileNumber());
        $this->assertSame('High Valued Customers;Promotion Customers', $request->getToGroup());
        $this->assertSame([
            'fromLabel' => 'SENDER',
            'smsBody'   => 'Hello Group!',
            'toGroup'   => 'High Valued Customers;Promotion Customers',
        ], $request->toArray());
    }

    public function testSmsRequestSerializesCallbackId(): void
    {
        $fromArray = SmsRequest::fromArray([
            'fromLabel'                 => 'SENDER',
            'smsBody'                   => 'Hello',
            'toMobileNumber'            => '306900000001',
            'callbackWhenProcessedFlag' => true,
            'callbackId'                => '019b17c4-7c52-7d3a-9f5e-2b6a1c8d4e70',
        ]);
        $fromConstructor = new SmsRequest(
            'SENDER',
            'Hello',
            '306900000001',
            callbackWhenProcessedFlag: true,
            callbackId: '019b17c4-7c52-7d3a-9f5e-2b6a1c8d4e70'
        );

        foreach ([$fromArray, $fromConstructor] as $request) {
            $this->assertSame('019b17c4-7c52-7d3a-9f5e-2b6a1c8d4e70', $request->getCallbackId());
            $this->assertSame([
                'fromLabel'                 => 'SENDER',
                'smsBody'                   => 'Hello',
                'toMobileNumber'            => '306900000001',
                'callbackWhenProcessedFlag' => true,
                'callbackId'                => '019b17c4-7c52-7d3a-9f5e-2b6a1c8d4e70',
            ], $request->toArray());
        }
    }

    public function testSmsRequestOmitsCallbackIdWhenNotChosen(): void
    {
        $data = [
            'fromLabel'                 => 'SENDER',
            'smsBody'                   => 'Hello',
            'toMobileNumber'            => '306900000001',
            'callbackWhenProcessedFlag' => true,
        ];

        foreach ([$data, $data + ['callbackId' => null]] as $payload) {
            $request = SmsRequest::fromArray($payload);

            $this->assertNull($request->getCallbackId());
            $this->assertSame($data, $request->toArray());
        }
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function emptyCallbackIds(): array
    {
        return [
            'empty string' => [''],
            'only spaces'  => ['   '],
            'false'        => [false], // what getenv() returns for a variable that is not set
        ];
    }

    #[DataProvider('emptyCallbackIds')]
    public function testSmsRequestFromArrayRejectsEmptyCallbackId(mixed $callbackId): void
    {
        $this->expectException(RayoException::class);
        $this->expectExceptionMessage("The 'callbackId' field cannot be empty.");

        SmsRequest::fromArray([
            'fromLabel'      => 'SENDER',
            'smsBody'        => 'Hello',
            'toMobileNumber' => '306900000001',
            'callbackId'     => $callbackId,
        ]);
    }

    /**
     * false is not here: in a strict_types file PHP itself refuses it for a ?string argument.
     */
    #[TestWith([''])]
    #[TestWith(['   '])]
    public function testSmsRequestConstructorRejectsEmptyCallbackId(string $callbackId): void
    {
        $this->expectException(RayoException::class);
        $this->expectExceptionMessage("The 'callbackId' field cannot be empty.");

        new SmsRequest('SENDER', 'Hello', '306900000001', callbackId: $callbackId);
    }

    public function testSmsRequestTrimsCallbackId(): void
    {
        $request = new SmsRequest(
            'SENDER',
            'Hello',
            '306900000001',
            callbackId: " 019b17c4-7c52-7d3a-9f5e-2b6a1c8d4e70\n"
        );

        $this->assertSame('019b17c4-7c52-7d3a-9f5e-2b6a1c8d4e70', $request->getCallbackId());
        $this->assertSame('019b17c4-7c52-7d3a-9f5e-2b6a1c8d4e70', $request->toArray()['callbackId']);
    }

    public function testSmsRequestSerializesOneOffSchedule(): void
    {
        $request = SmsRequest::fromArray([
            'fromLabel' => 'SENDER',
            'smsBody' => 'Scheduled message',
            'toMobileNumber' => '306900000001',
            'schedule' => [
                'type' => 'one_off',
                'startsAt' => '2026-12-13T11:34:29+02:00',
            ],
        ]);

        $this->assertInstanceOf(SmsSchedule::class, $request->getSchedule());
        $this->assertSame([
            'type' => 'one_off',
            'startsAt' => '2026-12-13T11:34:29+02:00',
        ], $request->getSchedule()->toArray());
        $this->assertSame($request->getSchedule()->toArray(), $request->toArray()['schedule']);
    }

    public function testRecurringScheduleRejectsEndBeforeStart(): void
    {
        $this->expectException(RayoException::class);
        $this->expectExceptionMessage("The schedule 'endsAt' field must be after 'startsAt'.");

        SmsSchedule::recurring(
            'rate(2 hours)',
            'Europe/Athens',
            '2026-12-13T11:34:29+02:00',
            '2026-12-13T10:34:29+02:00'
        );
    }

    public function testOneOffScheduleRejectsRecurringFields(): void
    {
        $this->expectException(RayoException::class);
        $this->expectExceptionMessage('Unexpected schedule fields: expression, timezone.');

        SmsSchedule::fromArray([
            'type' => 'one_off',
            'startsAt' => '2026-12-13T11:34:29+02:00',
            'expression' => 'rate(1 day)',
            'timezone' => 'UTC',
        ]);
    }

    public function testOneOffScheduleRejectsNaturalLanguageStart(): void
    {
        $this->expectException(RayoException::class);
        $this->expectExceptionMessage("The schedule 'startsAt' field must be a valid RFC 3339 date-time.");

        SmsSchedule::oneOff('tomorrow +02:00');
    }

    public function testRecurringScheduleRejectsNaturalLanguageEnd(): void
    {
        $this->expectException(RayoException::class);
        $this->expectExceptionMessage("The schedule 'endsAt' field must be a valid RFC 3339 date-time.");

        SmsSchedule::recurring(
            'rate(1 day)',
            'Europe/Athens',
            '2026-12-13T11:34:29+02:00',
            'next month +02:00'
        );
    }

    public function testRecurringSchedulePreservesDateObjectMicroseconds(): void
    {
        $schedule = SmsSchedule::recurring(
            'rate(1 day)',
            'Europe/Athens',
            new DateTimeImmutable('2026-12-13T11:34:29.100000+02:00'),
            new DateTimeImmutable('2026-12-13T11:34:29.900000+02:00')
        );

        $this->assertSame('2026-12-13T11:34:29.100000+02:00', $schedule->getStartsAt());
        $this->assertSame('2026-12-13T11:34:29.900000+02:00', $schedule->getEndsAt());
    }

    public function testScheduleRejectsInvalidOffsetHour(): void
    {
        $this->expectException(RayoException::class);
        $this->expectExceptionMessage("The schedule 'startsAt' field must be a valid RFC 3339 date-time.");

        SmsSchedule::oneOff('2026-12-13T11:34:29+24:00');
    }

    public function testScheduleRejectsInvalidOffsetMinute(): void
    {
        $this->expectException(RayoException::class);
        $this->expectExceptionMessage("The schedule 'startsAt' field must be a valid RFC 3339 date-time.");

        SmsSchedule::oneOff('2026-12-13T11:34:29+02:60');
    }

    public function testScheduleConvertsSecondLevelObjectOffsetsToUtc(): void
    {
        $date = new DateTimeImmutable('2026-12-13T11:34:29+02:00:30');

        $schedule = SmsSchedule::oneOff($date);

        $this->assertSame('2026-12-13T09:33:59+00:00', $schedule->getStartsAt());
        $this->assertSame($date->getTimestamp(), (new DateTimeImmutable($schedule->getStartsAt()))->getTimestamp());
    }

    public function testSmsRequestRejectsRemovedScheduledAtField(): void
    {
        $this->expectException(RayoException::class);
        $this->expectExceptionMessage("The 'scheduledAt' field is no longer supported. Use the 'schedule' field.");

        SmsRequest::fromArray([
            'fromLabel' => 'SENDER',
            'smsBody' => 'Scheduled message',
            'toMobileNumber' => '306900000001',
            'scheduledAt' => '2026-12-13T11:34:29+02:00',
        ]);
    }

    public function testPreviewSmsRequestSerializesOnlyGivenFields(): void
    {
        $withNumber = PreviewSmsRequest::fromArray(['smsBody' => ' Hello ', 'toMobileNumber' => " +306900000001\n"]);
        $this->assertSame(' Hello ', $withNumber->getSmsBody());
        $this->assertSame('+306900000001', $withNumber->getToMobileNumber());
        $this->assertSame(['smsBody' => ' Hello ', 'toMobileNumber' => '+306900000001'], $withNumber->toArray());
        $this->assertSame($withNumber->toArray(), $withNumber->jsonSerialize());

        foreach ([['smsBody' => 'Hello'], ['smsBody' => 'Hello', 'toMobileNumber' => null]] as $data) {
            $withoutNumber = PreviewSmsRequest::fromArray($data);
            $this->assertNull($withoutNumber->getToMobileNumber());
            $this->assertSame(['smsBody' => 'Hello'], $withoutNumber->toArray());
        }
    }

    public function testPreviewSmsRequestAcceptsMaximumLengthInCharacters(): void
    {
        $smsBody = str_repeat('ά', SmsRequest::MAXIMUM_SMS_LENGTH);

        $this->assertSame($smsBody, (new PreviewSmsRequest($smsBody))->getSmsBody());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidPreviewSmsRequestProvider(): array
    {
        $emptyNumberError = "The 'toMobileNumber' field cannot be empty.";
        $numberTypeError = "The 'toMobileNumber' field must be a string with one mobile number.";

        return [
            'no smsBody'               => [[], "The 'smsBody' field is required."],
            'blank smsBody'            => [['smsBody' => '   '], "The 'smsBody' field is required."],
            'smsBody too long'         => [
                ['smsBody' => str_repeat('a', 1001)],
                "The 'smsBody' field cannot exceed 1000 characters.",
            ],
            'empty toMobileNumber'     => [['smsBody' => 'Hello', 'toMobileNumber' => ''], $emptyNumberError],
            'blank toMobileNumber'     => [['smsBody' => 'Hello', 'toMobileNumber' => '  '], $emptyNumberError],
            'array toMobileNumber'     => [['smsBody' => 'Hello', 'toMobileNumber' => ['306900000001']], $numberTypeError],
            'integer toMobileNumber'   => [['smsBody' => 'Hello', 'toMobileNumber' => 306900000001], $numberTypeError],
            'field of a send'          => [['smsBody' => 'Hello', 'toGroup' => 'VIP'], 'Unexpected preview field: toGroup.'],
            'fields of a send'         => [
                ['smsBody' => 'Hello', 'fromLabel' => 'SENDER', 'toGroup' => 'VIP'],
                'Unexpected preview fields: fromLabel, toGroup.',
            ],
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('invalidPreviewSmsRequestProvider')]
    public function testPreviewSmsRequestRejectsInvalidData(array $data, string $message): void
    {
        $this->expectException(RayoException::class);
        $this->expectExceptionMessage($message);

        PreviewSmsRequest::fromArray($data);
    }

    public function testPreviewSmsResponseKeepsRawDataAndIsImmutable(): void
    {
        $data = [
            'requestId'          => 'req-1',
            'destinationCountry' => 'GR',
            'encoding'           => 'gsm',
            'characters'         => 161,
            'parts'              => 2,
            'creditsPerPart'     => 1, // a whole number may come without decimals
            'credits'            => 2,
        ];
        $preview = PreviewSmsResponse::fromArray($data);

        $this->assertSame(1.0, $preview->getCreditsPerPart());
        $this->assertSame(2.0, $preview->getCredits());
        $this->assertSame($data, $preview->toArray());
        $this->assertSame($data, $preview->jsonSerialize());
        $this->assertSame(161, $preview['characters']);
        $this->assertTrue(isset($preview['parts']));
        $this->assertFalse(isset($preview['error']));

        try {
            $preview['parts'] = 1;
            $this->fail('Expected RayoException to be thrown.');
        } catch (RayoException $e) {
            $this->assertSame('PreviewSmsResponse is immutable.', $e->getMessage());
        }

        $this->expectException(RayoException::class);
        $this->expectExceptionMessage('PreviewSmsResponse is immutable.');
        unset($preview['parts']);
    }

    public function testDeliveryStatusConstantsAndFinalCheck(): void
    {
        $this->assertCount(9, DeliveryStatus::all());
        $this->assertTrue(DeliveryStatus::isFinal(DeliveryStatus::DELIVERED));
        $this->assertTrue(DeliveryStatus::isFinal(DeliveryStatus::NOT_DELIVERED));
        $this->assertTrue(DeliveryStatus::isFinal(DeliveryStatus::UNKNOWN_DELIVERY));
        $this->assertTrue(DeliveryStatus::isFinal(DeliveryStatus::FAILURE));
        $this->assertTrue(DeliveryStatus::isFinal(DeliveryStatus::PROCESSING_ERROR));

        $this->assertFalse(DeliveryStatus::isFinal(DeliveryStatus::NEW));
        $this->assertFalse(DeliveryStatus::isFinal(DeliveryStatus::TEMP_LOCKED));
        $this->assertFalse(DeliveryStatus::isFinal(DeliveryStatus::SENT));
        $this->assertFalse(DeliveryStatus::isFinal(DeliveryStatus::ERROR));
    }

    public function testCallbackPayloadFromJson(): void
    {
        $json = (string) json_encode([
            'smsServerRequestId'         => 'cc479845-0f15-4ae7-b645-6ef6489868c1',
            'clientRequestId'            => '20240316203045',
            'internalSmsOutDeliveryId'   => '019ae21c-46c0-7c3a-9b1e-5f0e8a3d2c71',
            'senderId'                   => 'SENDERID',
            'mobileNumber'               => '306900000001',
            'status'                     => 'delivered',
            'errorDescription'           => 'no error',
            'requestTimestamp'           => '2026-10-21T10:00:00Z',
            'lastStatusUpdatedTimestamp' => '2026-10-21T10:00:05Z',
        ]);

        $payload = CallbackPayload::fromJson($json);
        $this->assertSame('cc479845-0f15-4ae7-b645-6ef6489868c1', $payload->getSmsServerRequestId());
        $this->assertSame('20240316203045', $payload->getClientRequestId());
        $this->assertSame('019ae21c-46c0-7c3a-9b1e-5f0e8a3d2c71', $payload->getInternalSmsOutDeliveryId());
        $this->assertSame('SENDERID', $payload->getSenderId());
        $this->assertSame('306900000001', $payload->getMobileNumber());
        $this->assertSame('delivered', $payload->getStatus());
        $this->assertSame('no error', $payload->getErrorDescription());
        $this->assertSame('2026-10-21T10:00:00Z', $payload->getRequestTimestamp());
        $this->assertSame('2026-10-21T10:00:05Z', $payload->getLastStatusUpdatedTimestamp());
        $this->assertTrue($payload->isDelivered());
        $this->assertTrue($payload->isFinalStatus());

        $sent = CallbackPayload::fromJson((string) json_encode([
            'smsServerRequestId'       => 'cc479845-0f15-4ae7-b645-6ef6489868c1',
            'internalSmsOutDeliveryId' => '019ae21c-46c0-7c3a-9b1e-5f0e8a3d2c71',
            'status'                   => 'sent',
            'requestedTimestamp'       => 'Wed, 21 Oct 2026 10:00:00 +0000',
        ]));
        $this->assertSame('cc479845-0f15-4ae7-b645-6ef6489868c1', $sent->getSmsServerRequestId());
        $this->assertSame('019ae21c-46c0-7c3a-9b1e-5f0e8a3d2c71', $sent->getInternalSmsOutDeliveryId());
        $this->assertSame('sent', $sent->getStatus());
        $this->assertSame('Wed, 21 Oct 2026 10:00:00 +0000', $sent->getRequestTimestamp());
        $this->assertFalse($sent->isDelivered());
    }

    public function testCallbackPayloadTimestampsAndTimeZone(): void
    {
        $payload = CallbackPayload::fromJson((string) json_encode([
            'timeZone'                                 => 'Europe/Amsterdam',
            'requestTimestamp'                         => '2026-10-21T10:00:00Z',
            'requestedTimestamp'                       => 'Wed, 21 Oct 2026 10:00:00 +0000',
            'requestedTimestampInUserTimeZone'         => '2026-10-21T12:00:00+02:00',
            'lastStatusUpdatedTimestamp'               => 'Wed, 21 Oct 2026 10:00:05 +0000',
            'lastStatusUpdatedTimestampUtc'            => '2026-10-21T10:00:05Z',
            'lastStatusUpdatedTimestampInUserTimeZone' => '2026-10-21T12:00:05+02:00',
        ]));

        $this->assertSame('Europe/Amsterdam', $payload->getTimeZone());
        $this->assertSame('2026-10-21T10:00:00Z', $payload->getRequestTimestamp());
        $this->assertSame('2026-10-21T12:00:00+02:00', $payload->getRequestedTimestampInUserTimeZone());
        $this->assertSame('Wed, 21 Oct 2026 10:00:05 +0000', $payload->getLastStatusUpdatedTimestamp());
        $this->assertSame('2026-10-21T10:00:05Z', $payload->getLastStatusUpdatedTimestampUtc());
        $this->assertSame('2026-10-21T12:00:05+02:00', $payload->getLastStatusUpdatedTimestampInUserTimeZone());
    }

    public function testCallbackPayloadReturnsNullForMissingTimestampsAndTimeZone(): void
    {
        $payload = CallbackPayload::fromJson('{"status":"sent"}');

        $this->assertNull($payload->getTimeZone());
        $this->assertNull($payload->getRequestedTimestampInUserTimeZone());
        $this->assertNull($payload->getLastStatusUpdatedTimestampUtc());
        $this->assertNull($payload->getLastStatusUpdatedTimestampInUserTimeZone());
    }

    public function testCallbackPayloadWithoutClientRequestIdAndErrorDescription(): void
    {
        // The callback leaves both out when they are blank; it never sends them as null or empty.
        $fromJson = CallbackPayload::fromJson((string) json_encode([
            'smsServerRequestId'       => 'cc479845-0f15-4ae7-b645-6ef6489868c1',
            'internalSmsOutDeliveryId' => '019ae21c-46c0-7c3a-9b1e-5f0e8a3d2c71',
            'senderId'                 => 'SENDERID',
            'mobileNumber'             => '306900000001',
            'status'                   => 'sent',
        ]));

        $this->assertNull($fromJson->getClientRequestId());
        $this->assertNull($fromJson->getErrorDescription());
        $this->assertSame('cc479845-0f15-4ae7-b645-6ef6489868c1', $fromJson->getSmsServerRequestId());
        $this->assertSame('sent', $fromJson->getStatus());
    }

    /**
     * The API never tried to send to these numbers, and returns them as they were given.
     */
    #[TestWith(['+33639980001', 'The country of the mobile number is not supported'])]
    #[TestWith(['0033639980001', 'The country of the mobile number is not supported'])]
    #[TestWith(['30690', 'It is not a valid mobile number'])]
    public function testFailureOfInvalidMobileNumberKeepsNumberAsGiven(string $mobileNumber, string $reason): void
    {
        $data = ['mobileNumber' => $mobileNumber, 'status' => 'failure', 'errorDescription' => $reason];

        $callback = CallbackPayload::fromJson((string) json_encode($data));
        $message = Message::fromArray($data + ['credits' => 0.0]);
        $statusItem = SmsDeliveryStatusItem::fromArray(['mobileNumber' => $mobileNumber, 'status' => 'failure']);

        foreach ([$callback, $message, $statusItem] as $item) {
            $this->assertSame($mobileNumber, $item->getMobileNumber());
            $this->assertSame(DeliveryStatus::FAILURE, $item->getStatus());
            $this->assertTrue($item->isFinalStatus());
            $this->assertFalse($item->isDelivered());
        }

        $this->assertSame($reason, $callback->getErrorDescription());
        $this->assertSame($reason, $message->getErrorDescription());
        $this->assertSame(0.0, $message->getCredits());
    }

    public function testCallbackPayloadReturnsLegacyNumericIdsAsStrings(): void
    {
        // Callbacks sent before the ids became UUIDs carried them as JSON numbers.
        $payload = CallbackPayload::fromJson(
            '{"smsServerRequestId":1396522,"internalSmsOutDeliveryId":1065597,"status":"delivered"}'
        );

        $this->assertSame('1396522', $payload->getSmsServerRequestId());
        $this->assertSame('1065597', $payload->getInternalSmsOutDeliveryId());
    }

    public function testScheduleStateChangeResponse(): void
    {
        $data = [
            'result' => [
                'username'                => 'demo_user',
                'resultCode'              => '1',
                'resultDescription'       => 'SUCCESS',
                'smsRequestScheduleId'    => 'e0b107da-669a-40f5-b4d0-24fc70409307',
                'smsRequestScheduleState' => ScheduleStateChangeResponse::STATE_DISABLED,
            ],
        ];

        $response = ScheduleStateChangeResponse::fromArray($data);
        $this->assertTrue($response->isSuccess());
        $this->assertSame('1', $response->getResultCode());
        $this->assertSame('SUCCESS', $response->getResultDescription());
        $this->assertSame('disabled', $response->getSmsRequestScheduleState());
        $this->assertTrue($response->isDisabled());
        $this->assertFalse($response->isActive());
        $this->assertFalse($response->isExpired());
        $this->assertSame('disabled', $response['result']['smsRequestScheduleState']);
        $this->assertSame($data, $response->toArray());
        $this->assertSame(json_encode($data), json_encode($response));

        $this->assertTrue(ScheduleStateChangeResponse::fromArray(['result' => ['smsRequestScheduleState' => 'active']])->isActive());
        $this->assertTrue(ScheduleStateChangeResponse::fromArray(['result' => ['smsRequestScheduleState' => 'expired']])->isExpired());

        $empty = ScheduleStateChangeResponse::fromArray([]);
        $this->assertFalse($empty->isSuccess());
        $this->assertNull($empty->getSmsRequestScheduleState());
    }

    public function testImmutabilityOnScheduleStateChangeResponse(): void
    {
        $response = new ScheduleStateChangeResponse(['result' => ['resultCode' => '1']]);

        $this->expectException(RayoException::class);
        $this->expectExceptionMessage('ScheduleStateChangeResponse is immutable.');
        $response['result'] = [];
    }

    public function testSmsCreditSalesQueryOmitsUnsetParameters(): void
    {
        $this->assertSame([], (new SmsCreditSalesQuery())->toArray());
        $this->assertSame([], SmsCreditSalesQuery::fromArray([])->toArray());
        $this->assertSame(
            ['dateTo' => '2027-01-01T00:00:00+02:00'],
            SmsCreditSalesQuery::fromArray(['sort' => null, 'dateTo' => ' 2027-01-01T00:00:00+02:00 '])->toArray()
        );
    }

    public function testSmsCreditSalesQueryFormatsDateObjects(): void
    {
        $query = new SmsCreditSalesQuery(
            'asc',
            new DateTimeImmutable('2026-12-01T00:00:00+02:00'),
            new DateTimeImmutable('2027-01-01T00:00:00.250000Z')
        );

        $this->assertSame('2026-12-01T00:00:00+02:00', $query->getDateFrom());
        $this->assertSame('2027-01-01T00:00:00.250000+00:00', $query->getDateTo());
        $this->assertSame([
            'sort'     => 'asc',
            'dateFrom' => '2026-12-01T00:00:00+02:00',
            'dateTo'   => '2027-01-01T00:00:00.250000+00:00',
        ], $query->jsonSerialize());
    }

    public function testSmsCreditSalesQueryWithCursorKeepsSortAndWindow(): void
    {
        $query = new SmsCreditSalesQuery('desc', '2026-12-01T00:00:00+02:00');
        $next = $query->withCursor('cursor-page-2');

        $this->assertNull($query->getCursor());
        $this->assertSame([
            'sort'     => 'desc',
            'dateFrom' => '2026-12-01T00:00:00+02:00',
            'cursor'   => 'cursor-page-2',
        ], $next->toArray());
        $this->assertNull($next->withCursor(null)->getCursor());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidSmsCreditSalesQueryProvider(): array
    {
        $dateError = "The 'dateFrom' field must be an RFC 3339 date-time with an offset";

        return [
            'unknown sort'           => [['sort' => 'newest'], "The 'sort' field must be 'asc' or 'desc'."],
            'upper-case sort'        => [['sort' => 'DESC'], "The 'sort' field must be 'asc' or 'desc'."],
            'non-string sort'        => [['sort' => 1], "The 'sort' field must be a string."],
            'date without offset'    => [['dateFrom' => '2026-12-01T00:00:00'], $dateError],
            'date only'              => [['dateFrom' => '2026-12-01'], $dateError],
            'date that does not exist' => [['dateFrom' => '2026-02-30T00:00:00Z'], $dateError],
            'hour 24'                => [['dateFrom' => '2026-12-01T24:00:00Z'], $dateError],
            'empty date'             => [['dateFrom' => ''], $dateError],
            'offset sent as a space' => [['dateFrom' => '2026-12-01T00:00:00 02:00'], $dateError],
            'non-string date'        => [['dateFrom' => 1764540000], $dateError],
            'invalid dateTo'         => [['dateTo' => 'tomorrow'], "The 'dateTo' field must be an RFC 3339 date-time"],
            'dateFrom equals dateTo' => [
                ['dateFrom' => '2026-12-01T00:00:00+02:00', 'dateTo' => '2026-11-30T22:00:00Z'],
                "The 'dateFrom' field must be before 'dateTo'.",
            ],
            'dateFrom after dateTo'  => [
                ['dateFrom' => '2027-01-01T00:00:00Z', 'dateTo' => '2026-12-01T00:00:00Z'],
                "The 'dateFrom' field must be before 'dateTo'.",
            ],
            'empty cursor'           => [['cursor' => '  '], "The 'cursor' field cannot be empty."],
            'non-string cursor'      => [['cursor' => ['a']], "The 'cursor' field must be a string."],
            'unknown field'          => [['limit' => 10], 'Unexpected SMS credit sales query field: limit.'],
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('invalidSmsCreditSalesQueryProvider')]
    public function testSmsCreditSalesQueryRejectsInvalidParameters(array $data, string $message): void
    {
        $this->expectException(RayoException::class);
        $this->expectExceptionMessage($message);

        SmsCreditSalesQuery::fromArray($data);
    }

    public function testSmsCreditSalesQueryWithCursorRejectsEmptyCursor(): void
    {
        $this->expectException(RayoException::class);
        $this->expectExceptionMessage("The 'cursor' field cannot be empty.");

        (new SmsCreditSalesQuery())->withCursor('');
    }

    public function testSmsCreditSale(): void
    {
        $data = [
            'id'                      => '019ae21c-46c0-7c3a-9b1e-5f0e8a3d2c71',
            'amount'                  => 40.0,
            'vatPercentage'           => 24,
            'vatAmount'               => 9.6,
            'amountPaid'              => 49.6,
            'currency'                => 'EUR',
            'numberOfCredits'         => 1000,
            'paymentMethod'           => 'bank_deposit',
            'acknowledged'            => false,
            'soldAtUtc'               => '2026-12-01T08:15:30Z',
            'soldAtInUserTimeZone'    => '2026-12-01T10:15:30+02:00',
            'createdAtUtc'            => '2026-12-01T08:10:00Z',
            'createdAtInUserTimeZone' => '2026-12-01T10:10:00+02:00',
            'sourceSmsCreditSaleId'   => '019ae21c-0000-7000-8000-000000000001',
        ];

        $sale = SmsCreditSale::fromArray($data);

        $this->assertSame('019ae21c-46c0-7c3a-9b1e-5f0e8a3d2c71', $sale->getId());
        $this->assertSame(40.0, $sale->getAmount());
        $this->assertSame(24, $sale->getVatPercentage());
        $this->assertSame(9.6, $sale->getVatAmount());
        $this->assertSame(49.6, $sale->getAmountPaid());
        $this->assertSame('EUR', $sale->getCurrency());
        $this->assertSame(1000, $sale->getNumberOfCredits());
        $this->assertSame(SmsCreditSale::PAYMENT_METHOD_BANK_DEPOSIT, $sale->getPaymentMethod());
        $this->assertFalse($sale->isAcknowledged());
        $this->assertSame('2026-12-01T08:15:30Z', $sale->getSoldAtUtc());
        $this->assertSame('2026-12-01T10:15:30+02:00', $sale->getSoldAtInUserTimeZone());
        $this->assertSame('2026-12-01T08:10:00Z', $sale->getCreatedAtUtc());
        $this->assertSame('2026-12-01T10:10:00+02:00', $sale->getCreatedAtInUserTimeZone());
        $this->assertSame('019ae21c-0000-7000-8000-000000000001', $sale->getSourceSmsCreditSaleId());
        $this->assertSame($data, $sale->toArray());
        $this->assertSame($data, $sale->jsonSerialize());
        $this->assertSame('EUR', $sale['currency']);
        $this->assertTrue(isset($sale['amount']));
    }

    public function testSmsCreditSaleWithoutSourceSale(): void
    {
        // Accounts that are not brand owners do not get the field; brand owners get null for their own orders.
        $this->assertNull(SmsCreditSale::fromArray(['id' => 'a'])->getSourceSmsCreditSaleId());
        $this->assertNull(SmsCreditSale::fromArray(['id' => 'a', 'sourceSmsCreditSaleId' => null])->getSourceSmsCreditSaleId());
    }

    public function testSmsCreditSalesResponseOnLastPage(): void
    {
        $response = SmsCreditSalesResponse::fromArray([
            'requestId'      => 'req-1',
            'timeZone'       => 'Europe/Athens',
            'smsCreditSales' => [['id' => 'a'], 'not-an-order', ['id' => 'b']],
            'pagination'     => ['limit' => 25, 'sort' => 'asc', 'hasMore' => false, 'nextCursor' => null],
        ]);

        $this->assertSame(['a', 'b'], array_map(
            static fn (SmsCreditSale $sale): string => $sale->getId(),
            $response->getSmsCreditSales()
        ));
        $this->assertFalse($response->hasMore());
        $this->assertNull($response->getNextCursor());
        $this->assertSame(25, $response['pagination']['limit']);
    }

    public function testImmutabilityOnSmsCreditSaleModels(): void
    {
        $sale = new SmsCreditSale(['id' => 'a']);
        $response = new SmsCreditSalesResponse(['requestId' => 'req-1']);

        try {
            $sale['id'] = 'b';
            $this->fail('Expected RayoException to be thrown.');
        } catch (RayoException $e) {
            $this->assertSame('SmsCreditSale is immutable.', $e->getMessage());
        }

        $this->expectException(RayoException::class);
        $this->expectExceptionMessage('SmsCreditSalesResponse is immutable.');
        unset($response['requestId']);
    }

    public function testSenderIdsQueryOmitsUnsetParameters(): void
    {
        $this->assertSame([], (new SenderIdsQuery())->toArray());
        $this->assertSame([], SenderIdsQuery::fromArray([])->toArray());
        $this->assertSame(
            ['usable' => 'false'],
            SenderIdsQuery::fromArray(['sort' => null, 'limit' => null, 'usable' => false])->toArray()
        );
    }

    public function testSenderIdsQuerySerializesEveryParameter(): void
    {
        $query = new SenderIdsQuery(
            sort: SenderIdsQuery::SORT_DESC,
            limit: SenderIdsQuery::MAX_LIMIT,
            usable: true,
            cursor: ' cursor-page-2 '
        );

        $expected = ['sort' => 'desc', 'limit' => '100', 'usable' => 'true', 'cursor' => 'cursor-page-2'];
        $this->assertSame($expected, $query->toArray());
        $this->assertSame($expected, $query->jsonSerialize());
        $this->assertSame('desc', $query->getSort());
        $this->assertSame(100, $query->getLimit());
        $this->assertTrue($query->getUsable());
        $this->assertSame('cursor-page-2', $query->getCursor());
    }

    public function testSenderIdsQueryWithCursorKeepsSortAndFilters(): void
    {
        $query = new SenderIdsQuery(sort: 'desc', limit: 10, usable: false);
        $next = $query->withCursor('cursor-page-2');

        $this->assertNull($query->getCursor());
        $this->assertSame([
            'sort'   => 'desc',
            'limit'  => '10',
            'usable' => 'false',
            'cursor' => 'cursor-page-2',
        ], $next->toArray());
        $this->assertNull($next->withCursor(null)->getCursor());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidSenderIdsQueryProvider(): array
    {
        $limitError = "The 'limit' field must be from 1 to 100.";

        return [
            'unknown sort'      => [['sort' => 'newest'], "The 'sort' field must be 'asc' or 'desc'."],
            'non-string sort'   => [['sort' => 1], "The 'sort' field must be a string."],
            'limit zero'        => [['limit' => 0], $limitError],
            'limit over 100'    => [['limit' => 101], $limitError],
            'string limit'      => [['limit' => '25'], "The 'limit' field must be an integer."],
            'string usable'     => [['usable' => 'true'], "The 'usable' field must be a boolean."],
            'integer usable'    => [['usable' => 1], "The 'usable' field must be a boolean."],
            'empty cursor'      => [['cursor' => '  '], "The 'cursor' field cannot be empty."],
            'non-string cursor' => [['cursor' => 2], "The 'cursor' field must be a string."],
            'unknown field'     => [['dateFrom' => '2026-12-01T00:00:00Z'], 'Unexpected sender ids query field: dateFrom.'],
            'unknown fields'    => [['page' => 2, 'q' => 'x'], 'Unexpected sender ids query fields: page, q.'],
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('invalidSenderIdsQueryProvider')]
    public function testSenderIdsQueryRejectsInvalidParameters(array $data, string $message): void
    {
        $this->expectException(RayoException::class);
        $this->expectExceptionMessage($message);

        SenderIdsQuery::fromArray($data);
    }

    public function testSenderId(): void
    {
        $data = [
            'id'                      => '01a230ac-54d0-7c3a-9b1e-5f0e8a3d2c71',
            'label'                   => 'MYBRAND',
            'type'                    => 'text',
            'usable'                  => true,
            'active'                  => true,
            'confirmationState'       => 'confirmed',
            'createdAtUtc'            => '2026-12-01T08:15:30Z',
            'createdAtInUserTimeZone' => '2026-12-01T10:15:30+02:00',
        ];

        $senderId = SenderId::fromArray($data);

        $this->assertSame('01a230ac-54d0-7c3a-9b1e-5f0e8a3d2c71', $senderId->getId());
        $this->assertSame('MYBRAND', $senderId->getLabel());
        $this->assertSame(SenderId::TYPE_TEXT, $senderId->getType());
        $this->assertTrue($senderId->isUsable());
        $this->assertTrue($senderId->isActive());
        $this->assertSame(SenderId::CONFIRMATION_STATE_CONFIRMED, $senderId->getConfirmationState());
        $this->assertSame('2026-12-01T08:15:30Z', $senderId->getCreatedAtUtc());
        $this->assertSame('2026-12-01T10:15:30+02:00', $senderId->getCreatedAtInUserTimeZone());
        $this->assertSame($data, $senderId->toArray());
        $this->assertSame($data, $senderId->jsonSerialize());
        $this->assertSame('MYBRAND', $senderId['label']);
        $this->assertTrue(isset($senderId['usable']));
    }

    #[TestWith([true, 'pending_confirmation', SenderId::CONFIRMATION_STATE_PENDING_CONFIRMATION])]
    #[TestWith([true, 'expired', SenderId::CONFIRMATION_STATE_EXPIRED])]
    #[TestWith([false, 'confirmed', SenderId::CONFIRMATION_STATE_CONFIRMED])]
    public function testSenderIdThatIsNotUsable(bool $active, string $confirmationState, string $constant): void
    {
        $senderId = SenderId::fromArray([
            'label'             => '306900000001',
            'type'              => 'mobile_number',
            'usable'            => false,
            'active'            => $active,
            'confirmationState' => $confirmationState,
        ]);

        // The label is a string, even when it has only digits.
        $this->assertSame('306900000001', $senderId->getLabel());
        $this->assertSame(SenderId::TYPE_MOBILE_NUMBER, $senderId->getType());
        $this->assertFalse($senderId->isUsable());
        $this->assertSame($active, $senderId->isActive());
        $this->assertSame($constant, $senderId->getConfirmationState());
    }

    public function testSenderIdsResponseOnLastPage(): void
    {
        $response = SenderIdsResponse::fromArray([
            'requestId'  => 'req-1',
            'timeZone'   => 'Europe/Athens',
            'senderIds'  => [['id' => 'a'], 'not-a-sender-id', ['id' => 'b']],
            'pagination' => ['limit' => 100, 'sort' => 'desc', 'hasMore' => false, 'nextCursor' => null],
        ]);

        $this->assertSame('req-1', $response->getRequestId());
        $this->assertSame('Europe/Athens', $response->getTimeZone());
        $this->assertSame(['a', 'b'], array_map(
            static fn (SenderId $senderId): string => $senderId->getId(),
            $response->getSenderIds()
        ));
        $this->assertSame(100, $response->getLimit());
        $this->assertSame('desc', $response->getSort());
        $this->assertFalse($response->hasMore());
        $this->assertNull($response->getNextCursor());
        $this->assertSame(100, $response['pagination']['limit']);
    }

    public function testImmutabilityOnSenderIdModels(): void
    {
        $senderId = new SenderId(['id' => 'a']);
        $response = new SenderIdsResponse(['requestId' => 'req-1']);

        try {
            $senderId['id'] = 'b';
            $this->fail('Expected RayoException to be thrown.');
        } catch (RayoException $e) {
            $this->assertSame('SenderId is immutable.', $e->getMessage());
        }

        $this->expectException(RayoException::class);
        $this->expectExceptionMessage('SenderIdsResponse is immutable.');
        unset($response['requestId']);
    }

    public function testImmutabilityOnResponseModels(): void
    {
        $smsResponse = new SmsResponse(['result' => ['resultCode' => '1', 'resultDescription' => 'SUCCESS']]);
        $balanceResponse = new BalanceResponse(['request_id' => '1', 'balance' => ['credits' => 10]]);
        $statusItem = new SmsDeliveryStatusItem(['status' => 'sent']);
        $deleteResponse = new DeleteScheduleResponse(['result' => ['resultCode' => '1', 'resultDescription' => 'SUCCESS']]);

        $this->expectException(RayoException::class);
        $smsResponse['result'] = [];
        unset($balanceResponse['request_id'], $statusItem['status'], $deleteResponse['result']);
    }

    public function testMessagesQueryOmitsUnsetParameters(): void
    {
        $this->assertSame([], (new MessagesQuery())->toArray());
        $this->assertSame([], MessagesQuery::fromArray([])->toArray());
        $this->assertSame(
            ['mobileNumber' => '+306900000001'],
            MessagesQuery::fromArray(['sort' => null, 'mobileNumber' => ' +306900000001 '])->toArray()
        );
    }

    public function testMessagesQuerySerializesEveryParameter(): void
    {
        $query = new MessagesQuery(
            sort: MessagesQuery::SORT_DESC,
            limit: 100,
            dateFrom: new DateTimeImmutable('2026-12-01T00:00:00+02:00'),
            dateTo: '2027-01-01T00:00:00+02:00',
            status: [DeliveryStatus::NOT_DELIVERED, DeliveryStatus::ERROR],
            mobileNumber: '6900000001',
            clientRequestId: 'order-42',
            smsServerRequestId: ['4e5aa0c6-58c1-4e3b-a54f-0b3e5d5b9c1d', '019ae21c-0000-7000-8000-000000000001'],
            smsRequestScheduleId: 'e0b107da-669a-40f5-b4d0-24fc70409307',
            returnMessageContent: true,
            cursor: 'cursor-page-2'
        );

        $expected = [
            'sort'                 => 'desc',
            'limit'                => '100',
            'dateFrom'             => '2026-12-01T00:00:00+02:00',
            'dateTo'               => '2027-01-01T00:00:00+02:00',
            'status'               => 'not_delivered,error',
            'mobileNumber'         => '6900000001',
            'clientRequestId'      => 'order-42',
            'smsServerRequestId'   => '4e5aa0c6-58c1-4e3b-a54f-0b3e5d5b9c1d,019ae21c-0000-7000-8000-000000000001',
            'smsRequestScheduleId' => 'e0b107da-669a-40f5-b4d0-24fc70409307',
            'returnMessageContent' => 'true',
            'cursor'               => 'cursor-page-2',
        ];
        $this->assertSame($expected, $query->toArray());
        $this->assertSame($expected, $query->jsonSerialize());
        $this->assertSame(100, $query->getLimit());
        $this->assertSame(['not_delivered', 'error'], $query->getStatus());
        $this->assertTrue($query->getReturnMessageContent());
    }

    public function testMessagesQueryAcceptsCommaSeparatedListsAndFalse(): void
    {
        $query = MessagesQuery::fromArray([
            'status'               => 'sent, unknown_delivery',
            'smsServerRequestId'   => '4e5aa0c6-58c1-4e3b-a54f-0b3e5d5b9c1d',
            'returnMessageContent' => false,
        ]);

        $this->assertSame([
            'status'               => 'sent,unknown_delivery',
            'smsServerRequestId'   => '4e5aa0c6-58c1-4e3b-a54f-0b3e5d5b9c1d',
            'returnMessageContent' => 'false',
        ], $query->toArray());
        $this->assertSame(['4e5aa0c6-58c1-4e3b-a54f-0b3e5d5b9c1d'], $query->getSmsServerRequestId());
    }

    public function testMessagesQueryKeepsClientRequestIdAsGiven(): void
    {
        // The server matches clientRequestId exactly, so the SDK does not trim it.
        $this->assertSame(' Order-42', (new MessagesQuery(clientRequestId: ' Order-42'))->getClientRequestId());
    }

    public function testMessagesQueryWithCursorKeepsSortAndFilters(): void
    {
        $query = new MessagesQuery(sort: 'desc', limit: 10, status: 'delivered');
        $next = $query->withCursor('cursor-page-2');

        $this->assertNull($query->getCursor());
        $this->assertSame([
            'sort'   => 'desc',
            'limit'  => '10',
            'status' => 'delivered',
            'cursor' => 'cursor-page-2',
        ], $next->toArray());
        $this->assertNull($next->withCursor(null)->getCursor());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidMessagesQueryProvider(): array
    {
        $dateError = "The 'dateFrom' field must be an RFC 3339 date-time with an offset";
        $statusError = "The 'status' field must hold only delivery statuses";
        $limitError = "The 'limit' field must be from 1 to 100.";
        $mobileError = "The 'mobileNumber' field must be digits, optionally after a '+'.";

        return [
            'unknown sort'                    => [['sort' => 'newest'], "The 'sort' field must be 'asc' or 'desc'."],
            'non-string sort'                 => [['sort' => 1], "The 'sort' field must be a string."],
            'limit zero'                      => [['limit' => 0], $limitError],
            'limit over 100'                  => [['limit' => 101], $limitError],
            'string limit'                    => [['limit' => '25'], "The 'limit' field must be an integer."],
            'date without offset'             => [['dateFrom' => '2026-12-01T00:00:00'], $dateError],
            'date only'                       => [['dateFrom' => '2026-12-01'], $dateError],
            'invalid dateTo'                  => [['dateTo' => 'tomorrow'], "The 'dateTo' field must be an RFC 3339 date-time"],
            'dateFrom equals dateTo'          => [
                ['dateFrom' => '2026-12-01T00:00:00+02:00', 'dateTo' => '2026-11-30T22:00:00Z'],
                "The 'dateFrom' field must be before 'dateTo'.",
            ],
            'unknown status'                  => [['status' => 'delivered,bounced'], $statusError],
            'status label instead of value'   => [['status' => ['Delivered']], $statusError],
            'empty status'                    => [['status' => ''], "The 'status' field cannot hold empty or non-string values."],
            'trailing comma in status'        => [['status' => 'sent,'], "The 'status' field cannot hold empty or non-string values."],
            'empty status array'              => [['status' => []], "The 'status' field must be a non-empty array"],
            'non-string status'               => [['status' => 1], "The 'status' field must be a non-empty array"],
            'mobile number with letters'      => [['mobileNumber' => '30690abc'], $mobileError],
            'mobile number with spaces'       => [['mobileNumber' => '30 690 0000001'], $mobileError],
            'mobile number with other text'   => [['mobileNumber' => '306900000001 x'], $mobileError],
            'empty mobile number'             => [['mobileNumber' => ''], $mobileError],
            'empty clientRequestId'           => [['clientRequestId' => '  '], "The 'clientRequestId' field cannot be empty."],
            'non-string clientRequestId'      => [['clientRequestId' => 42], "The 'clientRequestId' field must be a string."],
            'empty smsServerRequestId item'   => [
                ['smsServerRequestId' => ['4e5aa0c6-58c1-4e3b-a54f-0b3e5d5b9c1d', '']],
                "The 'smsServerRequestId' field cannot hold empty or non-string values.",
            ],
            'integer smsServerRequestId'      => [
                ['smsServerRequestId' => [1396522]],
                "The 'smsServerRequestId' field cannot hold empty or non-string values.",
            ],
            'too many smsServerRequestIds'    => [
                ['smsServerRequestId' => array_fill(0, 101, '4e5aa0c6-58c1-4e3b-a54f-0b3e5d5b9c1d')],
                "The 'smsServerRequestId' field can hold at most 100 ids.",
            ],
            'empty smsRequestScheduleId'      => [['smsRequestScheduleId' => ' '], "The 'smsRequestScheduleId' field cannot be empty."],
            'string returnMessageContent'     => [['returnMessageContent' => 'true'], "The 'returnMessageContent' field must be a boolean."],
            'empty cursor'                    => [['cursor' => '  '], "The 'cursor' field cannot be empty."],
            'unknown field'                   => [['page' => 2], 'Unexpected messages query field: page.'],
            'unknown fields'                  => [['page' => 2, 'q' => 'x'], 'Unexpected messages query fields: page, q.'],
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('invalidMessagesQueryProvider')]
    public function testMessagesQueryRejectsInvalidParameters(array $data, string $message): void
    {
        $this->expectException(RayoException::class);
        $this->expectExceptionMessage($message);

        MessagesQuery::fromArray($data);
    }

    public function testMessagesQueryAcceptsOneHundredSmsServerRequestIds(): void
    {
        $ids = array_fill(0, 100, '4e5aa0c6-58c1-4e3b-a54f-0b3e5d5b9c1d');

        $this->assertCount(100, (new MessagesQuery(smsServerRequestId: $ids))->getSmsServerRequestId() ?? []);
    }

    public function testMessage(): void
    {
        $data = [
            'id'                                => '019ae21c-46c0-7c3a-9b1e-5f0e8a3d2c71',
            'smsServerRequestId'                => '4e5aa0c6-58c1-4e3b-a54f-0b3e5d5b9c1d',
            'smsRequestScheduleId'              => 'e0b107da-669a-40f5-b4d0-24fc70409307',
            'clientRequestId'                   => 'order-42',
            'senderId'                          => 'SENDERID',
            'mobileNumber'                      => '306900000001',
            'message'                           => '**********',
            'masked'                            => true,
            'status'                            => 'delivered',
            'errorDescription'                  => null,
            'credits'                           => 1.5,
            'createdAtUtc'                      => '2026-12-01T08:15:30Z',
            'createdAtInUserTimeZone'           => '2026-12-01T10:15:30+02:00',
            'lastStatusUpdatedAtUtc'            => '2026-12-01T08:15:42Z',
            'lastStatusUpdatedAtInUserTimeZone' => '2026-12-01T10:15:42+02:00',
        ];

        $message = Message::fromArray($data);

        $this->assertSame('019ae21c-46c0-7c3a-9b1e-5f0e8a3d2c71', $message->getId());
        $this->assertSame('4e5aa0c6-58c1-4e3b-a54f-0b3e5d5b9c1d', $message->getSmsServerRequestId());
        $this->assertSame('e0b107da-669a-40f5-b4d0-24fc70409307', $message->getSmsRequestScheduleId());
        $this->assertSame('order-42', $message->getClientRequestId());
        $this->assertSame('SENDERID', $message->getSenderId());
        $this->assertSame('306900000001', $message->getMobileNumber());
        $this->assertTrue($message->hasMessageContent());
        $this->assertSame('**********', $message->getMessage());
        $this->assertTrue($message->isMasked());
        $this->assertSame(DeliveryStatus::DELIVERED, $message->getStatus());
        $this->assertNull($message->getErrorDescription());
        $this->assertSame(1.5, $message->getCredits());
        $this->assertSame('2026-12-01T08:15:30Z', $message->getCreatedAtUtc());
        $this->assertSame('2026-12-01T10:15:30+02:00', $message->getCreatedAtInUserTimeZone());
        $this->assertSame('2026-12-01T08:15:42Z', $message->getLastStatusUpdatedAtUtc());
        $this->assertSame('2026-12-01T10:15:42+02:00', $message->getLastStatusUpdatedAtInUserTimeZone());
        $this->assertTrue($message->isDelivered());
        $this->assertTrue($message->isFinalStatus());
        $this->assertSame($data, $message->toArray());
        $this->assertSame($data, $message->jsonSerialize());
        $this->assertSame('order-42', $message['clientRequestId']);
        $this->assertTrue(isset($message['masked']));
    }

    public function testMessageWithoutContentAndWithNullIds(): void
    {
        $message = Message::fromArray([
            'id'                   => '019ae21c-46c0-7c3a-9b1e-5f0e8a3d2c71',
            'smsServerRequestId'   => null,
            'smsRequestScheduleId' => null,
            'clientRequestId'      => null,
            'status'               => 'new',
            'errorDescription'     => null,
            'credits'              => 0,
        ]);

        $this->assertNull($message->getSmsServerRequestId());
        $this->assertNull($message->getSmsRequestScheduleId());
        $this->assertNull($message->getClientRequestId());
        $this->assertFalse($message->hasMessageContent());
        $this->assertNull($message->getMessage());
        $this->assertFalse($message->isMasked());
        $this->assertSame(0.0, $message->getCredits());
        $this->assertFalse($message->isFinalStatus());
        $this->assertFalse(isset($message['message']));
    }

    public function testMessagesResponseOnLastPage(): void
    {
        $response = MessagesResponse::fromArray([
            'requestId'  => 'req-1',
            'timeZone'   => 'Europe/Athens',
            'messages'   => [['id' => 'a'], 'not-a-message', ['id' => 'b']],
            'pagination' => ['limit' => 100, 'sort' => 'desc', 'hasMore' => false, 'nextCursor' => null],
        ]);

        $this->assertSame('req-1', $response->getRequestId());
        $this->assertSame('Europe/Athens', $response->getTimeZone());
        $this->assertSame(['a', 'b'], array_map(
            static fn (Message $message): string => $message->getId(),
            $response->getMessages()
        ));
        $this->assertSame(100, $response->getLimit());
        $this->assertSame('desc', $response->getSort());
        $this->assertFalse($response->hasMore());
        $this->assertNull($response->getNextCursor());
        $this->assertSame(100, $response['pagination']['limit']);
    }

    public function testImmutabilityOnMessageModels(): void
    {
        $message = new Message(['id' => 'a']);
        $response = new MessagesResponse(['requestId' => 'req-1']);

        try {
            $message['id'] = 'b';
            $this->fail('Expected RayoException to be thrown.');
        } catch (RayoException $e) {
            $this->assertSame('Message is immutable.', $e->getMessage());
        }

        $this->expectException(RayoException::class);
        $this->expectExceptionMessage('MessagesResponse is immutable.');
        unset($response['requestId']);
    }
}
