<?php

declare(strict_types=1);

namespace Rayo\SmsSdk;

use Generator;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use Rayo\SmsSdk\Exceptions\RayoException;
use Rayo\SmsSdk\Models\BalanceResponse;
use Rayo\SmsSdk\Models\DeleteScheduleResponse;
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
use Rayo\SmsSdk\Models\SmsResponse;

class Client
{
    public const DEFAULT_TIMEOUT = 10.0;
    public const API_VERSION_PREFIX = 'v1';

    private ClientInterface $httpClient;
    private string $apiKey;
    private string $baseUrl;

    /**
     * @param string $apiKey The private API key from Advanced -> Settings.
     * @param string|array<string, mixed> $baseUrlOrOptions The API base URL (e.g. "https://<base-url>") or an options array containing 'base_url'.
     * @param array<string, mixed> $options Additional Guzzle/SDK options ('timeout', 'http_client', 'handler', 'headers', etc.).
     * @throws RayoException
     */
    public function __construct(string $apiKey, $baseUrlOrOptions = [], array $options = [])
    {
        $trimmedApiKey = trim($apiKey);
        if ($trimmedApiKey === '') {
            throw new RayoException('API Key cannot be empty.');
        }

        // Strip a leading "Bearer " prefix if the caller passed one so we don't duplicate it
        $this->apiKey = (string) preg_replace('/^Bearer\s+/i', '', $trimmedApiKey);
        if ($this->apiKey === '') {
            throw new RayoException('API Key cannot be empty.');
        }

        if (is_string($baseUrlOrOptions)) {
            $options['base_url'] = $baseUrlOrOptions;
        } elseif (is_array($baseUrlOrOptions)) {
            $options = array_merge($baseUrlOrOptions, $options);
        } else {
            throw new RayoException('The second constructor argument must be a base URL string or an options array.');
        }

        $rawBaseUrl = isset($options['base_url']) && is_string($options['base_url'])
            ? trim($options['base_url'])
            : '';

        if ($rawBaseUrl === '') {
            throw new RayoException("Base URL is required (e.g. 'https://<base-url>').");
        }

        $this->baseUrl = self::normalizeBaseUrl($rawBaseUrl);

        if (isset($options['http_client']) && $options['http_client'] instanceof ClientInterface) {
            $this->httpClient = $options['http_client'];
            return;
        }

        $guzzleConfig = [
            'base_uri' => $this->baseUrl,
            'headers'  => array_merge([
                'Authorization' => 'Bearer ' . $this->apiKey,
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ], isset($options['headers']) && is_array($options['headers']) ? $options['headers'] : []),
            'timeout'  => isset($options['timeout']) ? (float) $options['timeout'] : self::DEFAULT_TIMEOUT,
        ];

        if (isset($options['handler'])) {
            $guzzleConfig['handler'] = $options['handler'];
        }

        if (isset($options['connect_timeout'])) {
            $guzzleConfig['connect_timeout'] = (float) $options['connect_timeout'];
        }

        if (isset($options['verify'])) {
            $guzzleConfig['verify'] = $options['verify'];
        }

        $this->httpClient = new GuzzleClient($guzzleConfig);
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    /**
     * Send an SMS or schedule an SMS for future delivery (`POST /v1/send_sms`).
     *
     * A RayoException with status `422` means that the API refused the request, and no SMS is sent or scheduled:
     * for example because `fromLabel` is not one of your sender ids, or is not active or not confirmed, because any
     * of the names in `toGroup` is not one of your groups, because neither `toMobileNumber` nor `toGroup` has a
     * recipient, or because there is no `toGroup` and none of the numbers in `toMobileNumber` is valid.
     * RayoException::getResultDescription() returns the reason. listSenderIds() tells you which sender ids
     * you can use as `fromLabel`.
     *
     * When at least one number is valid, or there is a `toGroup`, the API sends to the valid numbers and records each
     * other one as a message with the status DeliveryStatus::FAILURE, which costs no credits. A number is not valid
     * when it starts with `+` or `00` and doesn't have the country code of a country that the API supports, or when it
     * is too short or too long.
     *
     * @param SmsRequest|array<string, mixed> $payload SmsRequest model or associative array with keys:
     *                                                 fromLabel, smsBody, toMobileNumber, toGroup,
     *                                                 clientRequestId, callbackWhenProcessedFlag, callbackId,
     *                                                 simulateSendFlag, concatFlag, schedule
     * @return SmsResponse
     * @throws RayoException
     */
    public function sendSms($payload): SmsResponse
    {
        if ($payload instanceof SmsRequest) {
            $smsRequest = $payload;
        } elseif (is_array($payload)) {
            $smsRequest = SmsRequest::fromArray($payload);
        } else {
            throw new RayoException('Payload must be an instance of SmsRequest or an associative array.');
        }

        $data = $this->request('POST', 'send_sms', [
            'json' => $smsRequest->toArray(),
        ]);

        return SmsResponse::fromArray($data);
    }

    /**
     * Preview how many parts an SMS needs and how many credits it costs for one recipient (`POST /v1/preview_sms`).
     *
     * Nothing is sent or stored, and no credits are used. The price is the one of the country of `toMobileNumber` or,
     * without it, of the country of your account.
     *
     * A RayoException with status `422` means that `toMobileNumber` is not one valid mobile number, or that it starts
     * with `+` or `00` and has the country code of a country that the API doesn't support.
     *
     * @param PreviewSmsRequest|array<string, mixed> $payload PreviewSmsRequest model or associative array with keys:
     *                                                        smsBody, toMobileNumber (optional)
     * @return PreviewSmsResponse
     * @throws RayoException
     */
    public function previewSms($payload): PreviewSmsResponse
    {
        if ($payload instanceof PreviewSmsRequest) {
            $previewRequest = $payload;
        } elseif (is_array($payload)) {
            $previewRequest = PreviewSmsRequest::fromArray($payload);
        } else {
            throw new RayoException('Payload must be an instance of PreviewSmsRequest or an associative array.');
        }

        $data = $this->request('POST', 'preview_sms', [
            'json' => $previewRequest->toArray(),
        ]);

        return PreviewSmsResponse::fromArray($data);
    }

    /**
     * Retrieve current account balance in credits (`GET /v1/balance_in_credits`).
     *
     * @return BalanceResponse
     * @throws RayoException
     */
    public function getBalance(): BalanceResponse
    {
        $data = $this->request('GET', 'balance_in_credits');

        return BalanceResponse::fromArray($data);
    }

    /**
     * Alias for getBalance() matching the OpenAPI operationId (`GET /v1/balance_in_credits`).
     *
     * @return BalanceResponse
     * @throws RayoException
     */
    public function getBalanceInCredits(): BalanceResponse
    {
        return $this->getBalance();
    }

    /**
     * List one page (at most 25) of the credit orders of your account (`GET /v1/sms_credit_sales`).
     *
     * To get the next page, call again with the same query and the response's next cursor:
     * `$query->withCursor($page->getNextCursor())`. iterateSmsCreditSales() does this for you.
     *
     * @param SmsCreditSalesQuery|array<string, mixed> $query SmsCreditSalesQuery model or associative array with
     *                                                        the optional keys sort, dateFrom, dateTo, cursor
     * @return SmsCreditSalesResponse
     * @throws RayoException
     */
    public function listSmsCreditSales($query = []): SmsCreditSalesResponse
    {
        $data = $this->request('GET', 'sms_credit_sales', [
            'query' => self::smsCreditSalesQuery($query)->toArray(),
        ]);

        return SmsCreditSalesResponse::fromArray($data);
    }

    /**
     * Iterate over every credit order that matches the query, fetching the pages
     * (`GET /v1/sms_credit_sales`) one at a time as they are needed.
     *
     * @param SmsCreditSalesQuery|array<string, mixed> $query SmsCreditSalesQuery model or associative array with
     *                                                        the optional keys sort, dateFrom, dateTo, cursor
     * @return Generator<int, SmsCreditSale, mixed, void>
     * @throws RayoException On an invalid query when called, and on a failed page request while iterating.
     */
    public function iterateSmsCreditSales($query = []): Generator
    {
        // Validate now rather than when iteration starts.
        return $this->iterateSmsCreditSalePages(self::smsCreditSalesQuery($query));
    }

    /**
     * @return Generator<int, SmsCreditSale, mixed, void>
     * @throws RayoException
     */
    private function iterateSmsCreditSalePages(SmsCreditSalesQuery $pageQuery): Generator
    {
        do {
            $page = $this->listSmsCreditSales($pageQuery);
            foreach ($page->getSmsCreditSales() as $smsCreditSale) {
                yield $smsCreditSale;
            }

            $nextCursor = $page->getNextCursor();
            if ($nextCursor !== null) {
                $pageQuery = $pageQuery->withCursor($nextCursor);
            }
        } while ($nextCursor !== null);
    }

    /**
     * @param mixed $query
     * @throws RayoException
     */
    private static function smsCreditSalesQuery($query): SmsCreditSalesQuery
    {
        if ($query instanceof SmsCreditSalesQuery) {
            return $query;
        }

        if (is_array($query)) {
            return SmsCreditSalesQuery::fromArray($query);
        }

        throw new RayoException('Query must be an instance of SmsCreditSalesQuery or an associative array.');
    }

    /**
     * List one page of the sender ids of your account (`GET /v1/sender_ids`), so that you know what you can send as
     * `fromLabel` with sendSms(). With `usable` set to true, only the active and confirmed ones are returned.
     *
     * To get the next page, call again with the same query and the response's next cursor:
     * `$query->withCursor($page->getNextCursor())`. iterateSenderIds() does this for you.
     *
     * @param SenderIdsQuery|array<string, mixed> $query SenderIdsQuery model or associative array with the optional
     *                                                   keys sort, limit, usable, cursor
     * @return SenderIdsResponse
     * @throws RayoException
     */
    public function listSenderIds($query = []): SenderIdsResponse
    {
        $data = $this->request('GET', 'sender_ids', [
            'query' => self::senderIdsQuery($query)->toArray(),
        ]);

        return SenderIdsResponse::fromArray($data);
    }

    /**
     * Iterate over every sender id that matches the query, fetching the pages (`GET /v1/sender_ids`)
     * one at a time as they are needed.
     *
     * @param SenderIdsQuery|array<string, mixed> $query SenderIdsQuery model or associative array; see listSenderIds()
     * @return Generator<int, SenderId, mixed, void>
     * @throws RayoException On an invalid query when called, and on a failed page request while iterating.
     */
    public function iterateSenderIds($query = []): Generator
    {
        // Validate now rather than when iteration starts.
        return $this->iterateSenderIdPages(self::senderIdsQuery($query));
    }

    /**
     * @return Generator<int, SenderId, mixed, void>
     * @throws RayoException
     */
    private function iterateSenderIdPages(SenderIdsQuery $pageQuery): Generator
    {
        do {
            $page = $this->listSenderIds($pageQuery);
            foreach ($page->getSenderIds() as $senderId) {
                yield $senderId;
            }

            $nextCursor = $page->getNextCursor();
            if ($nextCursor !== null) {
                $pageQuery = $pageQuery->withCursor($nextCursor);
            }
        } while ($nextCursor !== null);
    }

    /**
     * @param mixed $query
     * @throws RayoException
     */
    private static function senderIdsQuery($query): SenderIdsQuery
    {
        if ($query instanceof SenderIdsQuery) {
            return $query;
        }

        if (is_array($query)) {
            return SenderIdsQuery::fromArray($query);
        }

        throw new RayoException('Query must be an instance of SenderIdsQuery or an associative array.');
    }

    /**
     * List one page of the messages your account has sent, with their delivery status (`GET /v1/messages`).
     *
     * To get the next page, call again with the same query and the response's next cursor:
     * `$query->withCursor($page->getNextCursor())`. iterateMessages() does this for you.
     *
     * @param MessagesQuery|array<string, mixed> $query MessagesQuery model or associative array with the optional
     *                                                  keys sort, limit, dateFrom, dateTo, status, mobileNumber,
     *                                                  clientRequestId, smsServerRequestId, smsRequestScheduleId,
     *                                                  returnMessageContent, cursor
     * @return MessagesResponse
     * @throws RayoException
     */
    public function listMessages($query = []): MessagesResponse
    {
        $data = $this->request('GET', 'messages', [
            'query' => self::messagesQuery($query)->toArray(),
        ]);

        return MessagesResponse::fromArray($data);
    }

    /**
     * Iterate over every message that matches the query, fetching the pages (`GET /v1/messages`)
     * one at a time as they are needed.
     *
     * @param MessagesQuery|array<string, mixed> $query MessagesQuery model or associative array; see listMessages()
     * @return Generator<int, Message, mixed, void>
     * @throws RayoException On an invalid query when called, and on a failed page request while iterating.
     */
    public function iterateMessages($query = []): Generator
    {
        // Validate now rather than when iteration starts.
        return $this->iterateMessagePages(self::messagesQuery($query));
    }

    /**
     * @return Generator<int, Message, mixed, void>
     * @throws RayoException
     */
    private function iterateMessagePages(MessagesQuery $pageQuery): Generator
    {
        do {
            $page = $this->listMessages($pageQuery);
            foreach ($page->getMessages() as $message) {
                yield $message;
            }

            $nextCursor = $page->getNextCursor();
            if ($nextCursor !== null) {
                $pageQuery = $pageQuery->withCursor($nextCursor);
            }
        } while ($nextCursor !== null);
    }

    /**
     * @param mixed $query
     * @throws RayoException
     */
    private static function messagesQuery($query): MessagesQuery
    {
        if ($query instanceof MessagesQuery) {
            return $query;
        }

        if (is_array($query)) {
            return MessagesQuery::fromArray($query);
        }

        throw new RayoException('Query must be an instance of MessagesQuery or an associative array.');
    }

    /**
     * Check the delivery status of an SMS request (`GET /v1/check_status`).
     *
     * Supply either `$smsServerRequestId` or `$clientRequestId`, but not both. The API itself accepts both and
     * then ignores `smsServerRequestId`; the SDK rejects the call instead, so it is clear which id is used.
     *
     * A `clientRequestId` doesn't have to be unique: if more than one SMS request was sent with it (e.g. a resend,
     * or each run of a recurring schedule), the result holds the messages of all of them, each with its own
     * `smsServerRequestId`.
     *
     * A 404 (`RayoException::getStatusCode()`) doesn't always mean the id is wrong. It also comes back while the
     * request is still being processed or is scheduled for later, which pass, and for good when the request
     * produced no messages (e.g. a duplicate of a message sent recently, or a group with no contacts).
     *
     * @param string|null $smsServerRequestId Server-generated request UUID returned when sending an SMS.
     * @param string|null $clientRequestId    Client-assigned request ID provided when sending an SMS.
     * @return SmsDeliveryStatusItem[]
     * @throws RayoException
     */
    public function checkStatus(?string $smsServerRequestId = null, ?string $clientRequestId = null): array
    {
        $hasServerId = $smsServerRequestId !== null && trim($smsServerRequestId) !== '';
        $hasClientId = $clientRequestId !== null && trim($clientRequestId) !== '';

        if (!$hasServerId && !$hasClientId) {
            throw new RayoException("Either 'smsServerRequestId' or 'clientRequestId' must be provided.");
        }

        if ($hasServerId && $hasClientId) {
            throw new RayoException("Provide either 'smsServerRequestId' or 'clientRequestId', not both.");
        }

        $query = $hasServerId
            ? ['smsServerRequestId' => trim((string) $smsServerRequestId)]
            : ['clientRequestId' => trim((string) $clientRequestId)];

        $data = $this->request('GET', 'check_status', [
            'query' => $query,
        ]);

        $items = [];
        foreach ($data as $row) {
            if (is_array($row)) {
                $items[] = SmsDeliveryStatusItem::fromArray($row);
            }
        }

        return $items;
    }

    /**
     * Check delivery status by server-generated request ID (`GET /v1/check_status?smsServerRequestId=...`).
     *
     * @return SmsDeliveryStatusItem[]
     * @throws RayoException
     */
    public function checkStatusByServerRequestId(string $smsServerRequestId): array
    {
        return $this->checkStatus($smsServerRequestId, null);
    }

    /**
     * Check delivery status by client-provided request ID (`GET /v1/check_status?clientRequestId=...`).
     *
     * Returns the messages of every SMS request sent with this `clientRequestId`, each with its own
     * `smsServerRequestId`.
     *
     * @return SmsDeliveryStatusItem[]
     * @throws RayoException
     */
    public function checkStatusByClientRequestId(string $clientRequestId): array
    {
        return $this->checkStatus(null, $clientRequestId);
    }

    /**
     * Delete a scheduled SMS request that has no delivery history
     * (`DELETE /v1/sms_request_schedules/{id}`).
     *
     * A RayoException with status `422` is final: the schedule is kept, for example because it has
     * delivery history, and sending the request again will not change that; disable it instead. One with a
     * `5XX` status is a temporary failure: the schedule is kept, and you can send the request again.
     *
     * @param string $scheduleId Identifier returned as `smsRequestScheduleId` when the SMS was scheduled.
     * @return DeleteScheduleResponse
     * @throws RayoException
     */
    public function deleteSchedule(string $scheduleId): DeleteScheduleResponse
    {
        $data = $this->request('DELETE', self::schedulePath($scheduleId));

        return DeleteScheduleResponse::fromArray($data);
    }

    /**
     * Alias for deleteSchedule() matching the OpenAPI operationId.
     *
     * @throws RayoException
     */
    public function deleteSmsRequestSchedule(string $scheduleId): DeleteScheduleResponse
    {
        return $this->deleteSchedule($scheduleId);
    }

    /**
     * Disable an active schedule so that no SMS is sent on its behalf until it is enabled again
     * (`PUT /v1/sms_request_schedules/{id}/disable`).
     *
     * A RayoException with status `422` is final, for example because the schedule is not `active`:
     * sending the request again will not change that. One with a `5XX` status is a temporary failure:
     * you can send the request again.
     *
     * @param string $scheduleId Identifier returned as `smsRequestScheduleId` when the SMS was scheduled.
     * @return ScheduleStateChangeResponse
     * @throws RayoException
     */
    public function disableSchedule(string $scheduleId): ScheduleStateChangeResponse
    {
        $data = $this->request('PUT', self::schedulePath($scheduleId) . '/disable');

        return ScheduleStateChangeResponse::fromArray($data);
    }

    /**
     * Alias for disableSchedule() matching the OpenAPI operationId.
     *
     * @throws RayoException
     */
    public function disableSmsRequestSchedule(string $scheduleId): ScheduleStateChangeResponse
    {
        return $this->disableSchedule($scheduleId);
    }

    /**
     * Enable a disabled schedule so that deliveries resume on its next scheduled time
     * (`PUT /v1/sms_request_schedules/{id}/enable`).
     *
     * A recurring schedule whose `endsAt` passed while it was disabled moves to state `expired`
     * instead of `active`; check ScheduleStateChangeResponse::getSmsRequestScheduleState().
     *
     * A RayoException with status `422` is final, for example because the schedule is not `disabled`, or
     * because its sender id is not active or not confirmed: the schedule is not enabled, and sending the
     * request again will not change that. One with a `5XX` status is a temporary failure: you can send the
     * request again.
     *
     * @param string $scheduleId Identifier returned as `smsRequestScheduleId` when the SMS was scheduled.
     * @return ScheduleStateChangeResponse
     * @throws RayoException
     */
    public function enableSchedule(string $scheduleId): ScheduleStateChangeResponse
    {
        $data = $this->request('PUT', self::schedulePath($scheduleId) . '/enable');

        return ScheduleStateChangeResponse::fromArray($data);
    }

    /**
     * Alias for enableSchedule() matching the OpenAPI operationId.
     *
     * @throws RayoException
     */
    public function enableSmsRequestSchedule(string $scheduleId): ScheduleStateChangeResponse
    {
        return $this->enableSchedule($scheduleId);
    }

    /**
     * @throws RayoException
     */
    private static function schedulePath(string $scheduleId): string
    {
        $trimmedId = trim($scheduleId);
        if ($trimmedId === '') {
            throw new RayoException('Schedule ID cannot be empty.');
        }

        return 'sms_request_schedules/' . rawurlencode($trimmedId);
    }

    /**
     * Normalize base URL so it always ends with `/v1/`.
     *
     * @throws RayoException
     */
    private static function normalizeBaseUrl(string $baseUrl): string
    {
        $parsed = parse_url($baseUrl);
        if ($parsed === false || empty($parsed['scheme']) || empty($parsed['host'])) {
            throw new RayoException("Invalid base URL provided. Expected a full URL such as 'https://<base-url>'.");
        }

        $scheme = strtolower($parsed['scheme']);
        if (!in_array($scheme, ['https', 'http'], true)) {
            throw new RayoException("Invalid base URL scheme. Only 'https' and 'http' are supported.");
        }

        $trimmed = rtrim($baseUrl, '/');
        if (!preg_match('#/' . preg_quote(self::API_VERSION_PREFIX, '#') . '$#i', $trimmed)) {
            $trimmed .= '/' . self::API_VERSION_PREFIX;
        }

        return $trimmed . '/';
    }

    /**
     * Internal HTTP request handler with structured error parsing.
     *
     * @param array<string, mixed> $options
     * @return array<mixed>
     * @throws RayoException
     */
    private function request(string $method, string $endpoint, array $options = []): array
    {
        $requestOptions = [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->apiKey,
                'Accept'        => 'application/json',
            ],
        ];

        if (isset($options['json'])) {
            $requestOptions['headers']['Content-Type'] = 'application/json';
            $requestOptions['json'] = $options['json'];
        }

        if (!empty($options['query']) && is_array($options['query'])) {
            $requestOptions['query'] = $options['query'];
        }

        try {
            $response = $this->httpClient->request($method, ltrim($endpoint, '/'), $requestOptions);
            $rawBody = (string) $response->getBody();

            if ($rawBody === '') {
                return [];
            }

            $decoded = json_decode($rawBody, true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
                throw new RayoException(
                    'Failed to parse API JSON response.',
                    $response->getStatusCode(),
                    null,
                    $response->getStatusCode(),
                    null,
                    $rawBody
                );
            }

            // Defensive: treat a 2XX body that carries only {"error": "..."} as a failure
            if (isset($decoded['error']) && is_string($decoded['error']) && $decoded['error'] !== '' && !isset($decoded['result'])) {
                throw new RayoException(
                    'API Request Failed: ' . $decoded['error'],
                    $response->getStatusCode(),
                    null,
                    $response->getStatusCode(),
                    $decoded,
                    $rawBody
                );
            }

            return $decoded;
        } catch (GuzzleException $e) {
            $response = $e instanceof RequestException ? $e->getResponse() : null;
            $statusCode = $response !== null ? $response->getStatusCode() : ($e->getCode() > 0 ? (int) $e->getCode() : null);
            $rawBody = $response !== null ? (string) $response->getBody() : null;
            $decodedError = null;

            if ($rawBody !== null && $rawBody !== '') {
                $parsed = json_decode($rawBody, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($parsed)) {
                    $decodedError = $parsed;
                }
            }

            $errorDetail = self::extractErrorMessage($decodedError, $rawBody, $statusCode, $e->getMessage());

            throw new RayoException(
                'API Request Failed: ' . $errorDetail,
                $statusCode ?? 0,
                $e,
                $statusCode,
                $decodedError,
                $rawBody
            );
        }
    }

    /**
     * @param array<string, mixed>|null $decodedError
     */
    private static function extractErrorMessage(
        ?array $decodedError,
        ?string $rawBody,
        ?int $statusCode,
        string $fallbackMessage
    ): string {
        if (is_array($decodedError)) {
            $parts = [];
            if (isset($decodedError['error']) && is_string($decodedError['error']) && $decodedError['error'] !== '') {
                $parts[] = $decodedError['error'];
            }
            if (
                isset($decodedError['result']['resultDescription'])
                && is_string($decodedError['result']['resultDescription'])
                && $decodedError['result']['resultDescription'] !== ''
            ) {
                $parts[] = $decodedError['result']['resultDescription'];
            }

            if ($parts !== []) {
                return implode(' - ', $parts);
            }
        }

        if ($rawBody !== null && trim($rawBody) !== '') {
            return trim($rawBody);
        }

        if ($statusCode === 401) {
            return 'Unauthorized (401): Invalid or inactive API key.';
        }

        if ($statusCode === 404) {
            return 'Not Found (404): The requested resource was not found.';
        }

        return $fallbackMessage;
    }
}

