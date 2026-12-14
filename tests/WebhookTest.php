<?php

declare(strict_types=1);

namespace TransPPOB\Sdk\Tests;

use PHPUnit\Framework\TestCase;
use TransPPOB\Sdk\Webhook;

final class WebhookTest extends TestCase
{
    private const SECRET = 'whsec_contoh_rahasia';

    private function body(): string
    {
        return json_encode(['id' => 'evt_1', 'type' => 'transaction.success'], JSON_THROW_ON_ERROR);
    }

    private function sign(int $t, string $secret, string $raw): string
    {
        return hash_hmac('sha256', "$t.$raw", $secret);
    }

    public function testMenerimaTandaTanganValidDalamToleransiWaktuPositif(): void
    {
        $body = $this->body();
        $t = time();
        $header = "t=$t,v1=" . $this->sign($t, self::SECRET, $body);
        self::assertTrue(Webhook::verifySignature($header, $body, self::SECRET));
    }

    public function testMenerimaSalahSatuDariBeberapaV1SaatRotasiSecretPositif(): void
    {
        $body = $this->body();
        $t = time();
        $oldSecret = 'whsec_lama';
        $header = "t=$t,v1=" . $this->sign($t, $oldSecret, $body) . ',v1=' . $this->sign($t, self::SECRET, $body);
        self::assertTrue(Webhook::verifySignature($header, $body, self::SECRET));
    }

    public function testMenolakTandaTanganYangSalahNegatif(): void
    {
        $body = $this->body();
        $t = time();
        $header = "t=$t,v1=" . $this->sign($t, 'secret_salah', $body);
        self::assertFalse(Webhook::verifySignature($header, $body, self::SECRET));
    }

    public function testMenolakTimestampKedaluwarsaDiLuarToleransiNegatif(): void
    {
        $body = $this->body();
        $t = time() - 400;
        $header = "t=$t,v1=" . $this->sign($t, self::SECRET, $body);
        self::assertFalse(Webhook::verifySignature($header, $body, self::SECRET));
    }

    public function testMenerimaTimestampLamaBilaToleransiDiperlonggarPositif(): void
    {
        $body = $this->body();
        $t = time() - 400;
        $header = "t=$t,v1=" . $this->sign($t, self::SECRET, $body);
        self::assertTrue(Webhook::verifySignature($header, $body, self::SECRET, 500));
    }

    public function testMenolakHeaderTanpaTAtauTanpaV1Negatif(): void
    {
        $body = $this->body();
        self::assertFalse(Webhook::verifySignature('v1=abcd', $body, self::SECRET));
        self::assertFalse(Webhook::verifySignature('t=' . time(), $body, self::SECRET));
        self::assertFalse(Webhook::verifySignature('', $body, self::SECRET));
    }

    public function testTidakMelemparDanMenolakSaatV1BukanHexValidNegatif(): void
    {
        $body = $this->body();
        $t = time();
        self::assertFalse(Webhook::verifySignature("t=$t,v1=zz", $body, self::SECRET));
        self::assertFalse(Webhook::verifySignature("t=$t,v1=deadbeef", $body, self::SECRET));
    }

    public function testMenolakBilaBodyDiubahSedikitPunNegatif(): void
    {
        $body = $this->body();
        $t = time();
        $header = "t=$t,v1=" . $this->sign($t, self::SECRET, $body);
        self::assertFalse(Webhook::verifySignature($header, $body . ' ', self::SECRET));
    }
}
