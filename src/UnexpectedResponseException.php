<?php

declare(strict_types=1);

namespace TransPPOB\Sdk;

use RuntimeException;

/** Dilempar saat respons tidak bisa diuraikan sebagai JSON {"error":...} yang valid (bukan galat API biasa). */
final class UnexpectedResponseException extends RuntimeException
{
    public readonly int $status;
    public readonly string $bodyText;

    public function __construct(int $status, string $bodyText)
    {
        parent::__construct("respons tak terduga (HTTP $status), bukan badan galat API yang dikenal");
        $this->status = $status;
        $this->bodyText = $bodyText;
    }
}
