<?php

declare(strict_types=1);

namespace TransPPOB\Sdk;

/** Verifikasi tanda tangan webhook TransPPOB (lihat bagian "Webhook" di openapi.yaml). */
final class Webhook
{
    private function __construct()
    {
    }

    /**
     * $header = isi header `X-PPOB-Signature`, format `t=<unix>,v1=<hex>[,v1=<hex lain>]`
     *           (lebih dari satu v1 muncul saat secret sedang dirotasi; cocok dengan salah satu sudah cukup).
     * $rawBody = isi mentah permintaan SEBELUM di-parse — bukan hasil decode+encode ulang.
     * $secret = secret webhook endpoint Anda (ditampilkan sekali saat POST /webhook-endpoints).
     * $toleranceSeconds = batas selisih waktu wajar (baku 300 dtk / 5 menit, sesuai dokumentasi API).
     */
    public static function verifySignature(string $header, string $rawBody, string $secret, int $toleranceSeconds = 300): bool
    {
        $t = null;
        $v1s = [];
        foreach (explode(',', $header) as $piece) {
            $eq = strpos($piece, '=');
            if ($eq === false) {
                continue;
            }
            $key = trim(substr($piece, 0, $eq));
            $value = trim(substr($piece, $eq + 1));
            if ($key === 'v1') {
                $v1s[] = $value;
            } elseif ($key === 't') {
                $t = $value;
            }
        }
        if ($t === null || count($v1s) === 0 || !ctype_digit($t)) {
            return false;
        }
        if (abs(time() - (int) $t) > $toleranceSeconds) {
            return false;
        }

        $expected = hash_hmac('sha256', "$t.$rawBody", $secret);
        foreach ($v1s as $candidate) {
            if (strlen($candidate) === strlen($expected) && hash_equals($expected, $candidate)) {
                return true;
            }
        }
        return false;
    }
}
