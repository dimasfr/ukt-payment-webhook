# AI Notes

> **DRAF** — bagian bertanda `TODO(Dimas)` harus ditulis/diperiksa sendiri sebelum dikumpulkan.
> Isi yang sudah ada diambil dari riwayat pairing dengan Claude Code (Sonnet 5.5).

## Bagian yang dikerjakan bersama AI

Pembagian peran: saya memutuskan arah dan menyetujui keputusan desain; AI menulis draf kode, test, dan
dokumen, lalu saya tinjau.

- Scaffold Laravel 12 + Docker Compose (PostgreSQL 17, scheduler), `CLAUDE.md` awal.
- Skema database dan migrasi (`institusi`, `tagihan`, `transaksi`, `webhook_log`), termasuk FK komposit
  agar `transaksi` tidak bisa menunjuk tagihan institusi lain.
- Lapisan tenancy (`TenantContext`, `InstitusiScope`, trait `BelongsToInstitusi`) dengan perilaku fail-closed.
- `WebhookService` (verifikasi HMAC, idempotensi, aturan status), middleware API key, endpoint tagihan.
- Mock gateway (`gateway:kirim`), penyapu kedaluwarsa (`tagihan:kedaluwarsakan`).
- 32 test otomatis, README, OpenAPI, draf `DECISIONS.md`.

Keputusan yang saya setujui secara eksplisit sebelum AI menulis kodenya:
API key per institusi, pembayaran setelah kedaluwarsa tetap diterima sebagai `lunas`, nominal tidak cocok
tidak melunasi, event duplikat idempoten, `lunas` bersifat final, penyapu kedaluwarsa terjadwal.

## Satu contoh saran AI yang saya tolak/koreksi, dan alasannya

TODO(Dimas): tulis satu contoh nyata dari sudut pandang Anda. Kandidat dari sesi ini (pilih yang memang
Anda alami / setujui koreksinya, jangan klaim yang tidak terjadi):

- AI awalnya menjalankan test dengan konfigurasi yang ternyata memakai database dev; `RefreshDatabase`
  menghapus data dev. Penyebab: `env_file: .env` di Compose membuat `DB_DATABASE` menjadi env asli
  container sehingga `phpunit.xml` tidak bisa menimpanya. Koreksi: hapus `env_file`, tambah `force="true"`,
  dan verifikasi ulang bahwa DB dev tidak tersentuh. (Ditemukan lewat verifikasi, bukan dari saran AI.)
- AI mengusulkan `php artisan serve` di Compose; ternyata mengabaikan env container (konek ke
  `127.0.0.1:5433`). Diganti `php -S`.
- Bug import `TenantContext` yang hilang di `AppServiceProvider` membuat semua test gagal; AI sempat
  mencurigai binding `scoped` sebelum akar masalahnya (import) ditemukan lewat debug langsung.
- Dari sisi saya: TODO(Dimas) — saran AI lain yang Anda tolak (mis. desain, nama, cakupan fitur) beserta alasannya.

## Bagian yang saya kerjakan tanpa AI, dan alasannya

TODO(Dimas): isi dengan jujur. Contoh pertanyaan pemandu: bagian mana yang Anda tulis/ubah sendiri
(mis. keputusan bisnis, pemilihan aturan status, review akhir)? Mengapa tidak diserahkan ke AI
(mis. butuh pemahaman domain kampus, risiko keamanan, ingin memahami penuh untuk wawancara)?

## Kalau mengulang dari awal, apa yang akan saya ubah

- Memverifikasi lingkungan test (DB mana yang dipakai) sebelum menulis test pertama, bukan setelah gagal.
- Menulis test webhook (duplikat, urutan terbalik, terlambat) lebih dulu, baru implementasi.
- Memutuskan sejak awal cara kedaluwarsa tagihan terjadi (webhook saja vs. penyapu terjadwal).
- Menambah CI sejak commit pertama.
- TODO(Dimas): tambahkan refleksi pribadi.
