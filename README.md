# Rayo SMS PHP SDK

Official PHP SDK for the Rayo SMS Gateway API. Easily integrate Web-to-SMS functionality, schedule one-off or recurring SMS deliveries, disable, enable, or delete schedules, preview the parts and the cost of an SMS, fetch account credit balances, list credit orders, list sender IDs, list sent messages, track delivery statuses, and verify webhook callbacks in your PHP applications.

## Requirements

- PHP `~8.2.35 || ~8.3.36 || ~8.4.27 || ~8.5.12` (`8.5` / `8.4` recommended)
- `ext-json`
- [Composer](https://getcomposer.org/)

## Installation

Install the package via Composer:

```bash
composer require rayo-sms/rayo-sms-php-sdk
```

## Quick Start

Initialize the client with your API key (managed in **Advanced -> Settings** inside the web application) and the API base URL (`https://<base-url>`):

```php
<?php

require_once 'vendor/autoload.php';

use Rayo\SmsSdk\Client;
use Rayo\SmsSdk\Exceptions\RayoException;

$apiKey  = getenv('SMS_API_KEY');
$baseUrl = 'https://<base-url>';

$client = new Client($apiKey, $baseUrl);

try {
    // Send a simulated SMS (does not consume credits)
    $response = $client->sendSms([
        'fromLabel'        => 'MYBRAND',
        'toMobileNumber'   => '306912345678',
        'smsBody'          => 'Hello from the PHP SDK!',
        'simulateSendFlag' => true,
    ]);

    echo 'SMS Sent! Server Request ID: ' . $response->getSmsServerRequestId() . PHP_EOL;
} catch (RayoException $e) {
    // getErrorMessage() is null when the API gave no error, e.g. for a network error or a field that the SDK rejects.
    // Don't log getMessage() for every error: it can contain mobile numbers (see Error Handling).
    $status = $e->getStatusCode() ?? 'no HTTP status';
    echo 'Error (' . $status . '): ' . ($e->getErrorMessage() ?? $e->getMessage()) . PHP_EOL;
}
```

> **Note:** You can pass either `'https://<base-url>'` or `'https://<base-url>/v1/'` as the base URL—the SDK automatically normalizes the `/v1/` version prefix. You may also pass an options array as the second argument:
> ```php
> $client = new Client($apiKey, [
>     'base_url' => 'https://<base-url>',
>     'timeout'  => 15.0,
> ]);
> ```

---

## Usage Examples

### 1. Sending an SMS (`POST /v1/send_sms`)

You can send an SMS to one or more mobile numbers or to one or more contact groups registered in your account.

Pass several mobile numbers as an array, or as a string separated with `;` or `,` (recommended), new lines or spaces. Use spaces as a separator only when the numbers themselves have no spaces in them.

The API refuses the whole request, and sends no SMS to anyone, when:

- `fromLabel` is not one of your sender IDs, or is one that is not active or not confirmed ([`listSenderIds()`](#8-listing-sender-ids-get-v1sender_ids) tells you which ones you can use);
- any of the names in `toGroup` is not one of your groups;
- neither `toMobileNumber` nor `toGroup` has a recipient, for example because they have only separators;
- there is no `toGroup`, and none of the numbers in `toMobileNumber` is valid (see [Invalid Mobile Numbers](#invalid-mobile-numbers)).

`sendSms()` then throws a `RayoException` with HTTP status `422`, and `getResultDescription()` returns the reason. The SDK itself rejects a missing or blank `fromLabel` or `smsBody`, an `smsBody` of more than 1000 characters, and a request with both `toMobileNumber` and `toGroup` missing or blank, before any request is sent. A group that has no contacts is accepted, although nothing is sent to it.

#### Using an Associative Array

```php
$response = $client->sendSms([
    'fromLabel'                 => 'MYBRAND',
    'toMobileNumber'            => '306912345678;306987654321',
    'toGroup'                   => 'High Valued Customers;Promotion Customers',
    'smsBody'                   => 'Hello! Your order has been dispatched.',
    'clientRequestId'           => 'order-9543212',
    'callbackWhenProcessedFlag' => true,
    'simulateSendFlag'          => false,
    'concatFlag'                => true,
]);

if ($response->isSuccess()) {
    echo 'Username: ' . $response->getUsername() . PHP_EOL;
    echo 'Server Request ID: ' . $response->getSmsServerRequestId() . PHP_EOL;
    echo 'Client Request ID: ' . $response->getClientRequestId() . PHP_EOL;
}
```

#### Using the `SmsRequest` Value Object

```php
use Rayo\SmsSdk\Models\SmsRequest;

$request = new SmsRequest(
    'MYBRAND',                                    // fromLabel (required)
    'Hello! Your verification code is 123456.',   // smsBody (required, max 1000 chars)
    ['306912345678', '306987654321'],             // toMobileNumber (string, array, or null)
    null,                                         // toGroup (string, array, or null)
    'verify-9543212',                             // clientRequestId (optional)
    true,                                         // callbackWhenProcessedFlag (optional)
    false,                                        // simulateSendFlag (optional)
    true                                          // concatFlag (optional)
);

$response = $client->sendSms($request);
```

#### Invalid Mobile Numbers

The API can't send to a mobile number:

- that starts with `+` or `00` and doesn't have the country code of a country that it supports;
- or that is too short or too long, counting its country code. The API adds the country code of your account to a number that doesn't have one.

A number like that doesn't stop the others:

- When at least one other number is valid, or there is a `toGroup`, `sendSms()` returns a successful response. The API sends to the valid numbers, and records each other one as a message with the status `failure` (`DeliveryStatus::FAILURE`), which costs no credits. A schedule does the same every time it runs.
- When no number is valid and there is no `toGroup`, `sendSms()` throws a `RayoException` with HTTP status `422`, and nothing is sent or scheduled. `getResultDescription()` returns the numbers and the reasons.

You find these failures with [`listMessages()`](#9-listing-messages-get-v1messages), [`checkStatus()`](#10-checking-sms-delivery-status-get-v1check_status) and the [delivery status callback](#11-verifying-webhook-delivery-callbacks). Their `getMobileNumber()` returns the number as you gave it, without spaces and punctuation, so it can start with `+` or `00`. In the messages and the callback, `getErrorDescription()` returns the reason.

#### Choosing the Callback That Receives the Delivery Statuses

Your account can have several callbacks, for example one for each of your systems (see [Verifying Webhook Delivery Callbacks](#11-verifying-webhook-delivery-callbacks)). Set `callbackId` to the id of the callback that receives the delivery statuses of this SMS. You find the ids under **Advanced -> Settings -> Callbacks**:

```php
$response = $client->sendSms([
    'fromLabel'                 => 'MYBRAND',
    'toMobileNumber'            => '306912345678',
    'smsBody'                   => 'Hello! Your order has been dispatched.',
    'callbackWhenProcessedFlag' => true,
    'callbackId'                => '019b17c4-7c52-7d3a-9f5e-2b6a1c8d4e70',
]);
```

`SmsRequest` takes it as its last argument, which you can also pass by name: `callbackId: '019b17c4-7c52-7d3a-9f5e-2b6a1c8d4e70'`.

- Without a `callbackId`, or with `null`, the default callback of your account is used.
- An empty `callbackId`, for example from an environment variable that is not set, throws a `RayoException` before any request is sent. Spaces around the id are removed.
- It has an effect only when `callbackWhenProcessedFlag` is `true`.
- With a `schedule`, it applies to every SMS that the schedule sends.
- An id that is not one of your callbacks throws a `RayoException` with HTTP status `422`, and no SMS is sent.
- If the callback is disabled, the SMS is sent, but its delivery statuses are not. They don't go to the default callback instead.

---

### 2. Scheduling One-Off or Recurring SMS Delivery (`POST /v1/send_sms`)

Pass a `schedule` object instead of the removed `scheduledAt` field. The schedule starts at least five minutes in the future.

The sender ID, the groups and the recipients are checked when you create the schedule, as they are for an [immediate send](#1-sending-an-sms-post-v1send_sms). If the API refuses them, `sendSms()` throws a `RayoException` with HTTP status `422` and no schedule is created.

#### One-Off Schedule

```php
use DateTimeImmutable;
use Rayo\SmsSdk\Models\SmsRequest;
use Rayo\SmsSdk\Models\SmsSchedule;

$schedule = SmsSchedule::oneOff(new DateTimeImmutable('+2 hours'));

$response = $client->sendSms(new SmsRequest(
    'MYBRAND',
    'Reminder: Your appointment is tomorrow at 10:00.',
    '306912345678',
    null,
    'appt-1001',
    true,
    false,
    true,
    $schedule
));

if ($response->isScheduled()) {
    echo 'Schedule ID: ' . $response->getSmsRequestScheduleId() . PHP_EOL;
}
```

For recurring delivery, provide a `cron(...)` or `rate(...)` expression, an IANA time zone, a start date, and an optional end date:

```php
use Rayo\SmsSdk\Models\SmsSchedule;

$schedule = SmsSchedule::recurring(
    'cron(30 9 ? * MON-FRI *)',
    'Europe/Athens',
    new DateTimeImmutable('2026-12-01T09:30:00+02:00'),
    new DateTimeImmutable('2027-03-01T09:30:00+02:00')
);

$response = $client->sendSms([
    'fromLabel'      => 'MYBRAND',
    'toMobileNumber' => '306912345678',
    'smsBody'        => 'Your weekday update.',
    'schedule'       => $schedule,
]);
```

You can pass an array instead of an `SmsSchedule`, using the same API field names:

```php
'schedule' => [
    'type'       => 'recurring',
    'expression' => 'rate(2 hours)',
    'timezone'   => 'Europe/Athens',
    'startsAt'   => '2026-12-01T09:30:00+02:00',
    'endsAt'     => '2026-12-15T09:30:00+02:00',
]
```

For `cron(...)`, the fields are minute, hour, day-of-month, month, day-of-week, and year. Use `?` for exactly one of day-of-month or day-of-week. Examples include `cron(30 9 * * ? *)` for every day at 09:30, `cron(30 9 ? * MON-FRI *)` for weekdays, and `rate(2 hours)` for a fixed interval. Date-time values must include an offset.

---

### 3. Deleting a Scheduled SMS (`DELETE /v1/sms_request_schedules/{id}`)

Delete a one-off or recurring schedule using the `smsRequestScheduleId` returned when the schedule was created. Deletion is allowed only while the schedule has no delivery history:

```php
$deleteResponse = $client->deleteSchedule('e0b107da-669a-40f5-b4d0-24fc70409307');

if ($deleteResponse->isSuccess()) {
    echo 'Deleted schedule: ' . $deleteResponse->getSmsRequestScheduleId() . PHP_EOL;
}
```

A schedule that cannot be deleted, for example because it already has delivery history, throws a `RayoException` with HTTP status `422`: the schedule is kept, and sending the request again will not change that; disable it instead. A temporary failure, for example while the underlying scheduled invocations are removed, throws a `RayoException` with a `5XX` status: the schedule is kept, and you can send the request again (see [Error Handling](#error-handling)).

---

### 4. Disabling and Enabling a Scheduled SMS (`PUT /v1/sms_request_schedules/{id}/disable|enable`)

Pause a schedule without losing its delivery history, then resume it later. Only an `active` schedule can be disabled, and only a `disabled` schedule can be enabled:

```php
$scheduleId = 'e0b107da-669a-40f5-b4d0-24fc70409307';

$disabled = $client->disableSchedule($scheduleId);
echo 'State: ' . $disabled->getSmsRequestScheduleState() . PHP_EOL; // "disabled"

$enabled = $client->enableSchedule($scheduleId);
if ($enabled->isExpired()) {
    // A recurring schedule whose endsAt passed while it was disabled moves to "expired" instead of "active"
}
```

Both methods return a `ScheduleStateChangeResponse` with `getSmsRequestScheduleState()` set to `ScheduleStateChangeResponse::STATE_ACTIVE`, `STATE_DISABLED`, or `STATE_EXPIRED`. A one-off schedule cannot be enabled after its start time has passed. The sender ID of the schedule must be active and confirmed, otherwise the schedule stays `disabled`. If your account has to submit company details, they must be confirmed before you can enable a schedule. Refused state changes throw a `RayoException` with HTTP status `422`, and sending the request again will not change that. A temporary failure, for example while the underlying scheduled invocations are updated, throws a `RayoException` with a `5XX` status: you can send the request again.

---

### 5. Previewing the Cost of an SMS (`POST /v1/preview_sms`)

Find out how many parts an SMS needs, and how many credits it costs for one recipient, before you send it. Nothing is sent or stored, and no credits are used:

```php
$preview = $client->previewSms([
    'smsBody'        => 'Your order has shipped.',
    'toMobileNumber' => '306912345678', // optional
]);

echo 'Parts: ' . $preview->getParts() . PHP_EOL;
echo 'Credits: ' . $preview->getCredits() . PHP_EOL;
```

You can also pass a `PreviewSmsRequest`:

```php
use Rayo\SmsSdk\Models\PreviewSmsRequest;

$preview = $client->previewSms(new PreviewSmsRequest('Your order has shipped.', '306912345678'));
```

`toMobileNumber` is a string with one mobile number, whose country sets the price. Without it, or with `null`, the price is the one for the country of your account. A number without the country code of a country that the API supports is taken for one of the country of your account, unless it starts with `+` or `00`.

`previewSms()` returns a `PreviewSmsResponse`:

| Method | Description |
| --- | --- |
| `getRequestId()` | Unique identifier of your request. |
| `getDestinationCountry()` | The country that the price is for, as an ISO 3166-1 alpha-2 code. |
| `getEncoding()` | `gsm` or `unicode` (`PreviewSmsResponse::ENCODING_GSM` and `ENCODING_UNICODE`). |
| `getCharacters()` | The characters that count towards the parts. |
| `getParts()` | The number of parts that the SMS needs. |
| `getCreditsPerPart()` | The credits that one part costs in this country. |
| `getCredits()` | The credits that the SMS costs for one recipient. |

The encoding sets how many characters fit in a part:

| Encoding | When | One part | More parts |
| --- | --- | --- | --- |
| `gsm` | Every character is in the GSM alphabet or can be converted to it, as Greek letters can. | Up to 160 characters | 153 characters each |
| `unicode` | Any other character, such as an emoji, makes the whole SMS Unicode. | Up to 70 characters | 67 characters each |

- In `gsm`, each of the characters `^ { } \ [ ~ ] | €` counts as 2. In `unicode`, most emojis count as 2 or more.
- The API doesn't change the characters of an SMS of up to 70 characters. In a longer one, Greek letters lose their accents, the quotes `«` and `»` are removed, and a few other characters are replaced with similar ones, so that it needs fewer parts. `getCharacters()` counts the text after these changes.
- In a `gsm` SMS, small Greek letters arrive as capitals, because the GSM alphabet has only capital ones.

The cost is the one that you are charged when you send the same text, as long as prices don't change in the meantime. In the rare case that the mobile network operators count the parts differently, you are charged for the parts that were actually used.

The SDK rejects a missing or blank `smsBody`, one of more than 1000 characters, an empty `toMobileNumber` and any other field, such as `toGroup`, before any request is sent. The API answers with a `422`, and `previewSms()` throws a `RayoException`, when `toMobileNumber` is not one valid mobile number, or starts with `+` or `00` and has the country code of a country that the API doesn't support.

---

### 6. Checking Account Balance (`GET /v1/balance_in_credits`)

Retrieve your remaining balance in credits:

```php
$balance = $client->getBalance();

echo 'Request ID: ' . $balance->getRequestId() . PHP_EOL;
echo 'Remaining Credits: ' . $balance->getCredits() . PHP_EOL;
```

---

### 7. Listing Credit Orders (`GET /v1/sms_credit_sales`)

List the credit orders (SMS credit sales) of your account. Every parameter is optional:

| Parameter | Description |
| --- | --- |
| `sort` | `asc` (the default) returns the oldest orders first, `desc` the newest first. Orders are sorted by the time they were created. |
| `dateFrom` | Only orders sold at or after this moment. |
| `dateTo` | Only orders sold before this moment: `dateTo` itself is excluded. Must be later than `dateFrom`. |
| `cursor` | The next cursor of the previous page. Omit it for the first page. |

`dateFrom` and `dateTo` take a `DateTimeInterface` or an RFC 3339 string with its offset (e.g. `2026-12-01T00:00:00+02:00` or `2026-11-30T22:00:00Z`). Dates without an offset, dates without a time, and dates that do not exist are rejected before any request is sent. The SDK URL-encodes the `+` of an offset for you. Because `dateTo` is excluded, set it to the start of the next period: the `dateTo` of one period can be the `dateFrom` of the next without missing an order or returning one twice.

#### Iterating Over All Orders

`iterateSmsCreditSales()` fetches the pages one at a time, as you consume them, and yields each order as a `SmsCreditSale`:

```php
use DateTimeImmutable;
use DateTimeZone;
use Rayo\SmsSdk\Models\SmsCreditSale;

$athens = new DateTimeZone('Europe/Athens');

$orders = $client->iterateSmsCreditSales([
    'dateFrom' => new DateTimeImmutable('2026-12-01 00:00:00', $athens),
    'dateTo'   => new DateTimeImmutable('2027-01-01 00:00:00', $athens),
]);

foreach ($orders as $order) {
    echo sprintf(
        "%s | %s | %d credits | %.2f %s (VAT %d%%: %.2f) | %s\n",
        $order->getSoldAtInUserTimeZone(),
        $order->getId(),
        $order->getNumberOfCredits(),
        $order->getAmountPaid(),
        $order->getCurrency(),
        $order->getVatPercentage(),
        $order->getVatAmount(),
        $order->getPaymentMethod() // SmsCreditSale::PAYMENT_METHOD_* constant
    );
}
```

#### Fetching One Page at a Time

`listSmsCreditSales()` returns one page of at most 25 orders as a `SmsCreditSalesResponse`. To get the next page, send the same query again with the page's next cursor:

```php
use Rayo\SmsSdk\Models\SmsCreditSalesQuery;

$query = new SmsCreditSalesQuery(SmsCreditSalesQuery::SORT_DESC, '2026-12-01T00:00:00+02:00');

do {
    $page = $client->listSmsCreditSales($query);

    foreach ($page->getSmsCreditSales() as $order) {
        // ...
    }

    if ($page->getNextCursor() !== null) {
        $query = $query->withCursor($page->getNextCursor()); // keeps the same sort, dateFrom and dateTo
    }
} while ($page->getNextCursor() !== null);
```

Each page also exposes `getRequestId()`, `getTimeZone()` (the IANA time zone of your account, used for the `...InUserTimeZone` timestamps), `getLimit()`, `getSort()` and `hasMore()`. Treat the cursor as opaque.

Each `SmsCreditSale` has `getId()`, `getAmount()` (excluding VAT), `getVatPercentage()`, `getVatAmount()`, `getAmountPaid()` (including VAT), `getCurrency()`, `getNumberOfCredits()`, `getPaymentMethod()`, `isAcknowledged()`, `getSoldAtUtc()`, `getSoldAtInUserTimeZone()`, `getCreatedAtUtc()`, `getCreatedAtInUserTimeZone()` and `getSourceSmsCreditSaleId()`. The last one is only for brand owners: for an order that records credits transferred from your balance to one of your users, it is the `id` of that user's order; it is `null` for your own orders and for other accounts.

Invalid parameters that reach the server, such as a cursor issued for another `sort`, throw a `RayoException` with HTTP status `422`.

---

### 8. Listing Sender IDs (`GET /v1/sender_ids`)

List the sender IDs of your account, to find out what you can send as `fromLabel`. Every parameter is optional:

| Parameter | Description |
| --- | --- |
| `sort` | `asc` (the default) returns the oldest sender IDs first, `desc` the newest first. Sender IDs are sorted by the time they were created. |
| `limit` | The maximum number of sender IDs in a page, from `1` to `100`. The server's default is `25`. |
| `usable` | `true` returns only the sender IDs that you can send an SMS from, which are active and confirmed. `false` returns only the others. Omit it for all of them. |
| `cursor` | The next cursor of the previous page. Omit it for the first page. |

The SDK validates the parameters before it sends the request. `limit` is an integer and `usable` a boolean.

#### Iterating Over All Sender IDs

`iterateSenderIds()` fetches the pages one at a time, as you consume them, and yields each sender ID as a `SenderId`:

```php
foreach ($client->iterateSenderIds(['usable' => true]) as $senderId) {
    echo $senderId->getLabel() . PHP_EOL; // send it as fromLabel
}
```

#### Fetching One Page at a Time

`listSenderIds()` returns one page as a `SenderIdsResponse`. To get the next page, send the same query again with the page's next cursor:

```php
use Rayo\SmsSdk\Models\SenderIdsQuery;

$query = new SenderIdsQuery(sort: SenderIdsQuery::SORT_DESC, limit: 100);

do {
    $page = $client->listSenderIds($query);

    foreach ($page->getSenderIds() as $senderId) {
        echo $senderId->getLabel() . ': ' . ($senderId->isUsable() ? 'usable' : 'not usable') . PHP_EOL;
    }

    if ($page->getNextCursor() !== null) {
        $query = $query->withCursor($page->getNextCursor()); // keeps the same sort, limit and usable
    }
} while ($page->getNextCursor() !== null);
```

Each page also exposes `getRequestId()`, `getTimeZone()` (the IANA time zone of your account, used for the `...InUserTimeZone` timestamps), `getLimit()`, `getSort()` and `hasMore()`. Treat the cursor as opaque.

Each `SenderId` has:

- `getId()`: the unique identifier of the sender ID. `fromLabel` takes the label, not this.
- `getLabel()`: what the recipients see as the sender. Send it as `fromLabel`.
- `getType()`: `mobile_number` (`SenderId::TYPE_MOBILE_NUMBER`) when the label has only digits, optionally after a `+`; otherwise `text` (`SenderId::TYPE_TEXT`).
- `isUsable()`: whether you can send an SMS from it, because it is active and confirmed.
- `isActive()`: `false` when it has been deactivated in the web application.
- `getConfirmationState()`: `confirmed`, `pending_confirmation` or `expired` (`SenderId::CONFIRMATION_STATE_*`). A mobile number waits for its confirmation with the code that is sent to it, and expires when the code is not used in time. A text needs no confirmation.
- `getCreatedAtUtc()` and `getCreatedAtInUserTimeZone()`.

Invalid parameters that reach the server, such as a cursor issued for another `sort`, throw a `RayoException` with HTTP status `422`.

---

### 9. Listing Messages (`GET /v1/messages`)

List the SMS messages your account has sent, with their delivery status. Every parameter is optional, and the filters combine: a message is returned only when it matches every filter you set.

| Parameter | Description |
| --- | --- |
| `sort` | `asc` (the default) returns the oldest messages first, `desc` the newest first. Messages are sorted by the time they were created. |
| `limit` | The maximum number of messages in a page, from `1` to `100`. The server's default is `25`. |
| `dateFrom` | Only messages created at or after this moment. |
| `dateTo` | Only messages created before this moment: `dateTo` itself is excluded. Must be later than `dateFrom`. |
| `status` | Only messages in one of these delivery statuses: an array of `DeliveryStatus` constants, or a comma-separated string such as `'not_delivered,unknown_delivery'`. |
| `mobileNumber` | Only messages sent to a mobile number that ends with these digits, e.g. `306912345678`, `6912345678` or `5678`. Digits only, optionally after a `+`. |
| `clientRequestId` | Only messages whose `clientRequestId` is exactly this value (case-sensitive). |
| `smsServerRequestId` | Only messages of these requests: up to 100 `smsServerRequestId`s, as an array or a comma-separated string. |
| `smsRequestScheduleId` | Only messages sent by this schedule. |
| `returnMessageContent` | `true` also returns the text of each message and whether it has been masked. `false` (the default) leaves both out. |
| `cursor` | The next cursor of the previous page. Omit it for the first page. |

`dateFrom` and `dateTo` take a `DateTimeInterface` or an RFC 3339 string with its offset, as for credit orders. The SDK validates the parameters before it sends the request, sends lists comma-separated and `returnMessageContent` as `true` or `false`, and URL-encodes the `+` of an offset or of a mobile number for you.

#### Iterating Over All Messages

`iterateMessages()` fetches the pages one at a time, as you consume them, and yields each message as a `Message`:

```php
use DateTimeImmutable;
use DateTimeZone;
use Rayo\SmsSdk\Models\DeliveryStatus;

$athens = new DateTimeZone('Europe/Athens');

$messages = $client->iterateMessages([
    'limit'    => 100,
    'dateFrom' => new DateTimeImmutable('2026-12-01 00:00:00', $athens),
    'dateTo'   => new DateTimeImmutable('2027-01-01 00:00:00', $athens),
    'status'   => [DeliveryStatus::NOT_DELIVERED, DeliveryStatus::ERROR],
]);

foreach ($messages as $message) {
    echo sprintf(
        "%s | %s | %s | %s | %.2f credits | %s\n",
        $message->getCreatedAtInUserTimeZone(),
        $message->getId(),
        $message->getMobileNumber(),
        $message->getStatus(),
        $message->getCredits(),
        $message->getErrorDescription() ?? '-'
    );
}
```

#### Fetching One Page at a Time

`listMessages()` returns one page as a `MessagesResponse`. To get the next page, send the same query again with the page's next cursor:

```php
use Rayo\SmsSdk\Models\MessagesQuery;

$query = new MessagesQuery(
    sort: MessagesQuery::SORT_DESC,
    mobileNumber: '+306912345678',
    returnMessageContent: true
);

do {
    $page = $client->listMessages($query);

    foreach ($page->getMessages() as $message) {
        echo $message->getMessage() . PHP_EOL; // a row of * once the text has been masked
    }

    if ($page->getNextCursor() !== null) {
        $query = $query->withCursor($page->getNextCursor()); // keeps the same sort and filters
    }
} while ($page->getNextCursor() !== null);
```

Each page also exposes `getRequestId()`, `getTimeZone()` (the IANA time zone of your account, used for the `...InUserTimeZone` timestamps), `getLimit()`, `getSort()` and `hasMore()`. Treat the cursor as opaque.

Each `Message` has:

- `getId()`: the message's id, which the delivery status callback sends as `internalSmsOutDeliveryId`.
- `getSmsServerRequestId()`: the id of the request that sent it, or `null` for some messages sent before June 2016.
- `getSmsRequestScheduleId()`: the schedule that sent it, or `null` if it was not scheduled.
- `getSenderId()`: the label that the SMS was sent from, as it was given in `fromLabel`. To find its [sender ID](#8-listing-sender-ids-get-v1sender_ids), compare it with `SenderId::getLabel()`, not with `SenderId::getId()`, and ignore the letter case, as the API does.
- `getClientRequestId()`, `getMobileNumber()`, `getStatus()` and `getErrorDescription()`.
- `getCredits()`: the credits charged, which stay `0` until the message has been sent out (`sent`, `delivered`, `not_delivered`, `unknown_delivery`).
- `getCreatedAtUtc()`, `getCreatedAtInUserTimeZone()`, `getLastStatusUpdatedAtUtc()` and `getLastStatusUpdatedAtInUserTimeZone()`.
- `isDelivered()` and `isFinalStatus()`.

`getMessage()` and `isMasked()` are filled only when the query sets `returnMessageContent` to `true`; otherwise `getMessage()` is `null`, `isMasked()` is `false` and `hasMessageContent()` is `false`.

Invalid parameters that reach the server, such as a `smsServerRequestId` that is not a UUID or a cursor issued for another `sort`, throw a `RayoException` with HTTP status `422`.

---

### 10. Checking SMS Delivery Status (`GET /v1/check_status`)

Query the delivery status of all outgoing messages belonging to an SMS request by **either** `smsServerRequestId` **or** `clientRequestId`. The SDK rejects a call that passes both, though the API accepts it and then ignores `smsServerRequestId`.

```php
use Rayo\SmsSdk\Models\DeliveryStatus;

// Option A: By server-generated request ID
$deliveries = $client->checkStatusByServerRequestId('cc479845-0f15-4ae7-b645-6ef6489868c1');

// Option B: By client-assigned request ID
$deliveries = $client->checkStatusByClientRequestId('order-9543212');

foreach ($deliveries as $item) {
    echo sprintf(
        "Mobile: %s | Status: %s | Delivery ID: %s\n",
        $item->getMobileNumber(),
        $item->getStatus(),
        $item->getInternalSmsOutDeliveryId()
    );

    if ($item->getStatus() === DeliveryStatus::DELIVERED) {
        // Message was delivered to the handset
    }
}
```

- A `clientRequestId` doesn't have to be unique. If you sent more than one SMS request with it (e.g. a resend, or each run of a recurring schedule), you get back the messages of all of them; tell them apart by `getSmsServerRequestId()`.
- `getClientRequestId()` returns `null` for a request sent without a `clientRequestId`.
- A `RayoException` with status `404` doesn't always mean the id is wrong. It also comes back while the request is still being processed or while it is scheduled for later; try again later. It stays `404` for good when the request produced no messages, e.g. a duplicate of a message you sent recently, or a group with no contacts.

#### Possible Delivery Status Values (`Rayo\SmsSdk\Models\DeliveryStatus`)

| Constant | Value | Description |
| --- | --- | --- |
| `DeliveryStatus::NEW` | `new` | Initial status |
| `DeliveryStatus::TEMP_LOCKED` | `temp_locked` | Internal processing status |
| `DeliveryStatus::PROCESSING_ERROR` | `processing_error` | Failed to process the request; will not retry |
| `DeliveryStatus::FAILURE` | `failure` | Retried multiple times and failed, or never tried, because the mobile number is [not valid or its country is not supported](#invalid-mobile-numbers) |
| `DeliveryStatus::SENT` | `sent` | Message left the network |
| `DeliveryStatus::ERROR` | `error` | Temporary error; will retry |
| `DeliveryStatus::DELIVERED` | `delivered` | Delivered to the handset |
| `DeliveryStatus::NOT_DELIVERED` | `not_delivered` | Sent out, but could not be delivered to the handset |
| `DeliveryStatus::UNKNOWN_DELIVERY` | `unknown_delivery` | Sent out, but no handset confirmation received within 24 hours |

---

### 11. Verifying Webhook Delivery Callbacks

Add a callback with the URL of your endpoint under **Advanced -> Settings -> Callbacks**. When an SMS is sent with `callbackWhenProcessedFlag` set to `true`, the server sends every delivery status update to it as a signed `POST` request with a JSON body.

You can add more than one callback. Each has its own id and its own signing secret, and one of them is the default: it receives the delivery statuses of every SMS that doesn't choose another one with [`callbackId`](#choosing-the-callback-that-receives-the-delivery-statuses). In each endpoint, verify the signature with the signing secret of its own callback.

The server reads the URL, the signing secret and whether the callback is enabled when it sends each status update. An SMS that chose a callback which is now disabled or deleted gets no status updates, and they don't go to the default callback instead.

The URL of a callback must start with `http://` or `https://` and be reachable from the internet: the server doesn't send callbacks to private or internal addresses such as `localhost`. It doesn't follow redirects either, so give the final address of your endpoint.

Use `WebhookSignatureVerifier` to verify the HMAC-SHA256 signature header in constant time, and `CallbackPayload` to inspect the delivery report:

```php
use Rayo\SmsSdk\Models\CallbackPayload;
use Rayo\SmsSdk\Webhooks\WebhookSignatureVerifier;

$signingSecret     = getenv('SMS_CALLBACK_SIGNING_SECRET');
$incomingSignature = $_SERVER['HTTP_<SIGNATURE_HEADER>'] ?? ''; // e.g. from your provider's signature header
$method            = $_SERVER['REQUEST_METHOD'] ?? '';
$requestPath       = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$dateHeader        = $_SERVER['HTTP_DATE'] ?? '';
$contentType       = $_SERVER['CONTENT_TYPE'] ?? '';
$rawPayload        = (string) file_get_contents('php://input');

if (!WebhookSignatureVerifier::verify(
    $incomingSignature,
    $signingSecret,
    $method,
    $requestPath,
    $rawPayload,
    $dateHeader,
    $contentType
)) {
    http_response_code(401);
    echo json_encode(['message' => 'Invalid signature']);
    exit;
}

$callback     = CallbackPayload::fromJson($rawPayload);
$status       = $callback->getStatus();
$mobileNumber = $callback->getMobileNumber();
```

The callback leaves out `clientRequestId` when the SMS was sent without one, and `errorDescription` when no error description has been recorded; `getClientRequestId()` and `getErrorDescription()` then return `null`.

Every id in the callback is a string. `getSmsServerRequestId()` is the UUID that `sendSms()` returned, and `getInternalSmsOutDeliveryId()` is the UUID of the message, the same as `Message::getId()` from `listMessages()`. Callbacks used to send these ids as JSON numbers; store them as strings.

`getSenderId()` is not one of these UUIDs: it returns the label that the SMS was sent from, the same as `Message::getSenderId()`. Compare it with `SenderId::getLabel()`, not with `SenderId::getId()`, and ignore the letter case.

The callback's timestamps are:

- `getRequestTimestamp()` and `getLastStatusUpdatedTimestampUtc()`: when the SMS request was received and when the status last changed, in UTC (RFC 3339).
- `getRequestedTimestampInUserTimeZone()` and `getLastStatusUpdatedTimestampInUserTimeZone()`: the same moments in your time zone (RFC 3339). `getTimeZone()` returns its IANA name, e.g. `Europe/Amsterdam`.
- `getLastStatusUpdatedTimestamp()`: when the status last changed, in the legacy RFC 822 format. Prefer `getLastStatusUpdatedTimestampUtc()`.

You can also verify a PSR-7 `ServerRequestInterface` directly:

```php
$isValid = WebhookSignatureVerifier::verifyPsr7Request(
    $psr7Request,
    $signingSecret,
    '<signature-header-name>'
);
```

---

## Error Handling

All SDK validation errors, network errors, and non-2xx API responses throw `Rayo\SmsSdk\Exceptions\RayoException`:

```php
use Rayo\SmsSdk\Exceptions\RayoException;

try {
    $client->sendSms([
        'fromLabel'      => 'INVALID_SENDER',
        'toMobileNumber' => '306912345678',
        'smsBody'        => 'Test message',
    ]);
} catch (RayoException $e) {
    $httpStatus        = $e->getStatusCode();        // e.g. 401, 404, 422, 500
    $errorMessage      = $e->getErrorMessage();      // Top-level "error" field from response JSON
    $resultCode        = $e->getResultCode();        // "0" on API validation failure
    $resultDescription = $e->getResultDescription(); // Detailed "ERROR: ..." description
    $errorPayload      = $e->getErrorPayload();      // Full decoded JSON array (if any)
}
```

**Mobile numbers in errors:** take care with what you log or send to an error tracker. When `sendSms()` is refused because no mobile number is valid, the API names up to 10 of the numbers in its description of the error. So `getMessage()`, `getResultDescription()`, `getErrorPayload()` and `getRawResponseBody()` can contain mobile numbers of your recipients. Log `getStatusCode()` and `getErrorMessage()` instead.

`getErrorMessage()` is `null` when the API gave no error: for a network error, a response without a JSON error, or a request that the SDK itself rejects. For `sendSms()`, you can then use `getMessage()`, as the [Quick Start](#quick-start) does. For `listMessages()` and `iterateMessages()` with a `mobileNumber` filter, don't log it: the message of a network error, also in `getPrevious()`, contains the URL of the request, with the number.

Decide what to do from the HTTP status, not from the message:

- `4XX` (e.g. `401`, `404`, `422`): the API refused the request. Sending it again unchanged will not help, except for the `404` of `checkStatus()` described above.
- `5XX`: a temporary failure on the server side. The SDK does not retry on its own; you can send the request again, waiting longer between attempts and giving up after a few. A `5XX` from the API has the body `{"status": 500, "error": "Internal Server Error"}`, so `getErrorMessage()` returns the reason phrase; a `502`, `503` or `504` can also come from the infrastructure in front of the API with a body that is not JSON, in which case `getErrorPayload()` returns `null`. `deleteSchedule()`, `disableSchedule()` and `enableSchedule()` answer every failure that sending the request again can fix with a `5XX`, and only the final ones with a `422`.

## Changelog

See [CHANGELOG.md](./CHANGELOG.md) for the changes in each release.

## Testing

Run the PHPUnit test suite:

```bash
composer test
```

## Contributing

Contributions, bug reports, and pull requests are welcome! To contribute enhancements or fixes:

1. Fork the repository and create a branch (`git checkout -b feat/your-feature`).
2. Install dependencies (`composer update`) and make your changes in `src/` with corresponding unit tests in `tests/`.
3. Verify your changes pass validation and tests:
   ```bash
   composer validate --strict
   composer test
   ```
4. Open a Pull Request.

Please read [CONTRIBUTING.md](./CONTRIBUTING.md) for full details on local/Docker setup, project structure, PHP 8.2+ compatibility rules, and PR guidelines.

## Security Best Practices

- Keep your API keys and webhook signing secrets confidential. Never commit them to version control.
- Always use `https://` for your `<base-url>` in production.
- Verify incoming webhook signatures using `WebhookSignatureVerifier` before processing delivery reports.

## License

This SDK is open-source software licensed under the [MIT License](./LICENSE).

