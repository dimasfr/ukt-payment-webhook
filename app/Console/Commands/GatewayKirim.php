<?php

namespace App\Console\Commands;

use App\Models\Institusi;
use App\Models\Tagihan;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class GatewayKirim extends Command
{
    protected $signature = 'gateway:kirim
        {kode : Kode institusi, mis. KAMPUS_A}
        {nomor_tagihan : Nomor tagihan target}
        {tipe : payment.success atau payment.expired}
        {--nominal= : Nominal pembayaran (default: nominal tagihan)}
        {--event-id= : event_id (default: acak). Pakai nilai sama untuk menguji duplikat/retry}
        {--terjadi-at= : Waktu kejadian ISO-8601 (default: sekarang)}
        {--url=http://localhost:8000/api/webhook : URL endpoint webhook}
        {--signature-salah : Kirim dengan signature palsu}';

    protected $description = 'Mock payment gateway: kirim notifikasi webhook bertanda tangan HMAC ke endpoint kita';

    public function handle(TenantContext $tenant): int
    {
        $institusi = Institusi::where('kode', $this->argument('kode'))->first();
        if (! $institusi) {
            $this->error('Institusi tidak ditemukan.');

            return self::FAILURE;
        }

        $nominal = $this->option('nominal');
        if ($nominal === null) {
            $tenant->set($institusi->id);
            $nominal = Tagihan::where('nomor_tagihan', $this->argument('nomor_tagihan'))->value('nominal');
            $tenant->clear();
        }

        $payload = [
            'kode_institusi' => $institusi->kode,
            'event_id' => $this->option('event-id') ?: 'evt_'.Str::random(16),
            'tipe' => $this->argument('tipe'),
            'nomor_tagihan' => $this->argument('nomor_tagihan'),
            'nominal' => $nominal === null ? null : (int) $nominal,
            'terjadi_at' => $this->option('terjadi-at') ?: now()->toIso8601String(),
        ];

        $body = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $signature = $this->option('signature-salah')
            ? str_repeat('0', 64)
            : hash_hmac('sha256', $body, $institusi->webhook_secret);

        $response = Http::withBody($body, 'application/json')
            ->withHeaders(['X-Signature' => $signature])
            ->post($this->option('url'));

        $this->line($body);
        $this->info("HTTP {$response->status()}: {$response->body()}");

        return self::SUCCESS;
    }
}
