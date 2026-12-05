<?php

declare(strict_types=1);

namespace Rayo\SmsSdk\Tests;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Rayo\SmsSdk\Exceptions\RayoException;
use Rayo\SmsSdk\Models\BalanceResponse;
use Rayo\SmsSdk\Models\CallbackPayload;
use Rayo\SmsSdk\Models\DeleteScheduleResponse;
use Rayo\SmsSdk\Models\DeliveryStatus;
use Rayo\SmsSdk\Models\ScheduleStateChangeResponse;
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

        $query = 'clientRequestId=20240316203045&errorDescription=no+error&internalSmsOutDeliveryId=019ae21c-46c0-7c3a-9b1e-5f0e8a3d2c71&lastStatusUpdatedTimestamp=2026-10-21T10%3A00%3A05Z&mobileNumber=306900000001&requestedTimestamp=2026-10-21T10%3A00%3A00Z&senderId=SENDERID&smsServerRequestId=cc479845-0f15-4ae7-b645-6ef6489868c1&status=sent';
        $fromQuery = CallbackPayload::fromQueryString($query);
        $this->assertSame('cc479845-0f15-4ae7-b645-6ef6489868c1', $fromQuery->getSmsServerRequestId());
        $this->assertSame('019ae21c-46c0-7c3a-9b1e-5f0e8a3d2c71', $fromQuery->getInternalSmsOutDeliveryId());
        $this->assertSame('sent', $fromQuery->getStatus());
        $this->assertSame('2026-10-21T10:00:00Z', $fromQuery->getRequestTimestamp());
        $this->assertFalse($fromQuery->isDelivered());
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
