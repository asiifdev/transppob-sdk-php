<?php

declare(strict_types=1);

namespace TransPPOB\Sdk\Tests;

use TransPPOB\Sdk\HttpTransport;

final class FakeTransport implements HttpTransport
{
    /** @var array{status:int, contentType:string, body:string, headers:array<string,string>} */
    private array $response;

    public string $lastMethod = '';
    public string $lastUrl = '';
    /** @var array<string,string> */
    public array $lastHeaders = [];
    public ?string $lastBody = null;
    public int $calls = 0;

    public function __construct(int $status, mixed $body, string $contentType = 'application/json', array $headers = [])
    {
        $encoded = $body === null ? '' : (is_string($body) ? $body : json_encode($body, JSON_THROW_ON_ERROR));
        $this->response = ['status' => $status, 'contentType' => $contentType, 'body' => $encoded, 'headers' => $headers];
    }

    public function send(string $method, string $url, array $headers, ?string $body, int $timeoutMs): array
    {
        $this->calls++;
        $this->lastMethod = $method;
        $this->lastUrl = $url;
        $this->lastHeaders = $headers;
        $this->lastBody = $body;
        return $this->response;
    }
}
