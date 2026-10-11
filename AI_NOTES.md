# AI Notes

> Dikerjakan lewat pairing dengan Claude Code (Sonnet 5.5).

## Bagian yang dikerjakan bersama AI

Pembagian peran: saya memutuskan arah dan menyetujui keputusan desain; AI menulis kode, test, dan
dokumen, lalu hasilnya saya periksa lewat test otomatis dan demo mock gateway.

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

## Contoh saran AI yang saya tolak/koreksi, dan alasannya

- Bug import `TenantContext` yang hilang di `AppServiceProvider` membuat semua test gagal. AI sempat
  menduga masalahnya ada di binding `scoped`; dugaan itu keliru, dan akar masalahnya (import yang hilang)
  baru ketemu lewat debug langsung.
- Status HTTP untuk signature webhook yang salah. Implementasi AI menjawab 401 (dicatat di `DECISIONS.md`
  #4). Dari pengalaman webhook Midtrans di proyek lain, saya terbiasa menjawab 200 untuk signature
  salah agar gateway tidak melakukan retry berulang. Setelah membandingkan keduanya, 401 saya pertahankan
  karena memudahkan mendeteksi salah konfigurasi secret dan semua percobaan tetap tercatat di
  `webhook_log`. Risikonya: gateway yang meretry tanpa batas. Ini trade-off yang sadar, bukan kelalaian.
- Pembayaran yang datang setelah tagihan kedaluwarsa. Opsi menolaknya (tercatat sebagai alternatif di
  `DECISIONS.md` #4) tidak saya ambil: uang sudah masuk, dan menolaknya berarti mahasiswa membayar tetapi
  tagihannya tidak lunas sehingga tidak bisa mengisi KRS. Saya memilih tetap menandainya `lunas` dengan
  catatan `dibayar_setelah_kedaluwarsa` agar bisa ditinjau manual. Ini keputusan bisnis saya, bukan default AI.

## Bagian yang saya kerjakan tanpa AI, dan alasannya

Di luar alur bisnis, hampir seluruh implementasi (kode Laravel, migrasi, test, dokumen) ditulis AI. Yang
saya putuskan sendiri adalah alur bisnisnya: aturan status tagihan, perlakuan pembayaran terlambat,
nominal tidak cocok, event duplikat, dan model autentikasi per institusi (lihat `DECISIONS.md`).

Alasannya: aturan bisnis menentukan akurasi status tagihan, yang pada akhirnya menentukan boleh-tidaknya
mahasiswa mengisi KRS, jadi keputusan itu tidak saya serahkan. Untuk implementasi di Laravel saya
mengandalkan AI karena stack ini baru bagi saya (lihat refleksi di bawah).

## Kalau mengulang dari awal, apa yang akan saya ubah

- Memverifikasi lingkungan test (DB mana yang dipakai) sebelum menulis test pertama, bukan setelah gagal.
- Menulis test webhook (duplikat, urutan terbalik, terlambat) lebih dulu, baru implementasi.
- Memutuskan sejak awal cara kedaluwarsa tagihan terjadi (webhook saja vs. penyapu terjadwal).
- Menambah CI sejak commit pertama.
- Menambah pemulihan webhook yang terlewat dengan menarik status ke gateway (seperti di proyek Midtrans
  saya); saat ini hanya ada penyapu kedaluwarsa, dan gateway mock belum punya endpoint status.
- Menambah guard replay pada `terjadi_at`, dan kebijakan retensi untuk `raw_body` di `webhook_log`.
- Mempertimbangkan RLS PostgreSQL sebagai lapis kedua isolasi tenant (ditunda di `DECISIONS.md` #1).

## Refleksi pribadi

- saya terbiasa dengan JavaScript (Express/NestJS) dan sudah pernah mengintegrasikan
  webhook pihak ketiga (Midtrans) di proyek lain, jadi pola webhook (verifikasi signature, idempotensi,
  retry, event tidak berurutan) bukan hal baru. Yang baru adalah Laravel/Eloquent dan multi-tenancy
  berbasis `institusi_id`. Karena itu fokus saya ada di keputusan alur, sementara pemahaman saya atas
  kode Laravel-nya masih lebih dangkal daripada pemahaman saya atas alur bisnisnya. Saya menutup celah
  itu dengan menelusuri alur request (route, controller, service, model) dan memetakannya ke konsep
  NestJS yang sudah saya kenal.
