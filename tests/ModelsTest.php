<?php

declare(strict_types=1);

namespace Rayo\SmsSdk\Tests;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Rayo\SmsSdk\Exceptions\RayoException;
use Rayo\SmsSdk\Models\BalanceResponse;
use Rayo\SmsSdk\Models\CallbackPayload;
use Rayo\SmsSdk\Models\DeleteScheduleResponse;
use Rayo\SmsSdk\Models\DeliveryStatus;
use Rayo\SmsSdk\Models\ScheduleStateChangeResponse;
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

    public function testCallbackPayloadFromJsonAndQueryString(): void
    {
        $json = (string) json_encode([
            'smsServerRequestId'         => '1396522',
            'clientRequestId'            => '20240316203045',
            'internalSmsOutDeliveryId'   => '1065597',
            'senderId'                   => 'SENDERID',
            'mobileNumber'               => '306900000001',
            'status'                     => 'delivered',
            'errorDescription'           => 'no error',
            'requestTimestamp'           => '2026-10-21T10:00:00Z',
            'lastStatusUpdatedTimestamp' => '2026-10-21T10:00:05Z',
        ]);

        $payload = CallbackPayload::fromJson($json);
        $this->assertSame('1396522', $payload->getSmsServerRequestId());
        $this->assertSame('20240316203045', $payload->getClientRequestId());
        $this->assertSame('1065597', $payload->getInternalSmsOutDeliveryId());
        $this->assertSame('SENDERID', $payload->getSenderId());
        $this->assertSame('306900000001', $payload->getMobileNumber());
        $this->assertSame('delivered', $payload->getStatus());
        $this->assertSame('no error', $payload->getErrorDescription());
        $this->assertSame('2026-10-21T10:00:00Z', $payload->getRequestTimestamp());
        $this->assertSame('2026-10-21T10:00:05Z', $payload->getLastStatusUpdatedTimestamp());
        $this->assertTrue($payload->isDelivered());
        $this->assertTrue($payload->isFinalStatus());

        $query = 'clientRequestId=20240316203045&errorDescription=no+error&internalSmsOutDeliveryId=1065597&lastStatusUpdatedTimestamp=2026-10-21T10%3A00%3A05Z&mobileNumber=306900000001&requestedTimestamp=2026-10-21T10%3A00%3A00Z&senderId=SENDERID&smsServerRequestId=1396522&status=sent';
        $fromQuery = CallbackPayload::fromQueryString($query);
        $this->assertSame('sent', $fromQuery->getStatus());
        $this->assertSame('2026-10-21T10:00:00Z', $fromQuery->getRequestTimestamp());
        $this->assertFalse($fromQuery->isDelivered());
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
}
