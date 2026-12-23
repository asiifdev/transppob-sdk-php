<?php

declare(strict_types=1);

namespace TransPPOB\Sdk\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use TransPPOB\Sdk\ApiException;
use TransPPOB\Sdk\Client;
use TransPPOB\Sdk\UnexpectedResponseException;

final class ClientTest extends TestCase
{
    public function testMenolakDibuatTanpaApiKey(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Client('');
    }

    public function testMengirimAuthorizationBearerDanBodyJsonPadaCreateOrderPositif(): void
    {
        $transport = new FakeTransport(202, ['data' => ['id' => 'ord_1', 'status' => 'pending']]);
        $client = new Client('sk_test_abc', null, $transport);

        $res = $client->createOrder(['reference' => 'ref1', 'product_code' => 'p1', 'customer_inputs' => ['customer_no' => '0812']]);

        self::assertSame('ord_1', $res['data']['id']);
        self::assertSame(1, $transport->calls);
        self::assertSame('https://api.transppob.asia/v1/orders', $transport->lastUrl);
        self::assertSame('POST', $transport->lastMethod);
        self::assertSame('Bearer sk_test_abc', $transport->lastHeaders['Authorization']);
        self::assertSame('application/json', $transport->lastHeaders['Content-Type']);
        self::assertSame(['reference' => 'ref1', 'product_code' => 'p1', 'customer_inputs' => ['customer_no' => '0812']], json_decode($transport->lastBody, true));
    }

    public function testMembangunQueryStringDenganBenarPadaSearchProductsPositif(): void
    {
        $transport = new FakeTransport(200, ['data' => [], 'meta' => []]);
        $client = new Client('sk_test_abc', 'https://example.test/v1', $transport);

        $client->searchProducts('pulsa telkomsel', ['limit' => 10, 'cursor' => 'abc']);

        self::assertSame('https://example.test/v1/catalog/products?q=pulsa+telkomsel&limit=10&cursor=abc', $transport->lastUrl);
    }

    public function testMelemparApiExceptionSaatServerMembalasBadanErrorNegatif(): void
    {
        $transport = new FakeTransport(409, ['error' => ['code' => 'price_changed', 'message' => 'Harga sudah berubah.', 'request_id' => 'req_1']]);
        $client = new Client('sk_test_abc', null, $transport);

        try {
            $client->createOrder(['reference' => 'r', 'product_code' => 'p', 'customer_inputs' => []]);
            self::fail('harusnya melempar ApiException');
        } catch (ApiException $e) {
            self::assertSame(409, $e->status);
            self::assertSame('price_changed', $e->errorCode);
            self::assertSame('req_1', $e->requestId);
            self::assertSame('Harga sudah berubah.', $e->getMessage());
        }
    }

    public function testCreateComplaintMengirimSatuAlasanPositif(): void
    {
        $transport = new FakeTransport(200, ['data' => [['transaction_id' => 'txn_1', 'outcome' => 'created']]]);
        $client = new Client('sk_test_abc', null, $transport);

        $res = $client->createComplaint(['transaction_ids' => ['txn_1'], 'reason' => 'not_received']);

        self::assertSame('created', $res['data'][0]['outcome']);
        self::assertSame('POST', $transport->lastMethod);
        self::assertSame('https://api.transppob.asia/v1/complaints', $transport->lastUrl);
    }

    public function testConfirmComplaintDeliveredGalatNegatif(): void
    {
        $transport = new FakeTransport(409, ['error' => ['code' => 'invalid_state', 'message' => 'Tidak bisa.', 'request_id' => 'req_3']]);
        $client = new Client('sk_test_abc', null, $transport);

        $this->expectException(ApiException::class);
        $client->confirmComplaintDelivered('cmp_1');
    }

    public function testMelemparUnexpectedResponseExceptionSaatBadanBukanJsonErrorNegatif(): void
    {
        $transport = new FakeTransport(502, '<html>502 bad gateway</html>');
        $client = new Client('sk_test_abc', null, $transport);

        $this->expectException(UnexpectedResponseException::class);
        $client->getBalance();
    }

    public function testMengirimHeaderIdempotencyKeySaatDiberikanPositif(): void
    {
        $transport = new FakeTransport(201, ['data' => ['quote_id' => 'q1']]);
        $client = new Client('sk_test_abc', null, $transport);

        $client->createQuote(['product_code' => 'pln-pasca', 'customer_inputs' => ['customer_no' => '123']], 'idem-1');

        self::assertSame('idem-1', $transport->lastHeaders['Idempotency-Key']);
    }

    public function testTidakMengirimHeaderIdempotencyKeyBilaTidakDiberikanNegatif(): void
    {
        $transport = new FakeTransport(201, ['data' => []]);
        $client = new Client('sk_test_abc', null, $transport);

        $client->createTransaction(['product_code' => 'p1', 'customer_inputs' => []]);

        self::assertArrayNotHasKey('Idempotency-Key', $transport->lastHeaders);
    }

