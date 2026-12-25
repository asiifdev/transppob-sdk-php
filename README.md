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
$produk = $client->getProduct('TSEL5')['data'];
```

`getCatalogRoot`/`getCatalogTree` dan `list*Offers` mendukung cache HTTP: simpan `$tree['etag']`, lalu kirim sebagai
`$ifNoneMatch`. Bila katalog belum berubah, hasilnya `null` (bukan galat). Alternatif lebih sederhana untuk mendeteksi perubahan: `listCatalogChanges($sejakVersi)`
dengan `$sejakVersi` dari `meta.catalog_version` pada respons `getCatalogTree`.

### 3. Buat transaksi — cara termudah: `createOrder()`

Ini jalur yang disarankan untuk kebanyakan kasus (satu panggilan, markup & harga sudah final di respons):

```php
use TransPPOB\Sdk\ApiException;
use TransPPOB\Sdk\NetworkException;
use TransPPOB\Sdk\UnexpectedResponseException;

$pesanan = [
    'reference' => 'INV-1001', // ID pesanan milik Anda, satu untuk satu pembelian
    'product_code' => 'TSEL5',
    'customer_inputs' => ['customer_no' => '081234567890'],
    'max_price' => 6000, // opsional: tolak bila harga sudah di atas ini
];
try {
    $order = $client->createOrder($pesanan)['data'];
    // $order['status']: "pending" | "need_action" | "success" | "failed"

    // Cek status kapan saja (misalnya sesudah "pending"):
    $terbaru = $client->getOrder($order['id'])['data'];

    // Pascabayar berhenti di need_action: tampilkan tagihannya, lalu bayar sesudah pengguna setuju.
    if ($terbaru['status'] === 'need_action') {
        echo $terbaru['action']['customer_name'], ' ', $terbaru['action']['amount']['amount'];
        $client->confirmOrder($order['id']);
    }
} catch (ApiException $e) {
    if ($e->status >= 500) {
        // Hasil belum diketahui: kirim lagi $pesanan yang sama persis.
    } elseif ($e->errorCode === 'rate_limited') {
        // Tunggu $e->retryAfterSeconds detik, lalu ulangi.
    } else {
        // Ditolak, belum ada pembelian. Cabangkan pada errorCode, bukan getMessage().
        error_log("{$e->status} {$e->errorCode} {$e->requestId} " . json_encode($e->details));
    }
} catch (NetworkException | UnexpectedResponseException $e) {
    // HASIL BELUM DIKETAHUI: pesanan bisa saja sudah masuk. Jangan membuat reference baru.
    // Kirim lagi $pesanan yang sama persis sampai dijawab.
}
```

- **Mengulang aman.** `reference` dan isi yang sama mengembalikan pesanan semula dengan `'replayed' => true`, tanpa pembelian baru.
- **Permintaan yang ditolak tidak menghabiskan `reference`.** Betulkan kode, nomor, atau `max_price`, lalu kirim lagi dengan `reference` yang sama.
- **`reference_reuse`** berarti reference itu sudah punya pesanan dengan isi berbeda. Periksa dengan `$client->findOrdersByReference('INV-1001')` sebelum membeli lagi.
- **`success` bisa berubah menjadi `failed`** bila dananya dikembalikan kemudian; `refunded_at` terisi. Dengarkan webhook `transaction.reversed`.

### 4. Jalur lanjutan: cek tagihan, cek nama, transaksi

`$idempotencyKey` wajib untuk `createQuote` dan `createTransaction`: buat satu per pembelian, simpan, dan pakai lagi
saat mengulang.

```php
$nama = $client->createValidation(['product_code' => 'PLN20', 'customer_inputs' => ['customer_no' => '12345678901']])['data'];
if ($nama['valid']) {
    echo $nama['customer_name']; // tampilkan sebelum pelanggan membayar
}

$quote = $client->createQuote(
    ['product_code' => 'PLN-PASCABAYAR', 'customer_inputs' => ['customer_no' => '530000000001']],
    'INV-1002-cek',
)['data'];
// tampilkan $quote['total_price']; berlaku sampai $quote['expires_at']
$trx = $client->createTransaction(['quote_id' => $quote['quote_id']], 'INV-1002-bayar')['data'];

$akun = $client->createCheck(['product_code' => 'CDANA', 'customer_inputs' => ['customer_no' => '081234567890'], 'reference' => 'CEK-1'])['data'];
```

### 5. Saldo & laporan

```php
$balance = $client->getBalance()['data']; // ['available' => ['amount', 'currency'], 'held' => ..., 'total' => ...]
$movements = $client->listBalanceMovements(['from' => '2026-12-01', 'to' => '2026-12-14', 'type' => 'refund'])['data'];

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
    'TOPUP-2026-12-14-01', // idempotencyKey: simpan, pakai lagi saat mengulang
)['data'];
// Belum ditransfer dan ingin batal: $client->cancelTopup($topup['id']);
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
// transaction.*: $event['data'] adalah transaksinya ($event['data']['id'], ['status'], ['reference']).
// Simpan id event Anda sendiri sebelum memprosesnya, lalu skip kalau sudah pernah diproses —
// webhook bisa dikirim lebih dari sekali (at-least-once delivery), proses harus idempoten.
http_response_code(200); // balas cepat; proses berat lakukan async setelah respons 200
```

Mendaftar/kelola endpoint webhook lewat API (bukan dashboard):

```php
$endpoint = $client->createWebhookEndpoint(
    ['url' => 'https://toko-saya.com/webhook/transppob', 'event_types' => ['transaction.success', 'transaction.failed', 'transaction.reversed']],
    'webhook-toko-saya', // idempotencyKey
)['data'];
if (isset($endpoint['secret'])) {
    // simpan SEKARANG — dipakai sebagai argumen ke-3 Webhook::verifySignature, hanya tampil sekali (saat create)
    simpanSecretAnda($endpoint['secret']);
}

// Sesudah server Anda sempat mati, kirim ulang semua yang gagal:
$client->resendFailedWebhooks($endpoint['id']);

// Rotasi secret berkala (secret lama tetap berlaku 24 jam agar tak ada downtime verifikasi):
$rotasi = $client->rotateWebhookSecret($endpoint['id'], 'rotasi-2026-12')['data'];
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
