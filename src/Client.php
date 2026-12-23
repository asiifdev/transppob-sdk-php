<?php

declare(strict_types=1);

namespace TransPPOB\Sdk;

use InvalidArgumentException;

/**
 * Client resmi TransPPOB API. Satu kunci API = satu environment (sandbox atau live), ditentukan prefix kunci.
 * Galat API dilempar sebagai ApiException (status/code/requestId); respons berupa larik asosiatif PHP hasil
 * json_decode($body, true) — bentuknya mengikuti skema di openapi/openapi.yaml.
 */
final class Client
{
    private const DEFAULT_BASE_URL = 'https://api.transppob.asia/v1';
    private const DEFAULT_TIMEOUT_MS = 30000;

    private string $apiKey;
    private string $baseUrl;
    private HttpTransport $transport;
    private int $timeoutMs;

    public function __construct(string $apiKey, ?string $baseUrl = null, ?HttpTransport $transport = null, ?int $timeoutMs = null)
    {
        if ($apiKey === '') {
            throw new InvalidArgumentException('Client: apiKey wajib diisi');
        }
        $this->apiKey = $apiKey;
        $this->baseUrl = rtrim($baseUrl ?? self::DEFAULT_BASE_URL, '/');
        $this->transport = $transport ?? new CurlTransport();
        $this->timeoutMs = $timeoutMs ?? self::DEFAULT_TIMEOUT_MS;
    }

    /**
     * @param array<string,mixed>|null $query
     * @param array<string,mixed>|null $body
     * @return array<string,mixed>|string|null string bila content-type text/csv; null bila 204/304.
     */
    private function request(string $method, string $path, ?array $query = null, ?array $body = null, ?string $idempotencyKey = null, ?string $ifNoneMatch = null): array|string|null
    {
        $url = $this->baseUrl . $path;
        if ($query) {
            $filtered = array_filter($query, static fn ($v) => $v !== null);
            if ($filtered) {
                $url .= '?' . http_build_query($filtered);
            }
        }

        $headers = ['Authorization' => "Bearer {$this->apiKey}"];
        $encodedBody = null;
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
            $encodedBody = json_encode($body, JSON_THROW_ON_ERROR);
        }
        if ($idempotencyKey !== null) {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }
        if ($ifNoneMatch !== null) {
            $headers['If-None-Match'] = $ifNoneMatch;
        }

        $res = $this->transport->send($method, $url, $headers, $encodedBody, $this->timeoutMs);

        if ($res['status'] === 204 || $res['status'] === 304) {
            return null;
        }

        if (str_contains($res['contentType'], 'text/csv')) {
            if ($res['status'] >= 400) {
                throw new UnexpectedResponseException($res['status'], $res['body']);
            }
            return $res['body'];
        }

        $parsed = null;
        if ($res['body'] !== '') {
            try {
                $parsed = json_decode($res['body'], true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw new UnexpectedResponseException($res['status'], $res['body']);
            }
        }

        if ($res['status'] >= 400) {
            if (is_array($parsed) && isset($parsed['error']['code'])) {
                throw new ApiException($res['status'], $parsed);
            }
            throw new UnexpectedResponseException($res['status'], $res['body']);
        }

        return $parsed;
    }

    // ---- Katalog ----

    public function getCatalogRoot(?array $params = null, ?string $ifNoneMatch = null): ?array
    {
        return $this->request('GET', '/catalog', $params, null, null, $ifNoneMatch);
    }

    public function getCatalogTree(?array $params = null, ?string $ifNoneMatch = null): ?array
    {
        return $this->request('GET', '/catalog/tree', $params, null, null, $ifNoneMatch);
    }

    public function listCategories(): array
    {
        return $this->request('GET', '/catalog/categories');
    }

    public function listGroups(string $category, ?array $params = null): array
    {
        return $this->request('GET', '/catalog/categories/' . rawurlencode($category) . '/groups', $params);
    }

    public function listProviders(string $category, ?array $params = null): array
    {
        return $this->request('GET', '/catalog/categories/' . rawurlencode($category) . '/providers', $params);
    }

    public function listVariants(string $providerId, ?array $params = null): array
    {
        return $this->request('GET', '/catalog/providers/' . rawurlencode($providerId) . '/variants', $params);
    }

    public function listVariantProducts(string $variantId, ?array $params = null): array
    {
        return $this->request('GET', '/catalog/variants/' . rawurlencode($variantId) . '/products', $params);
    }

