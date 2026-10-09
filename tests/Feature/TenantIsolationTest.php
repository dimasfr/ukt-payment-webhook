<?php

namespace Tests\Feature;

use App\Models\Institusi;
use App\Models\Tagihan;
use App\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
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

    private function tagihan(Institusi $institusi, string $nomor = 'INV-001', string $nim = '1001'): Tagihan
    {
        app(TenantContext::class)->set($institusi->id);

        return Tagihan::create([
            'nomor_tagihan' => $nomor,
            'nim' => $nim,
            'semester' => '2026/1',
            'nominal' => 5_000_000,
            'kedaluwarsa_at' => now()->addDays(7),
        ]);
    }

    public function test_query_hanya_mengembalikan_data_institusi_aktif(): void
    {
        $a = $this->institusi('A');
        $b = $this->institusi('B');
        $this->tagihan($a, 'INV-A');
        $this->tagihan($b, 'INV-B');

        app(TenantContext::class)->set($a->id);

        $this->assertSame(['INV-A'], Tagihan::pluck('nomor_tagihan')->all());
    }

    public function test_tagihan_institusi_lain_tidak_bisa_ditemukan_lewat_id(): void
    {
        $a = $this->institusi('A');
        $b = $this->institusi('B');
        $milikB = $this->tagihan($b);

        app(TenantContext::class)->set($a->id);

        $this->assertNull(Tagihan::find($milikB->id));
    }

    public function test_query_tanpa_tenant_context_ditolak(): void
    {
        $this->tagihan($this->institusi('A'));
        app(TenantContext::class)->clear();

        $this->expectException(LogicException::class);
        Tagihan::count();
    }

    public function test_institusi_id_diambil_dari_context_bukan_input(): void
    {
        $a = $this->institusi('A');
        $b = $this->institusi('B');
        app(TenantContext::class)->set($a->id);

        $tagihan = Tagihan::create([
            'institusi_id' => $b->id, // diabaikan
            'nomor_tagihan' => 'INV-X',
            'nim' => '1',
            'semester' => '2026/1',
            'nominal' => 1000,
            'kedaluwarsa_at' => now()->addDay(),
        ]);

        $this->assertSame($a->id, $tagihan->institusi_id);
    }

    public function test_nomor_tagihan_boleh_sama_di_institusi_berbeda_tapi_unik_dalam_satu_institusi(): void
    {
        $a = $this->institusi('A');
        $b = $this->institusi('B');

        $this->tagihan($a, 'INV-001');
        $this->tagihan($b, 'INV-001'); // boleh

        $this->expectException(QueryException::class);
        $this->tagihan($a, 'INV-001', '2002'); // duplikat dalam institusi yang sama
    }
}
