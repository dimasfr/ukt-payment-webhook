<?php

namespace Tests\Feature;

use App\Enums\StatusTagihan;
use App\Models\Institusi;
use App\Models\Tagihan;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KedaluwarsaCommandTest extends TestCase
{
    use RefreshDatabase;

    private function institusi(string $kode): Institusi
    {
        return Institusi::create([
            'kode' => $kode, 'nama' => $kode,
            'webhook_secret' => "secret-{$kode}",
            'api_key_hash' => Institusi::hashApiKey("key-{$kode}"),
        ]);
    }

    private function tagihan(Institusi $i, string $nomor, array $extra = []): void
    {
        app(TenantContext::class)->set($i->id);
        Tagihan::create($extra + [
            'nomor_tagihan' => $nomor, 'nim' => $nomor, 'semester' => '2026/1',
            'nominal' => 1000, 'kedaluwarsa_at' => now()->subHour(),
        ]);
        app(TenantContext::class)->clear();
    }

    private function statusTagihan(Institusi $i, string $nomor): StatusTagihan
    {
        app(TenantContext::class)->set($i->id);
        $s = Tagihan::where('nomor_tagihan', $nomor)->firstOrFail()->status;
        app(TenantContext::class)->clear();

        return $s;
    }

    public function test_hanya_tagihan_belum_bayar_yang_lewat_tenggat_yang_dikedaluwarsakan(): void
    {
        $a = $this->institusi('A');
        $b = $this->institusi('B');
        $this->tagihan($a, 'LEWAT');
        $this->tagihan($a, 'MASIH-BERLAKU', ['kedaluwarsa_at' => now()->addDay()]);
        $this->tagihan($a, 'SUDAH-LUNAS', ['status' => 'lunas']);
        $this->tagihan($b, 'LEWAT-B');

        $this->artisan('tagihan:kedaluwarsakan')->expectsOutput('2 tagihan ditandai kedaluwarsa.')->assertSuccessful();

        $this->assertSame(StatusTagihan::Kedaluwarsa, $this->statusTagihan($a, 'LEWAT'));
        $this->assertSame(StatusTagihan::BelumBayar, $this->statusTagihan($a, 'MASIH-BERLAKU'));
        $this->assertSame(StatusTagihan::Lunas, $this->statusTagihan($a, 'SUDAH-LUNAS'));
        $this->assertSame(StatusTagihan::Kedaluwarsa, $this->statusTagihan($b, 'LEWAT-B'));
        $this->assertDatabaseHas('transaksi', ['tipe' => 'sistem.expired', 'catatan' => 'melewati_batas_waktu']);
        $this->assertFalse(app(TenantContext::class)->has());
    }

    public function test_dijalankan_ulang_tidak_menggandakan_transaksi(): void
    {
        $this->tagihan($this->institusi('A'), 'LEWAT');

        $this->artisan('tagihan:kedaluwarsakan')->assertSuccessful();
        $this->artisan('tagihan:kedaluwarsakan')->expectsOutput('0 tagihan ditandai kedaluwarsa.');

        $this->assertDatabaseCount('transaksi', 1);
    }

    public function test_pembayaran_terlambat_setelah_disapu_tetap_melunasi(): void
    {
        $a = $this->institusi('A');
        $this->tagihan($a, 'LEWAT');
        $this->artisan('tagihan:kedaluwarsakan')->assertSuccessful();

        $body = json_encode([
            'kode_institusi' => 'A', 'event_id' => 'evt-late', 'tipe' => 'payment.success',
            'nomor_tagihan' => 'LEWAT', 'nominal' => 1000, 'terjadi_at' => now()->toIso8601String(),
        ]);
        $this->call('POST', '/api/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => hash_hmac('sha256', $body, 'secret-A'),
        ], $body)->assertOk();

        $this->assertSame(StatusTagihan::Lunas, $this->statusTagihan($a, 'LEWAT'));
        $this->assertDatabaseHas('transaksi', ['event_id' => 'evt-late', 'catatan' => 'dibayar_setelah_kedaluwarsa']);
    }
}