    /** `GET /catalog/products?q=...` — cara mencari `product_code` untuk dipakai di createOrder(). */
    public function searchProducts(string $q, ?array $params = null): array
    {
        return $this->request('GET', '/catalog/products', ['q' => $q] + ($params ?? []));
    }

    public function getProduct(string $code): array
    {
        return $this->request('GET', '/catalog/products/' . rawurlencode($code));
    }

    /** Mendeteksi provider dari nomor pelanggan (mis. prefiks nomor telepon) pada satu kategori. */
    public function resolveCatalog(array $params): array
    {
        return $this->request('GET', '/catalog/resolve', $params);
    }

    public function resolveCatalogPost(array $input): array
    {
        return $this->request('POST', '/catalog/resolve', null, $input);
    }

    public function listCatalogChanges(int $sinceVersion, ?array $params = null): array
    {
        return $this->request('GET', '/catalog/changes', ['since_version' => $sinceVersion] + ($params ?? []));
    }

    // ---- Penawaran Terstruktur (Tahap 4) ----

    public function listOffers(?array $params = null, ?string $ifNoneMatch = null): ?array
    {
        return $this->request('GET', '/offers', $params, null, null, $ifNoneMatch);
    }

    public function getOffer(string $code, ?string $ifNoneMatch = null): ?array
    {
        return $this->request('GET', '/offers/' . rawurlencode($code), null, null, null, $ifNoneMatch);
    }

    public function listCategoryOffers(string $module, ?array $params = null, ?string $ifNoneMatch = null): ?array
    {
        $slug = ltrim($module, '/');
        if ($slug === '' || str_contains($slug, '/')) {
            throw new InvalidArgumentException('Client: module tidak valid');
        }
        return $this->request('GET', '/' . rawurlencode($slug) . '/offers', $params, null, null, $ifNoneMatch);
    }

    public function listPulsaOffers(?array $params = null, ?string $ifNoneMatch = null): ?array
    {
        return $this->listCategoryOffers('pulsa', $params, $ifNoneMatch);
    }

    public function listDataOffers(?array $params = null, ?string $ifNoneMatch = null): ?array
    {
        return $this->listCategoryOffers('data', $params, $ifNoneMatch);
    }

    public function listVoiceSmsOffers(?array $params = null, ?string $ifNoneMatch = null): ?array
    {
        return $this->listCategoryOffers('voice-sms', $params, $ifNoneMatch);
    }

    public function listGameOffers(?array $params = null, ?string $ifNoneMatch = null): ?array
    {
        return $this->listCategoryOffers('games', $params, $ifNoneMatch);
    }

    public function listGiftVoucherOffers(?array $params = null, ?string $ifNoneMatch = null): ?array
    {
        return $this->listCategoryOffers('gift-vouchers', $params, $ifNoneMatch);
    }

    public function listTvOffers(?array $params = null, ?string $ifNoneMatch = null): ?array
    {
        return $this->listCategoryOffers('tv', $params, $ifNoneMatch);
    }

    public function listBillOffers(?array $params = null, ?string $ifNoneMatch = null): ?array
    {
        return $this->listCategoryOffers('bills', $params, $ifNoneMatch);
    }

    public function listCheckOffers(?array $params = null, ?string $ifNoneMatch = null): ?array
    {
        return $this->listCategoryOffers('checks', $params, $ifNoneMatch);
    }

    // ---- Cek tagihan ----

    /** Cek tagihan pascabayar; harga dikunci sampai expires_at. Wajib $idempotencyKey. */
    public function createQuote(array $input, string $idempotencyKey): array
    {
        return $this->request('POST', '/quotes', null, $input, $idempotencyKey);
    }

    public function getQuote(string $id): array
    {
        return $this->request('GET', '/quotes/' . rawurlencode($id));
    }

    /** Cek nama pelanggan (mis. PLN) sebelum membeli. Tidak mengunci harga, tanpa Idempotency-Key. */
    public function createValidation(array $input): array
    {
        return $this->request('POST', '/validations', null, $input);
    }

    // ---- Pesanan ("Mulai di sini") ----

    public function createOrder(array $input): array
    {
        return $this->request('POST', '/orders', null, $input);
    }

    public function getOrder(string $id): array
    {
        return $this->request('GET', '/orders/' . rawurlencode($id));
    }

    public function confirmOrder(string $id): array
    {
        return $this->request('POST', '/orders/' . rawurlencode($id) . '/confirm');
    }

