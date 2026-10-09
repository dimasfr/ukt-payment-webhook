# Keputusan Teknis

## 1. Isolasi data antar-institusi: global scope fail-closed + FK komposit

Konteks  : Satu database melayani banyak kampus. Satu query lupa filter `institusi_id` = kebocoran data.

Opsi     : (a) filter manual di tiap query; (b) global scope Eloquent; (c) database/schema per tenant;
           (d) Row Level Security PostgreSQL.

Keputusan : (b) `InstitusiScope` + `TenantContext`. Tanpa context, query melempar exception (fail-closed),
            bukan mengembalikan semua data. `institusi_id` saat create selalu dari context, bukan input.
            Di level DB, `transaksi` memakai FK komposit `(institusi_id, tagihan_id)` ke `tagihan`
            sehingga data tidak bisa menyilang institusi walaupun ada bug aplikasi. Akses lintas institusi
            dijawab 404 agar keberadaan data tidak bocor.

Konsekuensi : Kode di luar request (seeder, job) wajib set context secara eksplisit. RLS ditunda karena
            menambah kompleksitas koneksi/role untuk skala tes ini; bisa ditambahkan sebagai lapis kedua.

## 2. Autentikasi API: API key per institusi

Konteks  : Brief mewajibkan pengguna hanya mengakses data institusinya, tanpa menentukan mekanisme auth.

Opsi     : (a) API key per institusi; (b) Sanctum dengan user per institusi; (c) JWT.

Keputusan : (a). Key acak, disimpan hanya sebagai hash SHA-256; `institusi_id` diturunkan dari key.
            Asumsi: konsumen API adalah sistem kampus (server-to-server), bukan end-user.

Konsekuensi : Tidak ada peran/pengguna individual. Rotasi key = ganti hash di tabel `institusi`.

## 3. Idempotensi webhook: unique `(institusi_id, event_id)`

Konteks  : Gateway melakukan retry dan bisa mengirim event yang sama berkali-kali.

Opsi     : (a) cek-lalu-tulis di aplikasi; (b) unique constraint DB + transaksi.

Keputusan : (b). Event dengan `event_id` yang sudah ada dijawab 200 tanpa efek ganda dan dicatat
            sebagai `duplikat` di `webhook_log`. Status diubah di dalam satu DB transaction dengan
            row lock pada tagihan.

Konsekuensi : Gateway harus menyediakan `event_id` yang stabil antar-retry.

## 4. Aturan status tagihan untuk webhook yang tidak ideal

Konteks  : Di dunia nyata notifikasi bisa terlambat, tidak berurutan, atau nominalnya tidak cocok.

Keputusan :
- `lunas` bersifat final; `payment.expired` yang datang sesudahnya diabaikan (dicatat `diabaikan`).
- `payment.success` setelah tagihan `kedaluwarsa` tetap diterima sebagai `lunas` (uang sudah masuk),
  ditandai `dibayar_setelah_kedaluwarsa` di `transaksi` untuk ditinjau.
- Nominal pembayaran tidak sama dengan nominal tagihan: status TIDAK berubah, dicatat sebagai anomali.
- Signature salah / institusi tidak dikenal: ditolak (401) tetapi tetap dicatat di `webhook_log`.
- Bila `payment.expired` tidak pernah datang, command terjadwal `tagihan:kedaluwarsakan` (tiap menit)
  menandai tagihan `belum_bayar` yang lewat `kedaluwarsa_at` sebagai `kedaluwarsa`, agar status tidak
  menggantung. Baris dikunci lalu dicek ulang sehingga tidak menimpa webhook pembayaran yang bersamaan,
  dan perubahan dicatat sebagai transaksi `sistem.expired` (idempoten).

Alternatif : menolak pembayaran terlambat (risiko mahasiswa membayar tetapi tidak lunas); atau hanya
            mengandalkan webhook untuk kedaluwarsa (status bisa salah bila webhook hilang).

Konsekuensi : Anomali butuh tinjauan manual; belum ada alur refund otomatis (di luar cakupan).

## 5. Nominal sebagai integer rupiah

Konteks  : Float rawan selisih pembulatan pada pencocokan nominal pembayaran.

Keputusan : Simpan `nominal` sebagai `unsigned bigint` rupiah; tidak ada pecahan.

Konsekuensi : Tidak mendukung mata uang berpecahan.
