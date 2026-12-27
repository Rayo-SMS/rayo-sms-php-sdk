# Changelog

All notable changes to the Rayo SMS PHP SDK are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html). Versions are git tags (e.g. `v1.0.0`), which Composer
reads; `composer.json` carries no `version` field.

## [Unreleased]

## [2.3.0] - 2026-12-27

### Added

- List the sender IDs of your account (`GET /v1/sender_ids`), so that you know what you can send as `fromLabel`, with
  `Client::listSenderIds()` and `Client::iterateSenderIds()`. They take a `SenderIdsQuery`, or an array with the
  optional `sort`, `limit`, `usable` and `cursor`. Set `usable` to `true` for only the active and confirmed ones, which
  are those that you can send an SMS from. Each `SenderId` has its label, its type, whether it is usable and active,
  its confirmation state and its creation time.

## [2.2.0] - 2026-12-27

### Added

- Preview how many parts an SMS needs, and how many credits it costs for one recipient, before you send it, with
  `Client::previewSms()` (`POST /v1/preview_sms`). It takes a `PreviewSmsRequest`, or an array with the `smsBody` and,
  optionally, one `toMobileNumber`, whose country sets the price. It returns a `PreviewSmsResponse` with the
  destination country, the encoding, the characters, the parts, the credits per part and the credits. Nothing is sent
  or stored, and no credits are used.

### Changed

- The API now checks the mobile numbers of `toMobileNumber`. It can't send to a number that starts with `+` or `00`
  and doesn't have the country code of a country that it supports, or to one that is too short or too long. Until now,
  it added the country code of your account to the first, so the SMS went to a wrong number, and it ignored the second.
  This is a change of the API, so it applies to every version of the SDK. The README and the docblocks now describe it.
  - `Client::sendSms()`, with or without a `schedule`, throws a `RayoException` with status `422` when there is no
    `toGroup` and none of the numbers is valid, where it used to return a successful response. Nothing is sent or
    scheduled, and `RayoException::getResultDescription()` returns the numbers and the reasons.
  - **Check what you log:** for such a `422`, `getMessage()`, `getResultDescription()`, `getErrorPayload()` and
    `getRawResponseBody()` of `RayoException` can contain mobile numbers of your recipients. Log `getStatusCode()` and
    `getErrorMessage()` instead. The Quick Start example of the README, which printed `getMessage()`, now does this.
  - When at least one number is valid, or there is a `toGroup`, `Client::sendSms()` returns a successful response, as
    before. The API sends to the valid numbers, and records each other one as a message with the status `failure`, which
    costs no credits. So `DeliveryStatus::FAILURE` no longer means only that the API tried to send the message and
    failed.
  - For such a failure, `getMobileNumber()` of `Message`, `SmsDeliveryStatusItem` and `CallbackPayload` returns the
    number as you gave it, without spaces and punctuation, so it can start with `+` or `00`.

## [2.1.1] - 2026-12-25

### Changed

- The API now refuses, with a `422`, requests that it used to accept although some or all of their SMS could never be
  sent. The SDK throws a `RayoException` for them, where it used to return a successful response. This is a change of
  the API, so it applies to every version of the SDK. The README and the docblocks now describe it.
  - `Client::sendSms()` with a `schedule`, when any of the names in `toGroup` is not one of your groups, or when the
    sender ID in `fromLabel` is not active or not confirmed. No schedule is created. An immediate send was already
    refused.
  - `Client::sendSms()`, with or without a `schedule`, when neither `toMobileNumber` nor `toGroup` has a recipient, for
    example because they have only separators. When both are missing or blank, the SDK throws before any request is
    sent, as before.
  - `Client::enableSchedule()`, when the sender ID of the schedule is not active or not confirmed. The schedule stays
    `disabled`.

## [2.1.0] - 2026-12-13

### Added

- Choose which of your account's callbacks receives the delivery statuses of an SMS, with the `callbackId` of
  `Client::sendSms()` (`POST /v1/send_sms`). It is a key of the array payload, the last argument of the `SmsRequest`
  constructor, and `SmsRequest::getCallbackId()`. Without it, the default callback is used, as before. An empty id
  throws a `RayoException` before any request is sent. An id that is not one of your callbacks throws a
  `RayoException` with status `422`, and no SMS is sent.

### Changed

- The README lists every separator that the API accepts between the mobile numbers of `toMobileNumber`: semicolons or
  commas (recommended), new lines or spaces. The API now sends to each of the numbers separated with spaces; until now
  it sent to none of them. Use spaces only when the numbers themselves have no spaces in them.

## [2.0.0] - 2026-12-13

### Added

- `CallbackPayload` has getters for the rest of the callback's time fields: `getTimeZone()`,
  `getRequestedTimestampInUserTimeZone()`, `getLastStatusUpdatedTimestampUtc()` and
  `getLastStatusUpdatedTimestampInUserTimeZone()`. The timestamps are RFC 3339, while
  `getLastStatusUpdatedTimestamp()` still returns the legacy RFC 822 one.

### Removed

