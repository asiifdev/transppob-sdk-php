<?php

declare(strict_types=1);

namespace TransPPOB\Sdk;

/** Transport HTTP baku memakai ext-curl (satu-satunya dependensi non-inti; selalu tersedia di PHP umum). */
final class CurlTransport implements HttpTransport
{
    public function send(string $method, string $url, array $headers, ?string $body, int $timeoutMs): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new NetworkException('gagal menginisialisasi curl');
        }

        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = "$name: $value";
        }

        $responseHeaders = [];
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT_MS => $timeoutMs,
            CURLOPT_HEADERFUNCTION => function ($curl, $line) use (&$responseHeaders) {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return strlen($line);
            },
        ]);

        $responseBody = curl_exec($ch);
        if ($responseBody === false) {
            throw new NetworkException(
                'permintaan HTTP gagal, hasilnya belum diketahui: ' . curl_error($ch),
                curl_errno($ch) === CURLE_OPERATION_TIMEDOUT,
            );
        }
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        return [
            'status' => $status,
            'contentType' => $responseHeaders['content-type'] ?? '',
            'body' => (string) $responseBody,
            'headers' => $responseHeaders,
        ];
    }
}
