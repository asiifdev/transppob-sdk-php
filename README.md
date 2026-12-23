<p align="center">
  <img src="https://transppob.asia/brand/transppob-wordmark.svg" alt="TransPPOB" height="40">
</p>

<p align="center">
  <a href="https://transppob.asia">Website</a> ·
  <a href="https://docs.transppob.asia">Dokumentasi API</a> ·
  <a href="https://packagist.org/packages/transppob/sdk">Packagist</a>
</p>

# transppob/sdk (PHP)

**TransPPOB** adalah platform API PPOB (Payment Point Online Bank) multi-tenant: satu API yang konsisten, aman
standar perbankan, dan terdokumentasi untuk pulsa, paket data, listrik PLN, e-wallet, voucher game, dan
tagihan lainnya — dipakai merchant untuk membangun produk top-up/pembayaran mereka sendiri di atasnya.
Dokumentasi API lengkap di https://docs.transppob.asia (spesifikasi mentah: https://api.transppob.asia/openapi.yaml)
— itulah sumber kebenaran; SDK ini diturunkan darinya. Pendaftaran Sandbox instan & pengajuan KYC Produksi tersedia mandiri melalui https://app.transppob.asia/daftar/.

Ini adalah SDK PHP resmi untuk API tersebut. Mencakup seluruh permukaan kontrak publik: katalog, cek tagihan
(quotes/validations), pesanan (`/orders`, cara yang disarankan untuk mulai), transaksi lanjutan, saldo,
laporan, top-up, dan manajemen webhook endpoint + verifikasi tanda tangan. Satu dependensi non-inti:
`ext-curl` (hampir selalu tersedia).

## Pasang

```
composer require transppob/sdk
```

## Pakai

