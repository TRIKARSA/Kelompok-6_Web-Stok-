<?php

namespace Tests\Unit;

use App\Services\TotpService;
use PHPUnit\Framework\TestCase;

class TotpServiceTest extends TestCase
{
    // Vektor uji RFC 6238 (SHA1, secret ASCII "12345678901234567890"), diambil 6 digit terakhir.
    public function test_cocok_dengan_vektor_uji_rfc_6238(): void
    {
        $totp = new TotpService;
        $secret = $totp->base32Encode('12345678901234567890');

        $this->assertSame('287082', $totp->code($secret, 59));
        $this->assertSame('081804', $totp->code($secret, 1111111109));
        $this->assertSame('050471', $totp->code($secret, 1111111111));
        $this->assertSame('005924', $totp->code($secret, 1234567890));
        $this->assertSame('279037', $totp->code($secret, 2000000000));
    }

    public function test_base32_bolak_balik(): void
    {
        $totp = new TotpService;
        $raw = random_bytes(20);

        $this->assertSame($raw, $totp->base32Decode($totp->base32Encode($raw)));
    }

    public function test_verifikasi_dengan_toleransi_satu_langkah(): void
    {
        $totp = new TotpService;
        $secret = $totp->generateSecret();
        $now = 1700000000;

        $this->assertTrue($totp->verify($secret, $totp->code($secret, $now), 1, $now));
        $this->assertTrue($totp->verify($secret, $totp->code($secret, $now - 30), 1, $now));
        $this->assertFalse($totp->verify($secret, $totp->code($secret, $now - 120), 1, $now));
        $this->assertFalse($totp->verify($secret, 'abcdef', 1, $now));
    }
}
