# transppob/sdk (PHP)

SDK PHP resmi untuk TransPPOB API (lihat `openapi/openapi.yaml` — kontrak ini adalah sumber kebenaran; SDK diturunkan darinya).

Mencakup seluruh permukaan kontrak publik: katalog, cek tagihan (quotes/validations), pesanan (`/orders`, cara
yang disarankan untuk mulai), transaksi lanjutan, saldo, laporan, top-up, dan manajemen webhook endpoint +
verifikasi tanda tangan. Satu dependensi non-inti: `ext-curl` (hampir selalu tersedia).

Belum dipublikasikan ke Packagist (keputusan rilis menunggu owner).

## Pasang (lokal)

```
composer require transppob/sdk:@dev --repository.transppob='{"type":"path","url":"../path/ke/sdk/php"}'
```

## Pakai

```php
use TransPPOB\Sdk\Client;
use TransPPOB\Sdk\ApiException;
use TransPPOB\Sdk\Webhook;

$client = new Client($_ENV['TRANSPPOB_API_KEY']);

try {
    $order = $client->createOrder([
        'reference' => 'order-saya-001', // ID milik Anda sendiri — aman dipanggil ulang dengan isi sama
        'product_code' => 'telkomsel-pulsa-5000',
        'customer_inputs' => ['customer_no' => '081234567890'],
    ]);
} catch (ApiException $e) {
    // cabangkan pada $e->errorCode (mis. "insufficient_balance", "price_changed"), bukan $e->getMessage()
}

// Webhook (contoh): $rawBody HARUS isi mentah permintaan, sebelum json_decode.
$ok = Webhook::verifySignature($_SERVER['HTTP_X_PPOB_SIGNATURE'], file_get_contents('php://input'), $webhookSecret);
if (!$ok) {
    http_response_code(401);
    exit;
}
```

## Kembangkan

```
composer install
composer test   # PHPUnit
```
