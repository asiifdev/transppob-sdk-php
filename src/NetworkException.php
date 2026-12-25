<?php

declare(strict_types=1);

namespace TransPPOB\Sdk;

use RuntimeException;
use Throwable;

/**
 * Jawaban tidak sampai: DNS, sambungan putus, atau batas waktu. HASILNYA BELUM DIKETAHUI, permintaan bisa saja sudah
 * diproses. Ulangi dengan isi dan `reference` / idempotency key yang sama; jangan membuat yang baru.
 */
final class NetworkException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $timedOut = false, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
