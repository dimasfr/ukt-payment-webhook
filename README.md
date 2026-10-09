# SEVIMA UKT Payment Webhook

Backend multi-institusi (Laravel 12 + PostgreSQL 17) untuk mengelola tagihan UKT dan menerima notifikasi
pembayaran dari payment gateway lewat webhook ber-HMAC. Proyek tes teknis M2.

## Menjalankan

Prasyarat: Docker + Docker Compose.

```bash
cp .env.example .env
# (opsional) isi HMAC_SECRET_KAMPUS_A/B/C di .env dengan secret yang dikirim terpisah.
# Jika kosong, seeder membuat secret acak untuk lokal.
docker compose up --build
```

Compose menjalankan: `app` (http://localhost:8000, otomatis `composer install`, migrasi, dan seed),
`scheduler` (jadwal Laravel), dan `db` (PostgreSQL 17, port host 5433). Database `ukt_payment_test`
dibuat otomatis untuk test.

Seeder membuat 3 institusi (`KAMPUS_A`, `KAMPUS_B`, `KAMPUS_C`) dan **mencetak API key masing-masing
sekali saja** di log `app` (`docker compose logs app | grep "API key"`). Hanya hash yang tersimpan.
Untuk membuat ulang dari nol: `docker compose exec app php artisan migrate:fresh --seed`.

## Test

```bash
docker compose exec app php artisan test
```

Test memakai database terpisah (`ukt_payment_test`) sehingga data dev tidak tersentuh. Mencakup isolasi
antar-institusi, verifikasi HMAC, idempotensi, dan aturan status.

## Mencoba end-to-end

```bash
KEY=ukt_xxx   # API key KAMPUS_A dari log seeder

# 1. Buat tagihan
curl -X POST localhost:8000/api/tagihan -H "X-Api-Key: $KEY" -H 'Accept: application/json' \
  -H 'Content-Type: application/json' \
  -d '{"nomor_tagihan":"INV-100","nim":"2201","semester":"2026/1","nominal":4500000,"kedaluwarsa_at":"2026-12-31T00:00:00Z"}'

# 2. Mock gateway mengirim pembayaran sukses (ditandatangani dengan secret institusi dari DB)
docker compose exec app php artisan gateway:kirim KAMPUS_A INV-100 payment.success

# 3. Lihat status + riwayat transaksi
curl localhost:8000/api/mahasiswa/2201/tagihan -H "X-Api-Key: $KEY" -H 'Accept: application/json'
```

### Mock gateway

`php artisan gateway:kirim {kode} {nomor_tagihan} {tipe} [opsi]`

| Opsi | Fungsi |
|---|---|
| `tipe` = `payment.success` / `payment.expired` | jenis event |
| `--event-id=evt-1` | pakai nilai sama dua kali untuk menguji duplikat/retry |
| `--nominal=1000` | uji nominal tidak sesuai (default: nominal tagihan) |
| `--terjadi-at=2026-10-01T10:00:00Z` | waktu kejadian |
| `--signature-salah` | kirim signature palsu (harus 401) |
| `--url=...` | endpoint tujuan (default `http://localhost:8000/api/webhook`) |

### Format webhook

`POST /api/webhook`, header `X-Signature` = hex `HMAC-SHA256(raw_body, secret_institusi)`:

```json
{
  "kode_institusi": "KAMPUS_A",
  "event_id": "evt_abc123",
  "tipe": "payment.success",
  "nomor_tagihan": "INV-100",
  "nominal": 4500000,
  "terjadi_at": "2026-10-09T10:00:00Z"
}
```

## API

Spesifikasi lengkap: [`docs/openapi.yaml`](docs/openapi.yaml) (OpenAPI 3.0; buka di Swagger Editor).

| Endpoint | Auth | Fungsi |
|---|---|---|
| `POST /api/tagihan` | `X-Api-Key` | buat tagihan |
| `GET /api/tagihan/{nomor}` | `X-Api-Key` | status + riwayat satu tagihan |
| `GET /api/mahasiswa/{nim}/tagihan` | `X-Api-Key` | semua tagihan + riwayat seorang mahasiswa |
| `POST /api/webhook` | `X-Signature` | notifikasi gateway |

## Aturan status (ringkas)

| Kondisi | Hasil |
|---|---|
| `payment.success`, nominal sesuai | `lunas` |
| `payment.success` setelah `kedaluwarsa` | tetap `lunas`, catatan `dibayar_setelah_kedaluwarsa` |
| `payment.success`, nominal tidak sesuai | status tidak berubah, `anomali` |
| `payment.success` pada tagihan sudah `lunas` | diabaikan (`pembayaran_ganda`) |
| `payment.expired` pada `belum_bayar` | `kedaluwarsa` |
| `payment.expired` pada `lunas` | diabaikan (`lunas` final) |
| `event_id` sama diterima lagi | `duplikat`, 200, tanpa efek |
| Signature salah / institusi tak dikenal | 401, tetap tercatat di `webhook_log` |
| Lewat `kedaluwarsa_at` tanpa webhook | disapu `tagihan:kedaluwarsakan` tiap menit |

Detail alasan ada di [`DECISIONS.md`](DECISIONS.md).

## Asumsi

- Konsumen API adalah **sistem kampus** (server-to-server), bukan mahasiswa. Tidak ada login mahasiswa;
  pembatasan "mahasiswa hanya melihat tagihannya" menjadi tanggung jawab portal kampus.
- Format payload webhook (di atas) ditentukan oleh kami karena brief tidak mengaturnya.
- Satu mahasiswa memiliki satu tagihan per semester per institusi (format semester `YYYY/1` atau `YYYY/2`).
- Gateway menyediakan `event_id` stabil antar-retry dan menjawab 200 sebagai tanda sukses.
- Nominal dalam rupiah bulat. Pengembalian dana (refund) di luar cakupan.
- Secret HMAC dan API key tidak disimpan di repo; secret dienkripsi di database dengan `APP_KEY`.

## Struktur

- `app/Tenancy` — konteks tenant, scope global fail-closed, trait `BelongsToInstitusi`
- `app/Services/WebhookService.php` — verifikasi, idempotensi, aturan status
- `app/Console/Commands` — `gateway:kirim` (mock gateway), `tagihan:kedaluwarsakan`
- `CLAUDE.md`, `DECISIONS.md`, `AI_NOTES.md` — konteks AI, keputusan, refleksi pairing