    public function testMengirimIfNoneMatchDanMengembalikanNullPada304Positif(): void
    {
        $transport = new FakeTransport(304, null);
        $client = new Client('sk_test_abc', null, $transport);

        $result = $client->getCatalogTree(null, 'W/"abc"');

        self::assertNull($result);
        self::assertSame('W/"abc"', $transport->lastHeaders['If-None-Match']);
    }

    public function testMengembalikanNullPadaDeleteWebhookEndpoint204Positif(): void
    {
        $transport = new FakeTransport(204, null);
        $client = new Client('sk_test_abc', null, $transport);

        $client->deleteWebhookEndpoint('whe_1');

        self::assertSame('https://api.transppob.asia/v1/webhook-endpoints/whe_1', $transport->lastUrl);
        self::assertSame('DELETE', $transport->lastMethod);
    }

    public function testUpdateWebhookEndpointMemakaiPatchPositif(): void
    {
        $transport = new FakeTransport(200, ['data' => ['id' => 'whe_1', 'status' => 'disabled']]);
        $client = new Client('sk_test_abc', null, $transport);

        $client->updateWebhookEndpoint('whe_1', ['status' => 'disabled']);

        self::assertSame('PATCH', $transport->lastMethod);
        self::assertSame(['status' => 'disabled'], json_decode($transport->lastBody, true));
    }

    public function testReportTransactionsMengembalikanStringMentahSaatCsvPositif(): void
    {
        $csv = "id,status\ntrx_1,success\n";
        $transport = new FakeTransport(200, $csv, 'text/csv; charset=utf-8');
        $client = new Client('sk_test_abc', null, $transport);

        $result = $client->reportTransactions(['format' => 'csv']);

        self::assertSame($csv, $result);
    }

    public function testIdMengandungSlashDiEscapePenuhBukanMenambahSegmenPathNegatif(): void
    {
        $transport = new FakeTransport(200, ['data' => ['id' => 'a/b']]);
        $client = new Client('sk_test_abc', null, $transport);

        $client->getOrder('a/b');

        self::assertSame('https://api.transppob.asia/v1/orders/a%2Fb', $transport->lastUrl);
    }

    public function testReportTransactionsMelemparUnexpectedResponseExceptionSaatCsvGalatNegatif(): void
    {
        $transport = new FakeTransport(500, 'internal error', 'text/csv; charset=utf-8');
        $client = new Client('sk_test_abc', null, $transport);

        $this->expectException(UnexpectedResponseException::class);
        $client->reportTransactions(['format' => 'csv']);
    }

    public function testOffersDanEndpointModularPositif(): void
    {
        $transport = new FakeTransport(200, ['data' => [], 'meta' => ['catalog_version' => 1]]);
        $client = new Client('sk_test_abc', 'https://example.test/v1', $transport);

        $client->listOffers(['q' => 'flash', 'category' => 'data']);
        self::assertSame('https://example.test/v1/offers?q=flash&category=data', $transport->lastUrl);

        $client->getOffer('TSEL/10K');
        self::assertSame('https://example.test/v1/offers/TSEL%2F10K', $transport->lastUrl);

        $client->listDataOffers(['min_quota_mb' => 2000, 'network_gen' => '4g']);
        self::assertSame('https://example.test/v1/data/offers?min_quota_mb=2000&network_gen=4g', $transport->lastUrl);

        $client->listGameOffers(['currency' => 'diamond', 'server_region' => 'brazil']);
        self::assertSame('https://example.test/v1/games/offers?currency=diamond&server_region=brazil', $transport->lastUrl);

        $client->listPulsaOffers();
        self::assertSame('https://example.test/v1/pulsa/offers', $transport->lastUrl);

        $client->listVoiceSmsOffers();
        self::assertSame('https://example.test/v1/voice-sms/offers', $transport->lastUrl);

        $client->listGiftVoucherOffers();
        self::assertSame('https://example.test/v1/gift-vouchers/offers', $transport->lastUrl);

        $client->listTvOffers();
        self::assertSame('https://example.test/v1/tv/offers', $transport->lastUrl);

        $client->listBillOffers();
        self::assertSame('https://example.test/v1/bills/offers', $transport->lastUrl);

        $client->listCheckOffers();
        self::assertSame('https://example.test/v1/checks/offers', $transport->lastUrl);
    }

    public function testOffersNegatifDan304(): void
    {
        $transport = new FakeTransport(304, null);
        $client = new Client('sk_test_abc', null, $transport);
        self::assertNull($client->listDataOffers(null, '"etag-1"'));
        self::assertSame('"etag-1"', $transport->lastHeaders['If-None-Match']);

        $this->expectException(InvalidArgumentException::class);
        $client->listCategoryOffers('bad/module');
    }
}
