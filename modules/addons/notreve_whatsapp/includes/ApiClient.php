<?php

namespace NotreveWhatsapp;

/**
 * Centralized HTTP client for the Notreve WhatsApp API.
 *
 * All cURL calls must go through this class. No other file should use cURL directly.
 * Authentication uses the `token` header. The token identifies the user/instance —
 * no instance ID needs to be appended to request URLs.
 *
 * Endpoint reference: consult the API docs URL configured in plugin settings.
 */
class ApiClient
{
    private const ENDPOINT_SEND_TEXT     = '/chat/send/text';
    private const ENDPOINT_SEND_DOCUMENT = '/chat/send/document';
    private const ENDPOINT_SEND_IMAGE    = '/chat/send/image';
    private const ENDPOINT_STATUS        = '/session/status';
    private const ENDPOINT_HEALTH        = '/health';
    private const ENDPOINT_USER_CHECK    = '/user/check';

    private string $baseUrl;
    private string $token;
    private int    $timeout;

    /**
     * @param string $baseUrl    Base URL of the Notreve WhatsApp API instance (e.g. https://api.example.com)
     * @param string $token      User token for authentication (sent as `token` header)
     * @param string $instanceId Unused — token already identifies the instance in this API
     * @param int    $timeout    cURL timeout in seconds
     */
    public function __construct(string $baseUrl, string $token, string $instanceId = '', int $timeout = 15)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->token   = $token;
        $this->timeout = $timeout;
    }

    /**
     * Send a plain text message.
     *
     * @param string $phone   Phone number with country code, no + (e.g. 5511999999999)
     * @param string $message Text body
     */
    public function sendText(string $phone, string $message, array $options = []): array
    {
        $payload = [
            'Phone' => $phone,
            'Body'  => $message,
        ];

        return $this->request('POST', self::ENDPOINT_SEND_TEXT, $payload);
    }

    /**
     * Send a document/PDF from a local file path.
     * File is base64-encoded and sent as application/octet-stream data URI.
     *
     * @param string $filePath Local path to the file
     * @param string $caption  Unused by this endpoint (kept for interface compatibility)
     */
    public function sendDocument(string $phone, string $filePath, string $caption = '', array $options = []): array
    {
        if (!file_exists($filePath)) {
            return $this->errorResponse('Document file not found: ' . $filePath);
        }

        $fileData = file_get_contents($filePath);
        if ($fileData === false) {
            return $this->errorResponse('Failed to read document file: ' . $filePath);
        }

        $payload = [
            'Phone'    => $phone,
            'Document' => 'data:application/octet-stream;base64,' . base64_encode($fileData),
            'FileName' => basename($filePath),
        ];

        if ($caption !== '') {
            $payload['Caption'] = $caption;
        }

        return $this->request('POST', self::ENDPOINT_SEND_DOCUMENT, $payload);
    }

    /**
     * Send an image from a local file path (PNG or JPEG).
     * File is base64-encoded and sent with detected MIME type.
     *
     * @param string $filePath Local path to the image file
     * @param string $caption  Optional caption shown below the image
     */
    public function sendImage(string $phone, string $filePath, string $caption = '', array $options = []): array
    {
        if (!file_exists($filePath)) {
            return $this->errorResponse('Image file not found: ' . $filePath);
        }

        $fileData = file_get_contents($filePath);
        if ($fileData === false) {
            return $this->errorResponse('Failed to read image file: ' . $filePath);
        }

        $mimeType = (function_exists('mime_content_type') ? mime_content_type($filePath) : null) ?: 'image/jpeg';

        $payload = [
            'Phone'   => $phone,
            'Image'   => 'data:' . $mimeType . ';base64,' . base64_encode($fileData),
            'Caption' => $caption,
        ];

        return $this->request('POST', self::ENDPOINT_SEND_IMAGE, $payload);
    }

    /**
     * Generic send — routes to sendText, sendDocument, or sendImage based on options['message_type'].
     */
    public function sendMessage(string $phone, string $message, array $options = []): array
    {
        $type = $options['message_type'] ?? 'text';

        if ($type === 'document' && !empty($options['file'])) {
            return $this->sendDocument($phone, $options['file'], $message, $options);
        }

        if ($type === 'image' && !empty($options['file'])) {
            return $this->sendImage($phone, $options['file'], $message, $options);
        }

        return $this->sendText($phone, $message, $options);
    }



    /**
     * Checks which phone numbers exist on WhatsApp.
     *
     * API reference: POST /user/check with payload {"Phone": ["5511999999999"]}
     * Response usually contains data.Users[] with IsInWhatsapp, JID, Query and VerifiedName.
     *
     * @param string[] $phones Phone numbers with country code, no +
     */
    public function checkUsers(array $phones): array
    {
        $phones = array_values(array_unique(array_filter(array_map(function ($phone) {
            return preg_replace('/\D+/', '', (string) $phone);
        }, $phones))));

        if (empty($phones)) {
            return $this->errorResponse('No phones supplied for WhatsApp check.');
        }

        return $this->request('POST', self::ENDPOINT_USER_CHECK, ['Phone' => $phones]);
    }

    /**
     * Check session status (Connected + LoggedIn).
     * Response data: {"Connected": bool, "LoggedIn": bool}
     */
    public function testConnection(): array
    {
        return $this->request('GET', self::ENDPOINT_STATUS);
    }

    /**
     * Health check for the API server.
     * This endpoint does not require authentication.
     */
    public function healthCheck(): array
    {
        return $this->request('GET', self::ENDPOINT_HEALTH, [], [], false);
    }

    /**
     * Low-level HTTP request via cURL.
     *
     * @param string $method       GET|POST
     * @param string $endpoint     Path appended to baseUrl (e.g. /chat/send/text)
     * @param array  $payload      Body for POST requests
     * @param array  $extraHeaders Additional headers
     * @param bool   $auth         Whether to include the token authentication header
     */
    public function request(string $method, string $endpoint, array $payload = [], array $extraHeaders = [], bool $auth = true): array
    {
        if (!function_exists('curl_init')) {
            return $this->errorResponse('cURL extension is not available.');
        }

        $url = $this->baseUrl . $endpoint;

        $headers = ['Content-Type: application/json'];

        if ($auth && $this->token !== '') {
            $headers[] = 'token: ' . $this->token;
        }

        $headers = array_merge($headers, $extraHeaders);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeout);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        if (strtoupper($method) === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        }

        $responseBody = curl_exec($ch);
        $httpCode     = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError    = curl_error($ch);
        curl_close($ch);

        if ($responseBody === false || $curlError !== '') {
            return $this->errorResponse('cURL error: ' . $curlError, $httpCode);
        }

        $decoded = @json_decode($responseBody, true) ?? [];

        // Prefer the API's own `success` field; fall back to HTTP 2xx
        $success = isset($decoded['success']) ? (bool) $decoded['success'] : ($httpCode >= 200 && $httpCode < 300);

        $errorMessage = null;
        if (!$success) {
            $errorMessage = $decoded['error']
                ?? $decoded['message']
                ?? (is_string($decoded['data'] ?? null) ? $decoded['data'] : null)
                ?? 'HTTP ' . $httpCode;
        }

        // Extract message ID — try common field names used by WhatsApp API providers
        $data      = is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
        $messageId = $decoded['id']
            ?? $decoded['Id']
            ?? $decoded['messageId']
            ?? $decoded['MessageId']
            ?? $decoded['message_id']
            ?? $decoded['msgId']
            ?? $data['id']
            ?? $data['Id']
            ?? $data['messageId']
            ?? $data['MessageId']
            ?? $data['message_id']
            ?? $data['msgId']
            ?? null;

        return [
            'success'       => $success,
            'http_code'     => $httpCode,
            'response_body' => $responseBody,
            'error_message' => $errorMessage,
            'message_id'    => $messageId !== null ? (string) $messageId : null,
            'raw'           => $decoded,
        ];
    }

    private function errorResponse(string $message, int $httpCode = 0): array
    {
        return [
            'success'       => false,
            'http_code'     => $httpCode,
            'response_body' => '',
            'error_message' => $message,
            'message_id'    => null,
            'raw'           => [],
        ];
    }
}
