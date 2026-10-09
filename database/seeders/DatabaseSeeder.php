<?php

namespace Database\Seeders;

use App\Models\Institusi;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    private const INSTITUSI = [
        'KAMPUS_A' => 'Universitas Contoh A',
        'KAMPUS_B' => 'Institut Contoh B',
        'KAMPUS_C' => 'Politeknik Contoh C',
    ];

    /**
     * Idempotent: institusi yang sudah ada tidak diubah. Secret HMAC diambil dari env
     * HMAC_SECRET_<KODE> (dikirim terpisah); jika kosong, dibuat acak untuk lingkungan lokal.
     * API key hanya ditampilkan sekali saat institusi dibuat; yang tersimpan hanya hash-nya.
     */
    public function run(): void
    {
        foreach (self::INSTITUSI as $kode => $nama) {
            if (Institusi::where('kode', $kode)->exists()) {
                continue;
            }

            $apiKey = 'ukt_'.Str::random(40);

            Institusi::create([
                'kode' => $kode,
                'nama' => $nama,
                'webhook_secret' => env("HMAC_SECRET_{$kode}") ?: Str::random(48),
                'api_key_hash' => Institusi::hashApiKey($apiKey),
            ]);

            $this->command?->info("API key {$kode}: {$apiKey}");
        }
    }
}
