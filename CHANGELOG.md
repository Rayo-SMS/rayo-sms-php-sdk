# Changelog

All notable changes to the Rayo SMS PHP SDK are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html). Versions are git tags (e.g. `v1.0.0`), which Composer
reads; `composer.json` carries no `version` field.

## [Unreleased]

## [1.0.0] - 2026-12-07

### Added

- List the messages your account has sent, with their delivery status (`GET /v1/messages`):
  `Client::listMessages()` returns one page as a `MessagesResponse`, and `Client::iterateMessages()` walks every
  page lazily by following `nextCursor`. `MessagesQuery` validates the filters before the request is sent: `sort`,
  `limit` (1 to 100), `dateFrom`/`dateTo`, `status`, `mobileNumber`, `clientRequestId`, up to 100
  `smsServerRequestId`s, `smsRequestScheduleId`, `returnMessageContent` and `cursor`. Each `Message` carries its ids,
  sender, mobile number, status, error description, credits charged and its timestamps in UTC and in your account's
  time zone; its text and masked flag only when `returnMessageContent` is `true`.
- List the credit orders of your account (`GET /v1/sms_credit_sales`) with `Client::listSmsCreditSales()` and
  `Client::iterateSmsCreditSales()`, filtered by `sort` and a `dateFrom`/`dateTo` window.
- Disable and enable schedules with `Client::disableSchedule()` and `Client::enableSchedule()`
  (`PUT /v1/sms_request_schedules/{id}/disable|enable`), which return a `ScheduleStateChangeResponse`.
- Recurring SMS schedules: pass an `SmsSchedule` (`SmsSchedule::oneOff()` or `SmsSchedule::recurring()` with a
  `cron(...)` or `rate(...)` expression) as the `schedule` of `sendSms()`. Date-times must be RFC 3339 with an offset.
- Delete a schedule with `Client::deleteSchedule()` (`DELETE /v1/sms_request_schedules/{id}`).
- Send an SMS (`Client::sendSms()`), check the account balance (`Client::getBalance()`), check delivery status
  (`Client::checkStatus()`), parse delivery status callbacks (`CallbackPayload`) and verify their HMAC-SHA256
  signatures (`WebhookSignatureVerifier`).

### Changed

- The delivery status callback now sends `smsServerRequestId` and `internalSmsOutDeliveryId` as UUID strings; the
  POST callback used to send them as JSON numbers. `CallbackPayload` returns both as strings, as before, so store
  them as strings. `internalSmsOutDeliveryId` is the `id` of the message that `listMessages()` returns.
- `SmsRequest` no longer accepts `scheduledAt`: pass a `schedule` instead.
- Documented how `checkStatus()` behaves: `SmsDeliveryStatusItem::getClientRequestId()` returns `null` for a
  request sent without a `clientRequestId`. A lookup by `clientRequestId` returns the messages of every request sent
  with it, each with its own `smsServerRequestId`. A `404` also comes back while a request is still being processed
  or is scheduled for later, and for good when it produced no messages. The SDK still rejects passing both ids; the
  API accepts both and uses `clientRequestId`.
- Documented that delivery status callbacks leave out `clientRequestId` and `errorDescription` when they are blank;
  `CallbackPayload` then returns `null` for them.
- Documented the errors of `deleteSchedule()`, `disableSchedule()` and `enableSchedule()`: a `RayoException` with
  status `422` is final (the schedule's state does not allow the change, and a schedule that cannot be deleted is
  kept), while a temporary failure, such as the API's scheduler being unavailable, now comes back as a `5XX` that you
  can send again; a failed delete keeps the schedule. These failures used to come back as a `422`. The README's Error
  Handling section says how to tell a final `4XX` from a temporary `5XX`.
- Supported PHP versions are the patched releases `~8.2.35 || ~8.3.36 || ~8.4.27 || ~8.5.12`.

[Unreleased]: https://github.com/Rayo-SMS/rayo-sms-php-sdk/compare/v1.0.0...HEAD
[1.0.0]: https://github.com/Rayo-SMS/rayo-sms-php-sdk/releases/tag/v1.0.0
