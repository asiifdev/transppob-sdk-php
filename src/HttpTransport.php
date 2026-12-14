<?php

declare(strict_types=1);

namespace TransPPOB\Sdk;

/** Abstraksi transport HTTP supaya Client bisa diuji tanpa jaringan nyata (lihat CurlTransport). */
interface HttpTransport
{
    /**
     * @param array<string,string> $headers
     * @return array{status:int, contentType:string, body:string}
     */
    public function send(string $method, string $url, array $headers, ?string $body, int $timeoutMs): array;
}