- **Breaking:** support for `GET` delivery status callbacks. The server sends every callback as a `POST` request with a
  JSON body, and no longer offers `GET`.
  - `CallbackPayload::fromQueryString()` is removed. Use `CallbackPayload::fromJson()` with the raw request body.
  - `WebhookSignatureVerifier` accepts only `POST` requests. For any other method, `verify()` and
    `verifyPsr7Request()` return `false`, and `verifyOrThrow()` and `computeSignature()` throw a `RayoException`.

### Fixed

- `WebhookSignatureVerifier` accepts the callbacks of a Callback URL without a path, such as
  `https://<your-domain>`. The server signs them with the path `/`, but a PSR-7 request may report an empty path, and
  the signature then never matched.

## [1.0.0] - 2026-12-07

The first release of the SDK, installed with `composer require rayo-sms/rayo-sms-php-sdk`. It supports the patched
PHP releases `~8.2.35 || ~8.3.36 || ~8.4.27 || ~8.5.12`.

### Added

- Send an SMS with `Client::sendSms()` (`POST /v1/send_sms`), which returns an `SmsResponse`.
- Schedule an SMS by passing an `SmsSchedule` as the `schedule` of `sendSms()`: `SmsSchedule::oneOff()` for a single
  delivery, or `SmsSchedule::recurring()` with a `cron(...)` or `rate(...)` expression. Date-times must be RFC 3339
  with an offset. `SmsRequest` rejects a `scheduledAt` field: use `schedule`.
- Manage schedules:
  - delete one with `Client::deleteSchedule()` (`DELETE /v1/sms_request_schedules/{id}`);
  - disable and enable one with `Client::disableSchedule()` and `Client::enableSchedule()`
    (`PUT /v1/sms_request_schedules/{id}/disable|enable`), which return a `ScheduleStateChangeResponse`.

  Their errors come back in two kinds:
  - a `RayoException` with status `422` is final: the schedule's state does not allow the change;
  - a `5XX`, for example while the API's scheduler is unavailable, is temporary, and you can send the request again.

  A failed delete keeps the schedule. The README's Error Handling section says how to tell a final `4XX` from a
  temporary `5XX`.
- Check the account balance with `Client::getBalance()` (`GET /v1/balance_in_credits`).
- List the credit orders of your account (`GET /v1/sms_credit_sales`) with `Client::listSmsCreditSales()` and
  `Client::iterateSmsCreditSales()`, filtered by `sort` and a `dateFrom`/`dateTo` window.
- List the messages your account has sent, with their delivery status (`GET /v1/messages`):
  - `Client::listMessages()` returns one page as a `MessagesResponse`, and `Client::iterateMessages()` walks every
    page lazily by following `nextCursor`.
  - `MessagesQuery` validates the filters before the request is sent. They are `sort`, `limit` (1 to 100),
    `dateFrom`/`dateTo`, `status`, `mobileNumber`, `clientRequestId`, up to 100 `smsServerRequestId`s,
    `smsRequestScheduleId`, `returnMessageContent` and `cursor`.
  - Each `Message` carries its ids, sender, mobile number, status, error description, credits charged, and its
    timestamps in UTC and in your account's time zone. Its text and masked flag come back only when
    `returnMessageContent` is `true`.
- Check delivery status with `Client::checkStatus()` (`GET /v1/check_status`), by `smsServerRequestId` or by
  `clientRequestId`, but not both:
  - A lookup by `clientRequestId` returns the messages of every request sent with it, each with its own
    `smsServerRequestId`.
  - `SmsDeliveryStatusItem::getClientRequestId()` returns `null` for a request sent without a `clientRequestId`.
  - A `404` comes back while a request is still being processed or is scheduled for later, and for good when it
    produced no messages.
- Handle delivery status callbacks:
  - `CallbackPayload` parses them. It returns `smsServerRequestId` and `internalSmsOutDeliveryId` as UUID strings, and
    `internalSmsOutDeliveryId` is the `id` of the message that `listMessages()` returns.
  - Callbacks leave out `clientRequestId` and `errorDescription` when they are blank, and `CallbackPayload` then
    returns `null` for them.
  - `WebhookSignatureVerifier` verifies their HMAC-SHA256 signatures.

[Unreleased]: https://github.com/Rayo-SMS/rayo-sms-php-sdk/compare/v2.3.0...HEAD
[2.3.0]: https://github.com/Rayo-SMS/rayo-sms-php-sdk/compare/v2.2.0...v2.3.0
[2.2.0]: https://github.com/Rayo-SMS/rayo-sms-php-sdk/compare/v2.1.1...v2.2.0
[2.1.1]: https://github.com/Rayo-SMS/rayo-sms-php-sdk/compare/v2.1.0...v2.1.1
[2.1.0]: https://github.com/Rayo-SMS/rayo-sms-php-sdk/compare/v2.0.0...v2.1.0
[2.0.0]: https://github.com/Rayo-SMS/rayo-sms-php-sdk/compare/v1.0.0...v2.0.0
[1.0.0]: https://github.com/Rayo-SMS/rayo-sms-php-sdk/releases/tag/v1.0.0
