<?php

namespace App\Console\Commands;

use App\Enums\StatusTagihan;
use App\Models\Institusi;
use App\Models\Tagihan;
use App\Models\Transaksi;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class TagihanKedaluwarsakan extends Command
{
    public const TIPE = 'sistem.expired';

    protected $signature = 'tagihan:kedaluwarsakan';

    protected $description = 'Tandai tagihan belum_bayar yang melewati kedaluwarsa_at sebagai kedaluwarsa (jaring pengaman bila webhook payment.expired tidak datang)';

    public function handle(TenantContext $tenant): int
    {
        $total = 0;

        // Dijalankan per institusi agar scope tenant tetap berlaku di setiap query.
        foreach (Institusi::pluck('id') as $institusiId) {
            $tenant->set($institusiId);

            try {
                $ids = Tagihan::where('status', StatusTagihan::BelumBayar->value)
                    ->where('kedaluwarsa_at', '<=', now())
                    ->pluck('id');

                foreach ($ids as $id) {
                    $total += (int) DB::transaction(fn () => $this->kedaluwarsakan($id));
                }
            } finally {
                $tenant->clear();
            }
        }

        $this->info("{$total} tagihan ditandai kedaluwarsa.");

        return self::SUCCESS;
    }

    private function kedaluwarsakan(int $id): bool
    {
        // Kunci baris lalu cek ulang: webhook pembayaran bisa masuk di antara SELECT dan UPDATE.
        $tagihan = Tagihan::whereKey($id)->lockForUpdate()->first();
        if (! $tagihan || $tagihan->status !== StatusTagihan::BelumBayar || $tagihan->kedaluwarsa_at->isFuture()) {
            return false;
        }

        $tagihan->status = StatusTagihan::Kedaluwarsa;
        $tagihan->save();

        Transaksi::create([
            'tagihan_id' => $tagihan->id,
            'event_id' => "sistem-kedaluwarsa-{$tagihan->id}",
            'tipe' => self::TIPE,
            'status_sebelum' => StatusTagihan::BelumBayar,
            'status_sesudah' => StatusTagihan::Kedaluwarsa,
            'catatan' => 'melewati_batas_waktu',
            'terjadi_at' => now(),
        ]);

        return true;
    }
}
