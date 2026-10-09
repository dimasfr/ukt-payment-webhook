<?php

namespace Tests\Feature;

use App\Models\Institusi;
use App\Models\Tagihan;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TagihanApiTest extends TestCase
{
    use RefreshDatabase;

    private function institusi(string $kode): Institusi
    {
        return Institusi::create([
            'kode' => $kode,
            'nama' => "Kampus {$kode}",
            'webhook_secret' => "secret-{$kode}",
            'api_key_hash' => Institusi::hashApiKey("key-{$kode}"),
        ]);
    }

    private function payload(array $override = []): array
    {
        return $override + [
            'nomor_tagihan' => 'INV-1', 'nim' => '1001', 'semester' => '2026/1',
            'nominal' => 5_000_000, 'kedaluwarsa_at' => now()->addDays(7)->toIso8601String(),
        ];
    }

    private function as(string $kode)
    {
        return $this->withHeaders(['X-Api-Key' => "key-{$kode}", 'Accept' => 'application/json']);
    }

    public function test_tanpa_api_key_ditolak(): void
    {
        $this->postJson('/api/tagihan', $this->payload())->assertStatus(401);
        $this->withHeaders(['X-Api-Key' => 'salah'])->getJson('/api/tagihan/INV-1')->assertStatus(401);
    }

    public function test_membuat_tagihan_untuk_institusi_pemilik_api_key(): void
    {
        $a = $this->institusi('A');

        $this->as('A')->postJson('/api/tagihan', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.status', 'belum_bayar')
            ->assertJsonPath('data.nomor_tagihan', 'INV-1');

        $this->assertDatabaseHas('tagihan', ['institusi_id' => $a->id, 'nomor_tagihan' => 'INV-1']);
    }

    public function test_institusi_id_dari_body_diabaikan(): void
    {
        $a = $this->institusi('A');
        $b = $this->institusi('B');

        $this->as('A')->postJson('/api/tagihan', $this->payload(['institusi_id' => $b->id]))->assertCreated();

        $this->assertDatabaseHas('tagihan', ['institusi_id' => $a->id]);
        $this->assertDatabaseMissing('tagihan', ['institusi_id' => $b->id]);
    }

    public function test_nomor_tagihan_sama_boleh_di_institusi_berbeda_tapi_tidak_dalam_satu_institusi(): void
    {
        $this->institusi('A');
        $this->institusi('B');

        $this->as('A')->postJson('/api/tagihan', $this->payload())->assertCreated();
        $this->as('B')->postJson('/api/tagihan', $this->payload())->assertCreated();
        $this->as('A')->postJson('/api/tagihan', $this->payload(['nim' => '2002']))
            ->assertStatus(422)->assertJsonValidationErrors('nomor_tagihan');
    }

    public function test_satu_mahasiswa_hanya_satu_tagihan_per_semester(): void
    {
        $this->institusi('A');

        $this->as('A')->postJson('/api/tagihan', $this->payload())->assertCreated();
        $this->as('A')->postJson('/api/tagihan', $this->payload(['nomor_tagihan' => 'INV-2']))
            ->assertStatus(422)->assertJsonValidationErrors('semester');
    }

    public function test_validasi_input(): void
    {
        $this->institusi('A');

        $this->as('A')->postJson('/api/tagihan', $this->payload([
            'nominal' => -5, 'semester' => 'salah', 'kedaluwarsa_at' => now()->subDay()->toIso8601String(),
        ]))->assertStatus(422)->assertJsonValidationErrors(['nominal', 'semester', 'kedaluwarsa_at']);
    }

    public function test_tagihan_institusi_lain_dijawab_404(): void
    {
        $this->institusi('A');
        $this->institusi('B');
        $this->as('B')->postJson('/api/tagihan', $this->payload())->assertCreated();

        $this->as('A')->getJson('/api/tagihan/INV-1')->assertNotFound();
        $this->as('A')->getJson('/api/mahasiswa/1001/tagihan')->assertOk()->assertJsonCount(0, 'data');
        $this->as('B')->getJson('/api/tagihan/INV-1')->assertOk();
    }

    public function test_melihat_status_dan_riwayat_transaksi_mahasiswa(): void
    {
        $a = $this->institusi('A');
        $this->as('A')->postJson('/api/tagihan', $this->payload())->assertCreated();

        $body = json_encode([
            'kode_institusi' => 'A', 'event_id' => 'evt-1', 'tipe' => 'payment.success',
            'nomor_tagihan' => 'INV-1', 'nominal' => 5_000_000, 'terjadi_at' => now()->toIso8601String(),
        ]);
        $this->call('POST', '/api/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => hash_hmac('sha256', $body, 'secret-A'),
        ], $body)->assertOk();

        $this->as('A')->getJson('/api/mahasiswa/1001/tagihan')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'lunas')
            ->assertJsonPath('data.0.transaksi.0.event_id', 'evt-1')
            ->assertJsonPath('data.0.transaksi.0.status_sesudah', 'lunas');

        $this->assertNotNull($a);
    }

    public function test_tenant_context_dibersihkan_setelah_request(): void
    {
        $this->institusi('A');
        $this->as('A')->getJson('/api/mahasiswa/1001/tagihan')->assertOk();

        $this->assertFalse(app(TenantContext::class)->has());
        $this->assertSame(0, Tagihan::withoutGlobalScopes()->count());
    }
}
