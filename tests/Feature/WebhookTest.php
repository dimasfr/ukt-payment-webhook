<?php

namespace Tests\Feature;

use App\Enums\StatusTagihan;
use App\Models\Institusi;
use App\Models\Tagihan;
use App\Models\Transaksi;
use App\Models\WebhookLog;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebhookTest extends TestCase
{
    use RefreshDatabase;

    private Institusi $a;

    private Institusi $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->institusi('A');
        $this->b = $this->institusi('B');
    }

    private function institusi(string $kode): Institusi
    {
        return Institusi::create([
            'kode' => $kode,
            'nama' => "Kampus {$kode}",
            'webhook_secret' => "secret-{$kode}",
            'api_key_hash' => Institusi::hashApiKey("key-{$kode}"),
        ]);
    }

    private function tagihan(Institusi $i, string $nomor = 'INV-1', int $nominal = 5_000_000, array $extra = []): Tagihan
    {
        app(TenantContext::class)->set($i->id);
        $t = Tagihan::create($extra + [
            'nomor_tagihan' => $nomor, 'nim' => '1001', 'semester' => '2026/1',
            'nominal' => $nominal, 'kedaluwarsa_at' => now()->addDays(7),
        ]);
        app(TenantContext::class)->clear();

        return $t;
    }

    private function kirim(array $payload, ?string $secret = null, ?string $signature = null)
    {
        $body = json_encode($payload);
        $signature ??= hash_hmac('sha256', $body, $secret ?? 'secret-'.$payload['kode_institusi']);

        return $this->call('POST', '/api/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SIGNATURE' => $signature,
        ], $body);
    }

    private function event(string $tipe, string $event = 'evt-1', string $nomor = 'INV-1', ?int $nominal = 5_000_000, string $kode = 'A'): array
    {
        return [
            'kode_institusi' => $kode, 'event_id' => $event, 'tipe' => $tipe,
            'nomor_tagihan' => $nomor, 'nominal' => $nominal, 'terjadi_at' => now()->toIso8601String(),
        ];
    }

    private function statusTagihan(Institusi $i, string $nomor = 'INV-1'): StatusTagihan
    {
        app(TenantContext::class)->set($i->id);
        $status = Tagihan::where('nomor_tagihan', $nomor)->firstOrFail()->status;
        app(TenantContext::class)->clear();

        return $status;
    }

    public function test_payment_success_membuat_tagihan_lunas_dan_mencatat_transaksi(): void
    {
        $this->tagihan($this->a);

        $this->kirim($this->event('payment.success'))->assertOk()->assertJson(['hasil' => 'diproses']);

        $this->assertSame(StatusTagihan::Lunas, $this->statusTagihan($this->a));
        $this->assertSame(1, Transaksi::withoutGlobalScopes()->count());
        $this->assertDatabaseHas('webhook_log', ['event_id' => 'evt-1', 'hasil' => 'diproses', 'signature_valid' => true]);
    }

    public function test_payment_expired_membuat_tagihan_kedaluwarsa(): void
    {
        $this->tagihan($this->a);

        $this->kirim($this->event('payment.expired'))->assertOk();

        $this->assertSame(StatusTagihan::Kedaluwarsa, $this->statusTagihan($this->a));
    }

    public function test_event_duplikat_tidak_menggandakan_efek(): void
    {
        $this->tagihan($this->a);

        $this->kirim($this->event('payment.success'))->assertOk();
        $this->kirim($this->event('payment.success'))->assertOk()->assertJson(['hasil' => 'duplikat']);

        $this->assertSame(1, Transaksi::withoutGlobalScopes()->count());
        $this->assertSame(2, WebhookLog::count());
    }

    public function test_signature_salah_ditolak_tetapi_tetap_dicatat(): void
    {
        $this->tagihan($this->a);

        $this->kirim($this->event('payment.success'), signature: str_repeat('0', 64))->assertStatus(401);

        $this->assertSame(StatusTagihan::BelumBayar, $this->statusTagihan($this->a));
        $this->assertDatabaseHas('webhook_log', ['kode_institusi' => 'A', 'hasil' => 'ditolak', 'signature_valid' => false]);
    }

    public function test_signature_dari_secret_institusi_lain_ditolak(): void
    {
        $this->tagihan($this->a);

        // Ditandatangani dengan secret B tetapi mengaku institusi A.
        $this->kirim($this->event('payment.success'), secret: 'secret-B')->assertStatus(401);

        $this->assertSame(StatusTagihan::BelumBayar, $this->statusTagihan($this->a));
    }

    public function test_institusi_tidak_dikenal_dijawab_sama_dengan_signature_salah(): void
    {
        $this->kirim($this->event('payment.success', kode: 'ZZZ'), secret: 'apa-saja')
            ->assertStatus(401)->assertJson(['hasil' => 'ditolak', 'keterangan' => 'signature_tidak_valid']);

        $this->assertDatabaseHas('webhook_log', ['kode_institusi' => 'ZZZ', 'hasil' => 'ditolak']);
    }

    public function test_webhook_tidak_bisa_mengubah_tagihan_institusi_lain(): void
    {
        $this->tagihan($this->a, 'INV-1');
        $this->tagihan($this->b, 'INV-1'); // nomor sama di institusi berbeda

        $this->kirim($this->event('payment.success', kode: 'B'))->assertOk();

        $this->assertSame(StatusTagihan::Lunas, $this->statusTagihan($this->b));
        $this->assertSame(StatusTagihan::BelumBayar, $this->statusTagihan($this->a));
    }

    public function test_nomor_tagihan_milik_institusi_lain_tidak_ditemukan(): void
    {
        $this->tagihan($this->b, 'INV-ONLY-B');

        $this->kirim($this->event('payment.success', nomor: 'INV-ONLY-B', kode: 'A'))
            ->assertStatus(404);

        $this->assertSame(StatusTagihan::BelumBayar, $this->statusTagihan($this->b, 'INV-ONLY-B'));
    }

    public function test_event_id_yang_sama_di_institusi_berbeda_bukan_duplikat(): void
    {
        $this->tagihan($this->a);
        $this->tagihan($this->b);

        $this->kirim($this->event('payment.success', event: 'evt-X', kode: 'A'))->assertJson(['hasil' => 'diproses']);
        $this->kirim($this->event('payment.success', event: 'evt-X', kode: 'B'))->assertJson(['hasil' => 'diproses']);
    }

    public function test_pembayaran_setelah_kedaluwarsa_tetap_lunas_dengan_catatan(): void
    {
        $this->tagihan($this->a);
        $this->kirim($this->event('payment.expired', 'evt-1'))->assertOk();

        $this->kirim($this->event('payment.success', 'evt-2'))->assertOk();

        $this->assertSame(StatusTagihan::Lunas, $this->statusTagihan($this->a));
        $this->assertDatabaseHas('transaksi', ['event_id' => 'evt-2', 'catatan' => 'dibayar_setelah_kedaluwarsa']);
    }

    public function test_expired_setelah_lunas_diabaikan(): void
    {
        $this->tagihan($this->a);
        $this->kirim($this->event('payment.success', 'evt-1'))->assertOk();

        $this->kirim($this->event('payment.expired', 'evt-2'))->assertOk()->assertJson(['hasil' => 'diabaikan']);

        $this->assertSame(StatusTagihan::Lunas, $this->statusTagihan($this->a));
    }

    public function test_pembayaran_ganda_tidak_mengubah_status(): void
    {
        $this->tagihan($this->a);
        $this->kirim($this->event('payment.success', 'evt-1'))->assertOk();

        $this->kirim($this->event('payment.success', 'evt-2'))->assertOk()
            ->assertJson(['hasil' => 'diabaikan', 'keterangan' => 'pembayaran_ganda']);
    }

    public function test_nominal_tidak_sesuai_tidak_melunasi_tagihan(): void
    {
        $this->tagihan($this->a, nominal: 5_000_000);

        $this->kirim($this->event('payment.success', nominal: 1_000_000))
            ->assertOk()->assertJson(['hasil' => 'anomali']);

        $this->assertSame(StatusTagihan::BelumBayar, $this->statusTagihan($this->a));
        $this->assertDatabaseHas('transaksi', ['event_id' => 'evt-1', 'catatan' => 'nominal_tidak_sesuai']);
    }

    public function test_tipe_event_tidak_dikenal_dijawab_200_dan_dicatat(): void
    {
        $this->tagihan($this->a);

        $this->kirim($this->event('payment.refunded'))->assertOk()->assertJson(['hasil' => 'diabaikan']);

        $this->assertDatabaseHas('webhook_log', ['tipe' => 'payment.refunded', 'hasil' => 'diabaikan']);
    }

    public function test_payload_bukan_json_ditolak_dan_dicatat(): void
    {
        $this->call('POST', '/api/webhook', [], [], [], ['HTTP_ACCEPT' => 'application/json'], 'bukan json')
            ->assertStatus(400);

        $this->assertDatabaseHas('webhook_log', ['hasil' => 'ditolak', 'raw_body' => 'bukan json']);
    }
}
