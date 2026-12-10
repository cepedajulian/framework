<?php

declare(strict_types=1);

namespace Dasintranet\Framework;

use JsonException;
use RuntimeException;

/** Internal cURL adapter shared by Api and ApiFree. */
final class HttpClient
{
    /**
     * @param list<string> $headers
     * @param list<string> $sessionHosts Additional, explicitly trusted session destinations.
     * @param 'legacy'|'json'|'form' $bodyEncoding
     * @return array{status:int,response:mixed,rawBody:string,headers:array<string,list<string>>,sessionForwarded:bool}
     */
    public static function request(
        string $url,
        string $method,
        mixed $body,
        array $headers,
        bool $shareSession = false,
        array $sessionHosts = [],
        string $bodyEncoding = 'legacy',
        array $settings = []
    ): array {
        $settings += ['connectTimeout' => 5, 'timeout' => 30, 'responseMode' => 'auto', 'caFile' => null, 'maxResponseBytes' => null];
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = self::normalizeHost((string) parse_url($url, PHP_URL_HOST));
        if (!in_array($scheme, ['http', 'https'], true) || $host === '' || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PASS) !== null || preg_match('/[\x00-\x20\x7f]/', $url)) {
            throw new RuntimeException('Only absolute HTTP(S) URLs are supported.');
        }

        if (!function_exists('curl_init') && !function_exists(__NAMESPACE__ . '\\curl_init')) {
            throw new RuntimeException('The PHP cURL extension is required.');
        }

        if (!in_array($bodyEncoding, ['legacy', 'json', 'form'], true)) {
            throw new RuntimeException('Invalid request body encoding.');
        }

        $method = strtoupper($method);
        if (!preg_match('/^[A-Z][A-Z0-9!#$%&*+.^_`|~-]*$/D', $method)) {
            throw new RuntimeException('Invalid HTTP method.');
        }
        if (!in_array($settings['responseMode'], ['auto', 'json', 'raw'], true) || !is_int($settings['connectTimeout']) || $settings['connectTimeout'] < 1 || !is_int($settings['timeout']) || $settings['timeout'] < 1 || ($settings['maxResponseBytes'] !== null && (!is_int($settings['maxResponseBytes']) || $settings['maxResponseBytes'] < 1))) {
            throw new RuntimeException('Invalid HTTP client settings.');
        }
        foreach ($headers as $header) {
            if (!is_string($header) || !preg_match('/^[A-Za-z0-9!#$%&*+.^_`|~-]+:[^\x00-\x1f\x7f]*$/D', $header)) {
                throw new RuntimeException('Invalid HTTP header.');
            }
            if ($scheme !== 'https' && preg_match('/^(Authorization|Proxy-Authorization|Cookie|X-API-Key):/i', $header)) {
                throw new RuntimeException('HTTPS is required for credentials.');
            }
        }
        $start = hrtime(true);
        $curl = curl_init($url);
        if ($curl === false) {
            throw new RuntimeException('Unable to initialize cURL.');
        }

        $sessionWasClosed = false;
        $sessionForwarded = false;
        /** @var array<string,list<string>> $receivedHeaders */
        $receivedHeaders = [];

        try {
            // Capture only the headers for the last HTTP response (not 100 Continue, etc.).
            $headerCallback = static function ($handle, string $line) use (&$receivedHeaders): int {
                $trimmed = trim($line);
                if (preg_match('~^HTTP/\S+\s+[0-9]{3}\b~i', $trimmed)) {
                    $receivedHeaders = [];
                } elseif (str_contains($trimmed, ':')) {
                    [$name, $value] = explode(':', $trimmed, 2);
                    $name = strtolower(trim($name));
                    if ($name !== '') {
                        $receivedHeaders[$name][] = trim($value);
                    }
                }
                return strlen($line);
            };

            $options = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_HEADERFUNCTION => $headerCallback,
                CURLOPT_CONNECTTIMEOUT => $settings['connectTimeout'],
                CURLOPT_TIMEOUT => $settings['timeout'],
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CUSTOMREQUEST => $method,
            ];

