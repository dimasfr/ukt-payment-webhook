# Project: SEVIMA UKT Payment Webhook

## Deskripsi singkat
Backend multi-institusi (kampus) untuk mengelola tagihan UKT per mahasiswa per semester dan menerima
notifikasi pembayaran dari payment gateway lewat webhook. Status tagihan menentukan apakah mahasiswa
boleh mengisi KRS, jadi harus akurat. Brief asli ada di `docs/`.

## Stack dan cara menjalankan
- PHP 8.3 (container) / Laravel 12, PostgreSQL 17, Docker Compose.
- Jalankan: `cp .env.example .env && docker compose up --build` (API di http://localhost:8000).
- Test: `docker compose run --rm app php artisan test`.
- PHP lokal tidak punya ekstensi `pgsql`; semua perintah yang menyentuh DB dijalankan lewat container.

## Arsitektur singkat
- Controller tipis, logika bisnis di `app/Services`, akses data lewat model Eloquent.
- Tabel inti: `institusi`, `tagihan`, `transaksi`, `webhook_log` (audit semua notifikasi masuk).
- Mock payment gateway: perintah artisan yang menandatangani payload dan memanggil endpoint webhook.

## Aturan bisnis penting (termasuk multi-institusi)
- Semua data tenant punya `institusi_id`; satu database dipakai banyak kampus.
- **Setiap query data tenant wajib ter-scope ke `institusi_id` pengguna.** Akses lintas institusi harus
  menghasilkan 404 (bukan 403) agar keberadaan data tidak bocor.
- Nomor tagihan unik per institusi: unique `(institusi_id, nomor_tagihan)`, bukan unik global.
- Setiap institusi punya secret HMAC sendiri. Webhook membawa kode institusi dan header `X-Signature`
  (HMAC-SHA256 atas raw body), diverifikasi dengan secret institusi tersebut, dengan perbandingan
  constant-time (`hash_equals`).
- Status tagihan: `belum_bayar`, `lunas`, `kedaluwarsa`. Harus mencerminkan kondisi pembayaran sebenarnya.
- Webhook harus tahan kondisi dunia nyata: duplikat/retry, event tidak berurutan, event terlambat
  (bayar setelah kedaluwarsa), nominal tidak cocok. Setiap keputusan dicatat di `DECISIONS.md`.
- Semua notifikasi yang diterima (termasuk yang signature-nya gagal) dicatat di `webhook_log`.

## Konvensi kode
- PSR-12 (`vendor/bin/pint`), tipe eksplisit, nama domain memakai bahasa Indonesia (tagihan, institusi).
- Nominal uang disimpan sebagai integer rupiah, bukan float.
- Perubahan status + pencatatan transaksi dilakukan dalam satu DB transaction.
- Commit kecil dan bermakna; test menyertai logika bisnis, termasuk isolasi antar-institusi.

## Hal yang tidak boleh dilakukan AI
- Jangan menulis secret HMAC (atau kredensial apa pun) di repo, seed, test fixture, atau dokumentasi.
  Secret datang dari environment / dikirim terpisah; seed memakai nilai dummy dari env.
- Jangan membuat query data tenant tanpa scope `institusi_id`, dan jangan memakai `withoutGlobalScopes`
  kecuali untuk lookup institusi di webhook dengan komentar alasannya.
- Jangan memverifikasi signature atas body yang sudah di-parse ulang; gunakan raw body.
- Jangan membandingkan signature dengan `==`.
- Jangan menambah dependensi besar atau mengubah keputusan di `DECISIONS.md` tanpa persetujuan.
- Jangan commit `.env`, dump database, atau melewati hook/test yang gagal.
