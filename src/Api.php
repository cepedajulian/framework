<?php

declare(strict_types=1);

namespace Dasintranet\Framework;

use InvalidArgumentException;

class Api
{
    public string $method = 'GET';
    public ?string $url = null;
    public mixed $body = '';
    public string $token = '';
    public int $status = 0;
    public mixed $response = null;
    public string $rawBody = '';
    public array $responseHeaders = [];
    public array $headers = [];
    public string $bodyEncoding = 'json';
    public string $responseMode = 'auto';
    public int $connectTimeout = 5;
    public int $timeout = 30;
    public ?string $caFile = null;
    public ?int $maxResponseBytes = null;
    public float $duration = 0.0;
    private ?string $credentialOrigin = null;
    private string $lastToken = '';

    public function __construct($url = null, $method = null, $body = null, $token = null)
    {
        if ($url !== null) { $this->exec($url, $method, $body, $token); }
        else {
            $this->method = strtoupper((string) ($method ?? 'GET'));
            $this->body = $body ?? '';
            $this->token = (string) ($token ?? '');
        }
    }

    public function getAccess(string $url, string $client_id, string $client_secret): mixed
    {
        $this->reset();
        if (strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https') {
            throw new InvalidArgumentException('HTTPS is required when sending Basic authentication credentials.');
        }
        return $this->perform($url, 'GET', null, ['Authorization: Basic ' . base64_encode($client_id . ':' . $client_secret), 'Accept: application/json']);
    }

    public function exec($url = null, $method = null, $body = null, $token = null): mixed
    {
        $this->reset();
        if ($url !== null) { $this->url = (string) $url; }
        if ($method !== null) { $this->method = strtoupper((string) $method); }
        if (func_num_args() >= 3) { $this->body = $body; }
        if ($token !== null) { $this->token = (string) $token; }
        if ($this->url === null) { throw new InvalidArgumentException('An API URL is required.'); }
        $origin = HttpClient::origin($this->url);
        if ($this->token !== '' && $this->credentialOrigin !== null && $this->credentialOrigin !== $origin && $token === null && $this->token === $this->lastToken) {
            throw new InvalidArgumentException('Explicitly set a token for the new API origin.');
        }
        if ($this->token !== '' && (!preg_match('/^[A-Za-z0-9._~+\/-]+=*$/D', $this->token) || strtolower((string) parse_url($this->url, PHP_URL_SCHEME)) !== 'https')) {
            throw new InvalidArgumentException('Bearer tokens require HTTPS and a valid token.');
        }
        $headers = HttpClient::headers(['Accept: application/json', 'Content-Type: application/json'], $this->headers);
        foreach ($this->headers as $header) {
            if (preg_match('/^(Authorization|Cookie|Proxy-Authorization|X-API-Key):/i', $header)) {
                throw new InvalidArgumentException('Use the explicit token parameter or a dedicated client for credentials.');
            }
        }
        if ($this->token !== '') { $headers[] = 'Authorization: Bearer ' . $this->token; }
        $this->credentialOrigin = $origin;
        $this->lastToken = $this->token;
        return $this->perform($this->url, $this->method, $this->body, $headers);
    }

    private function reset(): void
    {
        $this->status = 0;
        $this->response = null;
        $this->rawBody = '';
        $this->responseHeaders = [];
        $this->duration = 0.0;
    }

    private function perform(string $url, string $method, mixed $body, array $headers): mixed
    {
        $result = HttpClient::request($url, $method, $body, $headers, false, [], $this->bodyEncoding,
            ['connectTimeout' => $this->connectTimeout, 'timeout' => $this->timeout, 'responseMode' => $this->responseMode, 'caFile' => $this->caFile, 'maxResponseBytes' => $this->maxResponseBytes]);
        $this->status = $result['status'];
        $this->response = $result['response'];
        $this->rawBody = $result['rawBody'];
        $this->responseHeaders = $result['headers'];
        $this->duration = $result['duration'];
        return $this->response;
    }
}