            if ($settings['caFile'] !== null) {
                if (!is_readable($settings['caFile'])) { throw new RuntimeException('CA file is not readable.'); }
                $options[CURLOPT_CAINFO] = $settings['caFile'];
            }
            if ($method === 'HEAD') { $options[CURLOPT_NOBODY] = true; }
            $limitedBody = '';
            $limitExceeded = false;
            if ($settings['maxResponseBytes'] !== null) {
                $options[CURLOPT_WRITEFUNCTION] = static function ($handle, string $chunk) use (&$limitedBody, &$limitExceeded, $settings): int {
                    if (strlen($limitedBody) + strlen($chunk) > $settings['maxResponseBytes']) {
                        $limitExceeded = true;
                        return 0;
                    }
                    $limitedBody .= $chunk;
                    return strlen($chunk);
                };
            }
            if ($method !== 'GET' && $method !== 'HEAD') {
                // Preserve the old API: a string is sent exactly as provided.
                // In legacy mode, an array is passed unchanged to cURL, as before.
                if ($bodyEncoding === 'json' && (is_array($body) || is_object($body))) {
                    try {
                        $body = json_encode($body, JSON_THROW_ON_ERROR);
                    } catch (JsonException $e) {
                        throw new RuntimeException('Cannot encode JSON request body.', 0, $e);
                    }
                } elseif ($bodyEncoding === 'form' && is_array($body)) {
                    $body = http_build_query($body, '', '&', PHP_QUERY_RFC3986);
                    // Replace the misleading application/json header with a form content type.
                    $options[CURLOPT_HTTPHEADER] = array_values(array_filter(
                        $headers,
                        static fn (string $header): bool => !str_starts_with(strtolower($header), 'content-type:')
                    ));
                    $options[CURLOPT_HTTPHEADER][] = 'Content-Type: application/x-www-form-urlencoded';
                }

                if ($bodyEncoding === 'legacy' && is_array($body)) {
                    // cURL supplies the multipart boundary.
                    $options[CURLOPT_HTTPHEADER] = array_values(array_filter($headers, static fn (string $h): bool => !str_starts_with(strtolower($h), 'content-type:')));
                }
                if ($method === 'POST' || ($body !== null && $body !== '')) {
                    $options[CURLOPT_POSTFIELDS] = $body ?? '';
                }
            }

            // Authentication is restricted to a trusted destination and HTTPS.
            // Never forward a session cookie to an arbitrary external API, even
            // when ApiFree has automatic same-server forwarding enabled.
            if ($shareSession && $scheme === 'https' && session_status() === PHP_SESSION_ACTIVE) {
                $currentHost = self::normalizeHost((string) ($_SERVER['SERVER_NAME'] ?? ''));
                $port = (int) (parse_url($url, PHP_URL_PORT) ?? 443);
                $currentPort = (int) ($_SERVER['SERVER_PORT'] ?? 443);
                $allowed = $currentHost !== '' && $host === $currentHost && $port === $currentPort;
                foreach ($sessionHosts as $trustedHost) {
                    $trusted = str_contains($trustedHost, '://') ? $trustedHost : 'https://' . $trustedHost;
                    if (strtolower((string) parse_url($trusted, PHP_URL_SCHEME)) === 'https' && $host === self::normalizeHost((string) parse_url($trusted, PHP_URL_HOST)) && $port === (int) (parse_url($trusted, PHP_URL_PORT) ?? 443)) {
                        $allowed = true;
                        break;
                    }
                }

                if ($allowed) {
                    $sessionId = session_id();
                    $cookieName = session_name();
                    if ($sessionId !== '' && $cookieName !== '') {
                        $options[CURLOPT_COOKIE] = rawurlencode($cookieName) . '=' . rawurlencode($sessionId);
                        // Unlock the file/DB session so the internal API can read it.
                        if (!session_write_close()) { throw new RuntimeException('Unable to close PHP session.'); }
                        $sessionWasClosed = true;
                        $sessionForwarded = true;
                    }
                }
            }

            if (!curl_setopt_array($curl, $options)) {
                throw new RuntimeException('Could not configure cURL.');
            }
            $raw = curl_exec($curl);
            if ($limitExceeded) { throw new RuntimeException('HTTP response size limit exceeded.'); }
            if ($raw === false) {
                throw new RuntimeException('HTTP request failed: ' . curl_error($curl));
            }

            if ($settings['maxResponseBytes'] !== null) { $raw = $limitedBody; }
            $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $decoded = json_decode($raw);
            // Legacy behavior: decode JSON objects/arrays; keep primitives as text.
            $response = json_last_error() === JSON_ERROR_NONE && (is_array($decoded) || is_object($decoded))
                ? $decoded
                : $raw;

            if ($settings['responseMode'] === 'raw') { $response = $raw; }
            if ($settings['responseMode'] === 'json') { $response = json_decode($raw, false, 512, JSON_THROW_ON_ERROR); }
            return [
                'duration' => (hrtime(true) - $start) / 1e9,
                'status' => $status,
                'response' => $response,
                'rawBody' => $raw,
                'headers' => $receivedHeaders,
                'sessionForwarded' => $sessionForwarded,
            ];
        } finally {
            // CurlHandle is released automatically (curl_close is deprecated in PHP 8.5).
            unset($curl);
            if ($sessionWasClosed && session_status() === PHP_SESSION_NONE && !session_start()) {
                throw new RuntimeException('Unable to reopen the PHP session after the API request.');
            }
        }
    }

    /** Merge default and application headers without duplicate field names. */
    public static function headers(array $defaults, array $custom): array
    {
        $headers = [];
        foreach (array_merge($defaults, $custom) as $header) {
            if (!is_string($header) || !str_contains($header, ':')) { throw new RuntimeException('Invalid HTTP header.'); }
            $headers[strtolower(explode(':', $header, 2)[0])] = $header;
        }
        return array_values($headers);
    }

    public static function origin(string $url): string
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        return $scheme . '://' . self::normalizeHost((string) parse_url($url, PHP_URL_HOST)) . ':' . (parse_url($url, PHP_URL_PORT) ?? ($scheme === 'https' ? 443 : 80));
    }

    private static function normalizeHost(string $host): string
    {
        return strtolower(rtrim(trim($host), '.'));
    }
}
