<?php

declare(strict_types=1);

namespace TransPPOB\Sdk\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TransPPOB\Sdk\ApiException;
use TransPPOB\Sdk\Client;
use TransPPOB\Sdk\NetworkException;

/** Jawaban yang tidak sampai, header jawaban, dan metode yang dilengkapi kemudian. */
final class ReliabilityTest extends TestCase
{
    private const ORDER = ['reference' => 'r1', 'product_code' => 'TSEL10', 'customer_inputs' => ['customer_no' => '081234567890']];

    public function testServerTidakAdaMenjadiNetworkException(): void
    {
        $srv = stream_socket_server('tcp://127.0.0.1:0');
        $addr = stream_socket_get_name($srv, false);
        fclose($srv);
        try {
            (new Client('k', "http://$addr/v1"))->createOrder(self::ORDER);
            self::fail('harus galat');
        } catch (NetworkException $e) {
            self::assertInstanceOf(RuntimeException::class, $e); // jenis lama tetap tertangkap
            self::assertFalse($e->timedOut);
        }
    }

    public function testBatasWaktuDitandai(): void
    {
        $srv = stream_socket_server('tcp://127.0.0.1:0'); // menerima sambungan, tidak pernah menjawab
        try {
            (new Client('k', 'http://' . stream_socket_get_name($srv, false) . '/v1', null, 100))->createOrder(self::ORDER);
            self::fail('harus galat');
        } catch (NetworkException $e) {
            self::assertTrue($e->timedOut);
        } finally {
            fclose($srv);
        }
    }

    /** @return array<string,array{array<string,string>,?int}> */
    public static function retryAfter(): array
    {
        return [
            'detik' => [['retry-after' => '12'], 12],
            'tanggal lewat' => [['retry-after' => gmdate('D, d M Y H:i:s', time() - 60) . ' GMT'], 0],
            'ngawur' => [['retry-after' => 'ngawur'], null],
            'tidak ada' => [[], null],
        ];
    }

    #[DataProvider('retryAfter')]
    public function testRetryAfter(array $headers, ?int $want): void
    {
        $t = new FakeTransport(429, ['error' => ['code' => 'rate_limited', 'message' => 'x', 'request_id' => 'r']], headers: $headers);
        try {
            (new Client('k', null, $t))->getBalance();
            self::fail('harus galat');
        } catch (ApiException $e) {
            self::assertSame($want, $e->retryAfterSeconds);
        }
    }

    public function testEtagDanReplayed(): void
    {
        $t = new FakeTransport(200, ['data' => []], headers: ['etag' => '"v1"', 'idempotent-replayed' => 'true']);
        $c = new Client('k', null, $t);
        $tree = $c->getCatalogTree();
        self::assertSame('"v1"', $tree['etag']);
        $c->getCatalogTree(null, $tree['etag']);
        self::assertSame('"v1"', $t->lastHeaders['If-None-Match']);
        self::assertTrue($c->createOrder(self::ORDER)['replayed']);
        self::assertArrayNotHasKey('replayed', (new Client('k', null, new FakeTransport(202, ['data' => []])))->createOrder(self::ORDER));
    }

    public function testFilterBooleanDikirimTrueFalse(): void
    {
        $t = new FakeTransport(200, ['data' => []]);
        (new Client('k', 'https://x/v1', $t))->searchProducts('a', ['available' => true, 'facets' => false, 'limit' => 1]);
        self::assertSame('https://x/v1/catalog/products?q=a&available=true&facets=false&limit=1', $t->lastUrl);
    }

    /** @return list<array{callable(Client):mixed,string,string}> */
    public static function methods(): array
    {
        return [
            [static fn (Client $c) => $c->findOrdersByReference('INV-1'), 'GET', '/orders?reference=INV-1'],
            [static fn (Client $c) => $c->createCheck(['product_code' => 'CDANA'], 'k1'), 'POST', '/checks'],
            [static fn (Client $c) => $c->getCheck('chk_1'), 'GET', '/checks/chk_1'],
            [static fn (Client $c) => $c->cancelTopup('top_1'), 'POST', '/topups/top_1/cancel'],
            [static fn (Client $c) => $c->resendFailedWebhooks('whe_1'), 'POST', '/webhook-endpoints/whe_1/resend-failed'],
            [static fn (Client $c) => $c->listBalanceMovements(['type' => 'refund']), 'GET', '/balance/movements?type=refund'],
        ];
    }

    #[DataProvider('methods')]
    public function testMetodeMemanggilAlamatYangBenar(callable $call, string $method, string $path): void
    {
        $t = new FakeTransport(200, ['data' => []]);
        $call(new Client('k', 'https://x/v1', $t));
        self::assertSame([$method, "https://x/v1$path"], [$t->lastMethod, $t->lastUrl]);
        if ($path === '/webhook-endpoints/whe_1/resend-failed') {
            self::assertSame('{}', $t->lastBody); // objek kosong, bukan []
        }
    }
}