    // ---- Transaksi (kontrol penuh) ----

    /** Isi salah satu dari {product_code,customer_inputs} atau {quote_id}. Kebanyakan integrasi cukup pakai createOrder(). */
    public function createTransaction(array $input, ?string $idempotencyKey = null): array
    {
        return $this->request('POST', '/transactions', null, $input, $idempotencyKey);
    }

    public function listTransactions(?array $params = null): array
    {
        return $this->request('GET', '/transactions', $params);
    }

    public function getTransaction(string $id): array
    {
        return $this->request('GET', '/transactions/' . rawurlencode($id));
    }

    // ---- Komplain (wajib diintegrasikan) ----

    /** ['transaction_ids' => [...], 'reason' => 'not_received', 'note' => '']. Ajukan pada hari yang sama. */
    public function createComplaint(array $input): array
    {
        return $this->request('POST', '/complaints', null, $input);
    }

    public function listComplaints(?array $params = null): array
    {
        return $this->request('GET', '/complaints', $params);
    }

    public function confirmComplaintDelivered(string $id): array
    {
        return $this->request('POST', '/complaints/' . rawurlencode($id) . '/confirm-delivered');
    }

    // ---- Saldo ----

    public function getBalance(): array
    {
        return $this->request('GET', '/balance');
    }

    public function listBalanceMovements(?array $params = null): array
    {
        return $this->request('GET', '/balance/movements', $params);
    }

    // ---- Laporan (format=csv mengembalikan string CSV mentah) ----

    public function reportTransactions(?array $params = null): array|string
    {
        return $this->request('GET', '/reports/transactions', $params);
    }

    public function reportTopups(?array $params = null): array|string
    {
        return $this->request('GET', '/reports/topups', $params);
    }

    public function reportDailySummary(?array $params = null): array|string
    {
        return $this->request('GET', '/reports/summary', $params);
    }

    // ---- Top-up ----

    public function createTopup(array $input, string $idempotencyKey): array
    {
        return $this->request('POST', '/topups', null, $input, $idempotencyKey);
    }

    public function listTopups(?array $params = null): array
    {
        return $this->request('GET', '/topups', $params);
    }

    public function getTopup(string $id): array
    {
        return $this->request('GET', '/topups/' . rawurlencode($id));
    }

    public function reportTopupPayment(string $id): array
    {
        return $this->request('POST', '/topups/' . rawurlencode($id) . '/payment-report');
    }

    // ---- Webhook ----

    public function listWebhookEndpoints(): array
    {
        return $this->request('GET', '/webhook-endpoints');
    }

    /** Secret hanya tampil pada respons pertama (201) — simpan segera, tak bisa dilihat ulang. Wajib $idempotencyKey. */
    public function createWebhookEndpoint(array $input, string $idempotencyKey): array
    {
        return $this->request('POST', '/webhook-endpoints', null, $input, $idempotencyKey);
    }

    public function getWebhookEndpoint(string $id): array
    {
        return $this->request('GET', '/webhook-endpoints/' . rawurlencode($id));
    }

    public function updateWebhookEndpoint(string $id, array $input): array
    {
        return $this->request('PATCH', '/webhook-endpoints/' . rawurlencode($id), null, $input);
    }

    public function deleteWebhookEndpoint(string $id): void
    {
        $this->request('DELETE', '/webhook-endpoints/' . rawurlencode($id));
    }

    /** Secret baru hanya tampil sekali; secret lama tetap berlaku 24 jam. Wajib $idempotencyKey. */
    public function rotateWebhookSecret(string $id, string $idempotencyKey): array
    {
        return $this->request('POST', '/webhook-endpoints/' . rawurlencode($id) . '/rotate-secret', null, null, $idempotencyKey);
    }

    public function sendWebhookTestEvent(string $id, string $idempotencyKey): array
    {
        return $this->request('POST', '/webhook-endpoints/' . rawurlencode($id) . '/test', null, null, $idempotencyKey);
    }

    public function listWebhookDeliveries(?array $params = null): array
    {
        return $this->request('GET', '/webhook-deliveries', $params);
    }

    public function listWebhookDeliveryAttempts(string $id): array
    {
        return $this->request('GET', '/webhook-deliveries/' . rawurlencode($id) . '/attempts');
    }

    public function resendWebhookDelivery(string $id): array
    {
        return $this->request('POST', '/webhook-deliveries/' . rawurlencode($id) . '/resend');
    }
}
