<?php

namespace App\Services;

use App\Enums\StatusTagihan;
use App\Models\Institusi;
use App\Models\Tagihan;
use App\Models\Transaksi;
use App\Models\WebhookLog;
use App\Tenancy\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class WebhookService
{
    public const TIPE_SUKSES = 'payment.success';

    public const TIPE_KEDALUWARSA = 'payment.expired';

    public function __construct(private TenantContext $tenant) {}

    /**
     * Memproses satu notifikasi gateway. Semua notifikasi dicatat di webhook_log,
     * termasuk yang ditolak.
     */
    public function handle(string $rawBody, ?string $signature, ?string $ip): WebhookResult
    {
        $payload = json_decode($rawBody, true);
        $payload = is_array($payload) ? $payload : [];

        $log = WebhookLog::create([
            'kode_institusi' => $this->str($payload['kode_institusi'] ?? null, 64),
            'event_id' => $this->str($payload['event_id'] ?? null, 64),
            'tipe' => $this->str($payload['tipe'] ?? null, 32),
            'signature' => $signature,
            'hasil' => 'diterima',
            'raw_body' => $rawBody,
            'ip' => $ip,
        ]);

        try {
            $result = $this->proses($log, $rawBody, $signature, $payload);
        } catch (\Throwable $e) {
            $log->update(['hasil' => 'error', 'keterangan' => substr($e->getMessage(), 0, 255)]);
            throw $e;
        } finally {
            $this->tenant->clear();
        }

        $log->update(['hasil' => $result->hasil, 'keterangan' => $result->keterangan]);

        return $result;
    }

    private function proses(WebhookLog $log, string $rawBody, ?string $signature, array $payload): WebhookResult
    {
        if ($payload === [] || ! is_string($payload['kode_institusi'] ?? null)) {
            return new WebhookResult(400, 'ditolak', 'payload_tidak_valid');
        }

        // Institusi tak dikenal dan signature salah dijawab sama persis agar kode institusi tidak bisa ditebak.
        $institusi = Institusi::where('kode', $payload['kode_institusi'])->first();
        if (! $institusi || ! $this->signatureValid($rawBody, $signature, $institusi->webhook_secret)) {
            return new WebhookResult(401, 'ditolak', 'signature_tidak_valid');
        }

        $log->update(['institusi_id' => $institusi->id, 'signature_valid' => true]);
        // Tenant ditentukan oleh signature yang valid, bukan klaim payload semata.
        $this->tenant->set($institusi->id);

        $validator = Validator::make($payload, [
            'event_id' => ['required', 'string', 'max:64'],
            'tipe' => ['required', 'string', 'max:32'],
            'nomor_tagihan' => ['required', 'string', 'max:64'],
            'nominal' => ['nullable', 'integer', 'min:0'],
            'terjadi_at' => ['nullable', 'date'],
        ]);
        if ($validator->fails()) {
            return new WebhookResult(422, 'ditolak', 'field_tidak_valid: '.implode(',', $validator->errors()->keys()));
        }

        if (! in_array($payload['tipe'], [self::TIPE_SUKSES, self::TIPE_KEDALUWARSA], true)) {
            // Tipe event baru dari gateway: jawab 200 agar tidak di-retry terus.
            return new WebhookResult(200, 'diabaikan', 'tipe_event_tidak_dikenal');
        }

        if ($payload['tipe'] === self::TIPE_SUKSES && ! isset($payload['nominal'])) {
            return new WebhookResult(422, 'ditolak', 'field_tidak_valid: nominal');
        }

        try {
            return DB::transaction(fn () => $this->terapkan($payload));
        } catch (UniqueConstraintViolationException) {
            // Dua pengiriman event_id yang sama berbarengan: yang kalah balapan = duplikat.
            return new WebhookResult(200, 'duplikat');
        }
    }

    private function terapkan(array $payload): WebhookResult
    {
        // Scope tenant otomatis membatasi pencarian ke institusi yang signature-nya valid.
        $tagihan = Tagihan::where('nomor_tagihan', $payload['nomor_tagihan'])->lockForUpdate()->first();
        if (! $tagihan) {
            return new WebhookResult(404, 'ditolak', 'tagihan_tidak_ditemukan');
        }

        if (Transaksi::where('event_id', $payload['event_id'])->exists()) {
            return new WebhookResult(200, 'duplikat');
        }

        $sebelum = $tagihan->status;
        $nominal = $payload['nominal'] ?? null;
        $terjadiAt = isset($payload['terjadi_at']) ? Carbon::parse($payload['terjadi_at']) : null;
        $catatan = null;
        $hasil = 'diproses';

        if ($payload['tipe'] === self::TIPE_SUKSES) {
            if ($sebelum === StatusTagihan::Lunas) {
                $catatan = 'pembayaran_ganda';
                $hasil = 'diabaikan';
            } elseif ((int) $nominal !== $tagihan->nominal) {
                $catatan = 'nominal_tidak_sesuai';
                $hasil = 'anomali';
            } else {
                $catatan = $sebelum === StatusTagihan::Kedaluwarsa ? 'dibayar_setelah_kedaluwarsa' : null;
                $tagihan->status = StatusTagihan::Lunas;
                $tagihan->dibayar_at = $terjadiAt ?? now();
            }
        } else { // payment.expired
            if ($sebelum === StatusTagihan::Lunas) {
                $catatan = 'kedaluwarsa_setelah_lunas';
                $hasil = 'diabaikan';
            } elseif ($sebelum === StatusTagihan::Kedaluwarsa) {
                $catatan = 'sudah_kedaluwarsa';
                $hasil = 'diabaikan';
            } else {
                $tagihan->status = StatusTagihan::Kedaluwarsa;
            }
        }

        $tagihan->save();

        // Event yang diabaikan/anomali tetap dicatat agar riwayat lengkap dan idempoten.
        Transaksi::create([
            'tagihan_id' => $tagihan->id,
            'event_id' => $payload['event_id'],
            'tipe' => $payload['tipe'],
            'nominal' => $nominal,
            'status_sebelum' => $sebelum,
            'status_sesudah' => $tagihan->status,
            'catatan' => $catatan,
            'terjadi_at' => $terjadiAt,
        ]);

        return new WebhookResult(200, $hasil, $catatan);
    }

    private function signatureValid(string $rawBody, ?string $signature, string $secret): bool
    {
        if (! $signature) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawBody, $secret), strtolower(trim($signature)));
    }

    private function str(mixed $value, int $max): ?string
    {
        return is_string($value) ? substr($value, 0, $max) : null;
    }
}