> **Catatan bentuk respons:** setiap method mengembalikan larik asosiatif PHP hasil `json_decode($body, true)` —
> persis badan JSON yang dibalas API (lihat kontrak di https://docs.transppob.asia), dengan isi sebenarnya
> ada di elemen `['data']`-nya — jadi selalu ambil lewat `['data']`. Perkecualian:
> `getCatalogRoot`/`getCatalogTree` (304 → `null`), `deleteWebhookEndpoint` (204 → `void`), dan `report*`
> (bisa berupa string CSV mentah, lihat §5).

### 1. Inisialisasi client

```php
use TransPPOB\Sdk\Client;

$client = new Client($_ENV['TRANSPPOB_API_KEY']);
// opsional: Client($apiKey, $baseUrl, $transport, $timeoutMs)
```

`$apiKey` wajib diisi (lempar `InvalidArgumentException` kalau kosong). Jangan commit API key ke git.

### 2. Lihat katalog produk

```php
$tree = $client->getCatalogTree(); // ['data' => [...pohon 5 level...], 'meta' => [...]]
$hasil = $client->searchProducts('telkomsel pulsa'); // ['data' => [...Product...], 'meta' => [...]]
$produk = $client->getProduct('telkomsel-pulsa-5000')['data'];
```

`getCatalogRoot`/`getCatalogTree` mendukung caching HTTP lewat argumen kedua `$ifNoneMatch` (ETag dari
panggilan sebelumnya) — kalau katalog belum berubah, server balas 304 dan method mengembalikan `null`
(bukan error). Alternatif lebih sederhana untuk mendeteksi perubahan: `listCatalogChanges($sejakVersi)`
dengan `$sejakVersi` dari `meta.catalog_version` pada respons `getCatalogTree`.

### 3. Buat transaksi — cara termudah: `createOrder()`

Ini jalur yang disarankan untuk kebanyakan kasus (satu panggilan, markup & harga sudah final di respons):

```php
use TransPPOB\Sdk\ApiException;
use TransPPOB\Sdk\UnexpectedResponseException;

try {
    $order = $client->createOrder([
        'reference' => 'order-saya-001', // ID milik Anda sendiri, unik per percobaan transaksi baru
        'product_code' => 'telkomsel-pulsa-5000',
        'customer_inputs' => ['customer_no' => '081234567890'],
    ])['data'];
    // $order['status']: "pending" | "need_action" | "success" | "failed"

    // Reference yang SAMA + payload yang SAMA → aman dipanggil ulang (retry aman, tidak beli ganda).
    // Reference yang SAMA + payload BEDA → server menolak (bukan membuat transaksi baru diam-diam).

    // Cek status kapan saja (mis. polling setelah status "pending"):
    $terbaru = $client->getOrder($order['id'])['data'];

    // Sebagian produk pascabayar butuh konfirmasi eksplisit setelah tagihan tampil ke user:
    if ($terbaru['status'] === 'need_action' && ($terbaru['action']['type'] ?? null) === 'confirm_payment') {
        // tampilkan $terbaru['action']['customer_name'] dan $terbaru['action']['amount'] ke user dulu...
        $client->confirmOrder($order['id']); // ...baru konfirmasi setelah user setuju
    }
} catch (ApiException $e) {
    // SELALU cabangkan pada $e->errorCode (stabil, mis. "insufficient_balance", "price_changed"),
    // JANGAN pada $e->getMessage() (teks untuk manusia, bisa berubah tanpa pemberitahuan).
    error_log("{$e->status} {$e->errorCode} {$e->requestId}"); // sertakan requestId saat lapor ke support
} catch (UnexpectedResponseException $e) {
    // Respons bukan JSON yang diharapkan — anggap gagal/pending, cek ulang via getOrder(...).
}
```

### 4. Jalur lanjutan: quote → validasi → transaksi

```php
$idemKey = bin2hex(random_bytes(16)); // wajib untuk createQuote
$quote = $client->createQuote([
    'product_code' => 'telkomsel-pulsa-5000',
    'customer_inputs' => ['customer_no' => '081234567890'],
], $idemKey)['data'];
// tampilkan "Rp{$quote['total_price']['amount']}" ke user, berlaku sampai $quote['expires_at']...

$validasi = $client->createValidation([
    'product_code' => 'pln-pascabayar',
    'customer_inputs' => ['customer_no' => '1234567890'],
])['data'];
if ($validasi['valid']) {
    echo $validasi['customer_name']; // tampilkan nama pelanggan sebelum beli
}

$trx = $client->createTransaction(['quote_id' => $quote['quote_id']])['data']; // atau product_code + customer_inputs langsung
```

### 5. Saldo & laporan

```php
$balance = $client->getBalance()['data']; // ['available' => ['amount', 'currency'], 'held' => ..., 'total' => ...]
$movements = $client->listBalanceMovements(['limit' => 50])['data'];

// Laporan transaksi, bisa larik JSON atau string CSV mentah tergantung format:
$json = $client->reportTransactions(['from' => '2026-12-01', 'to' => '2026-12-14']);
$csv = $client->reportTransactions(['from' => '2026-12-01', 'to' => '2026-12-14', 'format' => 'csv']);
if (is_string($csv)) {
    file_put_contents('laporan.csv', $csv); // format=csv selalu string mentah, bukan larik
}
```

### 6. Top-up saldo

```php
$topup = $client->createTopup(
    ['amount' => 1_000_000, 'method' => 'bank_transfer', 'bank' => 'bca'],
    bin2hex(random_bytes(16)), // idempotencyKey, wajib untuk createTopup
)['data'];
```

### 7. Webhook: terima & verifikasi event

Anda akan menerima event (status transaksi berubah, katalog berubah, dll.) via webhook yang sudah Anda
daftarkan lewat `createWebhookEndpoint(...)`. **Body request HARUS mentah (sebelum `json_decode`)** saat
diverifikasi — signature dihitung dari bytes mentah, bukan dari larik yang sudah di-decode ulang.

```php
use TransPPOB\Sdk\Webhook;

$rawBody = file_get_contents('php://input'); // JANGAN json_decode dulu sebelum verifikasi
$ok = Webhook::verifySignature($_SERVER['HTTP_X_PPOB_SIGNATURE'] ?? '', $rawBody, $webhookSecret);
if (!$ok) {
    http_response_code(401); // signature salah, atau timestamp kedaluwarsa (>5 menit baku; argumen ke-4 mengubahnya)
    exit;
}

$event = json_decode($rawBody, true);
// Simpan id event Anda sendiri sebelum memprosesnya, lalu skip kalau sudah pernah diproses —
// webhook bisa dikirim lebih dari sekali (at-least-once delivery), proses harus idempoten.
http_response_code(200); // balas cepat; proses berat lakukan async setelah respons 200
```

Mendaftar/kelola endpoint webhook lewat API (bukan dashboard):

```php
$endpoint = $client->createWebhookEndpoint(
    ['url' => 'https://toko-saya.com/webhook/transppob', 'event_types' => ['transaction.updated']],
    bin2hex(random_bytes(16)), // idempotencyKey, wajib untuk createWebhookEndpoint
)['data'];
if (isset($endpoint['secret'])) {
    // simpan SEKARANG — dipakai sebagai argumen ke-3 Webhook::verifySignature, hanya tampil sekali (saat create)
    simpanSecretAnda($endpoint['secret']);
}

// Rotasi secret berkala (secret lama tetap berlaku 24 jam agar tak ada downtime verifikasi):
$rotasi = $client->rotateWebhookSecret($endpoint['id'], bin2hex(random_bytes(16)))['data'];
```

## Kembangkan

```
composer install
composer test   # PHPUnit
```

## Komplain (wajib diintegrasikan)

```php
$client->createComplaint(['transaction_ids' => ['txn_...'], 'reason' => 'not_received']);
$client->listComplaints(['status' => 'open']);
```

Ajukan pada hari yang sama dan dengarkan webhook `complaint.updated`.
