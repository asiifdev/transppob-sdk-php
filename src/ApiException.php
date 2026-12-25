<?php

declare(strict_types=1);

namespace TransPPOB\Sdk;

use RuntimeException;

/**
 * Galat dari API TransPPOB (HTTP non-2xx dengan badan berbentuk {"error":{"code":...}}).
 * `code` adalah string stabil dari kontrak (mis. "insufficient_balance", "price_changed") — pakai itu untuk
 * percabangan logika, jangan mengandalkan isi getMessage() (bahasa manusia, bisa berubah).
 */
final class ApiException extends RuntimeException
{
    public readonly int $status;
    /** Kode galat stabil dari kontrak (mis. "insufficient_balance"). Bukan Exception::$code (itu tetap int baku 0). */
    public readonly string $errorCode;
    public readonly string $requestId;
    public readonly array $details;
    public readonly ?string $docUrl;
    /** Jeda yang diminta server (header Retry-After), dalam detik. Ada pada 429 dan sebagian 503. */
    public readonly ?int $retryAfterSeconds;

    /** @param array{error: array{code:string,message:string,request_id:string,details?:array,doc_url?:string}} $body */
    public function __construct(int $status, array $body, ?int $retryAfterSeconds = null)
    {
        parent::__construct($body['error']['message']);
        $this->status = $status;
        $this->errorCode = $body['error']['code'];
        $this->requestId = $body['error']['request_id'];
        $this->details = $body['error']['details'] ?? [];
        $this->docUrl = $body['error']['doc_url'] ?? null;
        $this->retryAfterSeconds = $retryAfterSeconds;
    }
}
