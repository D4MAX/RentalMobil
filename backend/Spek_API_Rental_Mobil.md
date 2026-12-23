# Spesifikasi API: Sistem Rental Mobil

**Versi:** 1.4 (mengikuti PRD Sistem V8 dan flowchart V22) · **Teknologi:** Laravel REST API + Sanctum · **Basis URL:** `/api/v1`

Dokumen ini menggantikan `openapi.yaml` dan `mock-server.php` yang lama. Keduanya sudah usang (masih ada pemesanan manual admin, status `disetujui`, dan denda 50%).

## 1. Konvensi

- **Format:** JSON (`Content-Type: application/json`). Unggah berkas memakai `multipart/form-data`.
- **Autentikasi:** `Authorization: Bearer {token}` (Sanctum). Tiap token membawa peran `user` atau `admin`.
- **Penamaan:** snake_case, mengikuti nama kolom di ERD (mis. `plat_nomor`, `tgl_mulai`, `jam_serah`).
- **Tanggal dan jam:** tanggal `YYYY-MM-DD`, jam `HH:mm`, waktu lengkap ISO 8601 zona Asia/Jakarta. Uang berupa bilangan bulat rupiah.
- **Bentuk respons sukses** (semua endpoint JSON di `/api`, urutan kunci tetap):
  ```json
  {"status": "berhasil", "message": "Data berhasil ditemukan", "data": ...}
  ```
  Daftar: `{"status", "message", "data": [...], "meta": {"page", "per_page", "total"}}` (bawaan 10 per halaman, parameter `page` dan `per_page`). Aksi tanpa data (logout, hapus, verifikasi email) hanya memuat `status` dan `message`. Contoh respons di bagian lain ditulis ringkas (hanya `data`); `status` dan `message` selalu ada.
- **Pesan sukses:** bila controller mengirim pesan khusus (mis. "Kata sandi berhasil diganti"), itu yang dipakai. Bila tidak: GET "Data berhasil ditemukan", POST yang membuat data (201) "Data berhasil dibuat", PUT atau PATCH "Data berhasil diperbarui", DELETE "Data berhasil dihapus". Aksi khusus punya pesan sendiri (mis. "Pesanan berhasil dibatalkan", "Pembatalan berhasil disetujui", "Serah terima berhasil dicatat", "Refund berhasil ditandai selesai", "Tipe kendaraan berhasil dipulihkan").
- **Bentuk respons galat** (semua galat: bisnis, validasi 422, 401, 403, 404, 405, 429, 500):
  ```json
  {"status": "gagal", "message": "Mobil ini sudah habis dipesan untuk tanggal ini, silakan ubah tanggal atau pilih mobil lain.", "code": "UNIT_TIDAK_TERSEDIA", "errors": {"field": ["..."]}}
  ```
  `errors` hanya ada pada 422. Beberapa galat membawa field tambahan (mis. `detail`, `pesanan_terdampak`) setelah kunci di atas.
- **Berkas:** PDF (nota, laporan) dikirim apa adanya, bukan JSON.
- **Kode status:** 200 dan 201 (berhasil; 201 hanya untuk pembuatan data; tidak ada 204); 401 (belum login); 403 (peran atau akun tidak boleh); 404; 409 (bentrok aturan bisnis); 422 (validasi); 429 (terlalu banyak percobaan).
- **Zona waktu dan aturan hari:** batas pengembalian adalah tanggal kembali pukul 23.59.

## 2. Enum

| Nama | Nilai |
|---|---|
| `pemesanan.status` | `menunggu_pembayaran`, `dikonfirmasi`, `berjalan`, `selesai`, `pengajuan_pembatalan`, `dibatalkan` |
| `pembayaran.jenis` | `sewa`, `tambahan`, `refund` |
| `pembayaran.status` | `menunggu`, `lunas`, `gagal`, `dikembalikan` |
| `kendaraan.status` | `tersedia`, `dalam_perawatan`, `tidak_tersedia` (status "disewa" tidak disimpan, dihitung dari pesanan `berjalan`) |
| `perawatan.status` | `berlangsung`, `selesai`, `dibatalkan` |
| `jenis_sewa` | `dengan_sopir`, `lepas_kunci` |
| `transmisi` | `manual`, `matic` |
| `status_kepemilikan` | `milik_perusahaan`, `titipan` |
| `kondisi` | `baik`, `lecet`, `penyok`, `retak`, `rusak` |
| `bbm` | `penuh`, `tiga_perempat`, `setengah`, `seperempat`, `hampir_kosong` |
| `kebersihan` | `bersih`, `kotor_biasa`, `sangat_kotor` |
| `bagian` (8) | `depan`, `belakang`, `sisi_kiri`, `sisi_kanan`, `atap`, `kaca_lampu`, `ban_velg`, `interior` |
| `tingkat_servis` | `ringan`, `sedang`, `perlu_bengkel` |
| `metode_bayar_tagihan` | `belum_dibayar`, `tunai`, `transfer` |

## 3. Matriks akses

| Kelompok | Guest | User | Admin |
|---|---|---|---|
| `/auth/*` (register, verifikasi email, login, lupa dan reset kata sandi) | Ya | - | - |
| `/auth/logout`, `/auth/sesi`, `/me`, `/profil`, `/profil/password` | - | Ya | Ya |
| `/katalog/*`, `/info` | Ya | Ya | Ya |
| `/pemesanan/*` | - | Ya (milik sendiri) | - |
| `/admin/*` | - | - | Ya |
| `/webhook/midtrans` | Midtrans (tanda tangan) | - | - |

## 4. Autentikasi dan akun

### POST `/auth/register` (guest)
Mendaftarkan user. Akun baru dibuat **setelah** email diverifikasi. Admin tidak dibuat lewat API (dibuat pengembang lewat database). Body `multipart/form-data` (form, bukan JSON); tidak ada field file atau berkas identitas, semua field berupa teks.

| Field | Aturan |
|---|---|
| `nama` | wajib, maks 100 |
| `email` | wajib, format email, unik |
| `no_hp` | wajib, nomor WhatsApp Indonesia, **hanya angka** (tanpa `+`, spasi, atau tanda hubung; selain itu 422 "Nomor WhatsApp hanya boleh berisi angka"), diawali `08` (9 sampai 14 digit) atau `628` (10 sampai 15 digit). Hanya data kontak |
| `provinsi`, `kota` | wajib, dipilih dari daftar wilayah (daftar disimpan di tampilan, server menghitung kategorinya) |
| `password` | wajib, minimal 8 karakter dan ada angka, ada `password_confirmation` |

- **201:** `{"data": {"id": null, "nama": "...", "email": "...", "email_terkirim": true}, "message": "Cek email Anda untuk verifikasi"}`. **Belum ada akun** (`id` selalu `null`): data form (kata sandi sudah di-hash) disimpan sebagai pendaftaran tertunda bersama hash token verifikasi, lalu tautan verifikasi dikirim lewat email (berlaku 10 menit). Gagal kirim email tidak menggagalkan pendaftaran: jawaban tetap 201 dengan `data.email_terkirim: false` dan `message` "Pendaftaran tersimpan, tetapi email verifikasi belum terkirim. Coba kirim ulang" (tampilan menawarkan Kirim ulang). `true` berarti diterima server email, belum tentu sampai di kotak masuk. Tidak ada token; user belum bisa login (login dengan email ini dijawab 401 `KREDENSIAL_SALAH`, sama seperti email tak terdaftar).
- **422:** email sudah dipakai (`errors.email`): akun terverifikasi atau admin dengan email itu, atau pendaftaran tertunda dengan email itu yang **didaftarkan kurang dari 60 menit lalu** (`DAFTAR_ULANG_TUNGGU_MENIT`). Jendela ini mencegah orang lain menimpa data dan kata sandi pendaftar pertama sebelum pemilik email mengeklik tautannya; di dalam jendela pemilik memakai kirim ulang verifikasi (kirim ulang tidak menggeser jendela). Lewat 60 menit, pendaftaran baru menggantikan data tertunda lama dan tautan lamanya tidak berlaku. Akun lama belum terverifikasi dari alur sebelumnya (dibuat sebelum verifikasi) tetap diperlakukan seperti dulu: digantikan bila berumur lebih dari 60 menit dan kurang dari 30 hari, ditolak 422 bila di luar itu. Pendaftaran tertunda dan akun lama belum terverifikasi yang lebih dari 30 hari dihapus oleh `akun:bersihkan-belum-verifikasi`.

### POST `/auth/verifikasi-email` (guest)
Body: `token`. **200** email terverifikasi: akun user terverifikasi dibuat dari data pendaftaran tertunda dan data tertundanya dihapus (tampilan mengarahkan ke Login). Token akun lama belum terverifikasi (alur sebelumnya) tetap diterima. **422** `TOKEN_SUDAH_DIPAKAI` ("Email sudah diverifikasi, silakan masuk"): tautan diklik lagi setelah akunnya terverifikasi (klik dua kali, tab kedua); arahkan ke Login. **422** `TOKEN_TIDAK_VALID`: token salah atau sudah diganti oleh kirim ulang. **422** `TOKEN_KEDALUWARSA`: lewat 10 menit (akun tidak dibuat; data tertunda tetap ada untuk kirim ulang). **409** `EMAIL_SUDAH_TERDAFTAR`: akun dengan email itu sudah ada; arahkan ke Login.

### POST `/auth/kirim-ulang-verifikasi` (guest)
Body: `email`. **200** tautan baru dikirim (tautan lama tidak berlaku) untuk pendaftaran tertunda (data tetap, hanya token dan masa berlakunya yang baru) atau akun lama belum terverifikasi. **503** `EMAIL_GAGAL_DIKIRIM`: server gagal mengirim email; tautan lama tetap berlaku dan percobaan ini tidak memakan jatah. **422** `VALIDASI_GAGAL`: `email` kosong atau formatnya salah. **429** lebih dari 3 kali per jam per email atau 20 kali per jam per IP. **404** `EMAIL_TIDAK_TERDAFTAR`. **409** `EMAIL_SUDAH_TERVERIFIKASI` bila akun sudah terverifikasi (tidak ada email yang dikirim; arahkan ke Login).

### POST `/auth/login`
Body: `email`, `password`.
- **200:** `{"data": {"token": "...", "user": {"id", "nama", "role", "foto"}}}` (`foto`: URL foto profil, `null` bila belum ada; dipakai avatar navbar). Satu endpoint login untuk semua peran; peran menentukan tujuan di tampilan. Masa berlaku token: **120 menit untuk user dan admin** (config `token_user_menit` dan `token_admin_menit`, diatur lewat `TOKEN_USER_MENIT` dan `TOKEN_ADMIN_MENIT` di `.env`), berlaku sebagai **idle timeout** tanpa refresh token: setiap permintaan terautentikasi yang **berhasil** (status di bawah 400) memperpanjang token sampai masa berlaku penuh lagi, tetapi hanya bila sisa waktunya tinggal separuh atau kurang (paling banyak satu UPDATE per setengah masa berlaku). Permintaan gagal (4xx, 5xx) dan token yang sudah kedaluwarsa tidak memperpanjang. Token kedaluwarsa dijawab **401** `BELUM_LOGIN` (`{"status": "gagal", "message": "Belum login", "code": "BELUM_LOGIN"}`, sama seperti token tidak valid): tampilan mengarahkan ke Login.
- **401** `KREDENSIAL_SALAH`: email atau kata sandi salah.
- **403** `AKUN_NONAKTIF`: akun admin nonaktif (`akun.aktif = false`).
- **403** `EMAIL_BELUM_TERVERIFIKASI`: hanya akun user lama (dibuat sebelum alur pendaftaran tertunda) yang belum memverifikasi email (tampilan menawarkan Kirim ulang). Pendaftaran baru yang belum diverifikasi belum punya akun, jadi dijawab 401 `KREDENSIAL_SALAH`.
- **429:** lebih dari 20 percobaan per menit per IP, 5 percobaan **gagal** (401) per menit per email dan IP, atau 10 percobaan **gagal** per jam per email (login yang berhasil hanya dihitung ke batas per IP).

### POST `/auth/logout`
Mencabut token saat ini. **200** `{"status": "berhasil", "message": "Logout berhasil"}` (sebelumnya 204).

### GET `/auth/sesi` (user, admin)
**200:** `{"data": {"sisa_detik": 7200}}`, sisa masa berlaku token saat ini (`null` bila token tanpa masa berlaku). **Tidak memperpanjang token**, jadi aman dipanggil tampilan untuk mengeluarkan user otomatis saat sesi habis. **401** `BELUM_LOGIN` bila sudah habis.

### POST `/auth/lupa-password`
Body: `email`. Selalu **200** dengan pesan yang sama (`"Jika email terdaftar, instruksi reset kata sandi telah dikirim"`), email terdaftar atau tidak (anti enumerasi); akun nonaktif juga tidak dikirimi apa pun.
- Bila email terdaftar dan aktif: dikirim email berisi tautan `FRONTEND_URL/reset-password?token=<token>&email=<email-urlencoded>` (nilai `FRONTEND_URL` dari konfigurasi) dan, di bawahnya, token mentah 64 karakter di barisnya sendiri sebagai cadangan. Token berlaku **60 menit**, sekali pakai, disimpan sebagai hash SHA-256 di `token_akun` (`jenis = reset_password`). Permintaan baru membatalkan token lama akun itu setelah emailnya terkirim; bila gagal terkirim, token lama tetap berlaku dan jawaban tetap 200 yang sama (kegagalan hanya dicatat di log server).
- **422** bila `email` kosong atau formatnya salah. **429** lebih dari 5 permintaan per menit per IP atau 3 per jam per email.

### POST `/auth/reset-password`
Body: `email`, `token`, `password`, `konfirmasi` (nama lama `password_confirmation` tetap diterima). Kata sandi baru minimal 8 karakter dan ada angka (aturan sama dengan register).
- **200:** kata sandi baru disimpan, email dianggap terverifikasi, token reset akun dihapus, dan **semua** token login akun dicabut (login ulang).
- **422** `TOKEN_TIDAK_VALID`: token salah, email tidak cocok dengan token, atau token sudah dipakai. **422** `TOKEN_KEDALUWARSA`: lewat 60 menit. (Kode yang sama dengan verifikasi email; `TOKEN_RESET_TIDAK_VALID` dan `TOKEN_RESET_KEDALUWARSA` sudah dihapus.) **422** `VALIDASI_GAGAL`: kata sandi tidak memenuhi aturan atau konfirmasi tidak cocok (token tidak hangus).
- **429:** lebih dari 5 percobaan per menit per IP (hitungan terpisah dari lupa-password).

### PUT `/profil/password` (user, admin)
Body: `password_lama`, `password_baru` (minimal 8 karakter dan ada angka), `konfirmasi`.
- **200** berhasil: token login **lain** milik akun dicabut, token yang sedang dipakai tetap hidup. **422** `password_lama` salah, kata sandi baru tidak memenuhi aturan, atau konfirmasi tidak cocok.

### GET `/profil` (user, admin)
Data akun sendiri. **200:** `{"data": {"id", "nama", "email", "role", "no_hp", "provinsi", "kota", "foto", "email_terverifikasi"}}`. Tanpa kata sandi dan tanpa `no_identitas` (diisi admin saat serah terima). Admin: kolom kontak `null`. `foto` berisi URL foto profil (disk publik), `null` bila belum ada.

### POST `/profil` (user, admin)
`multipart/form-data` (form), bukan JSON: PHP tidak membaca PUT multipart, jadi `PUT` dan `PATCH /profil` **tidak ada lagi** (405). Semua field opsional; hanya field yang dikirim yang diubah. User: `nama` (maks 100), `no_hp` (format sama dengan register), `provinsi`, `kota` (tabel `pelanggan`). Admin: hanya `nama` (tabel `akun`). `email`, `no_identitas`, dan `role` **tidak bisa** diubah di sini (diabaikan).
- **Foto** (satu per akun, disimpan di kolom `akun.foto`, disk **publik**, ditampilkan sebagai URL): `foto` (berkas jpg, jpeg, png, atau webp, maks 2 MB). Tanpa `foto`, foto lama tetap dan tetap muncul di GET dan respons. Dengan `foto`, foto lama diganti dan berkasnya dihapus dari disk. `hapus_foto=true` mengosongkan foto (`null`) dan menghapus berkasnya; bila `foto` dan `hapus_foto=true` dikirim bersamaan, `foto` yang berlaku. Berkas baru dibersihkan bila proses gagal.
- **200:** isi sama dengan GET `/profil`. **422** validasi (tipe berkas bukan jpg, jpeg, png, webp; ukuran lebih dari 2 MB).

### GET `/me`
**200:** `{"data": {"id", "nama", "email", "role", "no_hp", "provinsi", "kota"}}`.

### GET `/profil` dan POST `/profil` (user)
Field: `nama`, `no_hp`, `provinsi`, `kota`, `foto` (berkas, maks 2 MB, jpg, jpeg, png, atau webp), `hapus_foto`. **Email tidak bisa diubah.**
- **POST 200:** profil diperbarui. Konfirmasi "yakin update?" dilakukan di tampilan.

## 5. Publik: katalog dan info

### GET `/katalog/tipe`
Daftar tipe yang tersedia pada tanggal yang dipilih.

| Query | Aturan |
|---|---|
| `tgl_mulai` | wajib, paling cepat hari ini (tanggal WIB), paling jauh 30 hari dari hari ini. Sebelum hari ini: 422 "Tanggal mulai paling cepat hari ini" |
| `durasi` | wajib, 1 sampai 30 |
| `kursi` | opsional, angka (cocok persis) atau `any` untuk semua |
| `transmisi` | opsional: `manual`, `matic`, atau `any` untuk semua. Tipe tampil bila unit transmisi itu masih tersisa pada rentang tanggal (`sisa_unit` dihitung khusus transmisi itu, bagian 12 no. 1). |

**200:**
```json
{"data": [{
  "id": 1, "nama": "Brio", "merk": "Honda", "tahun": 2023, "kursi": 5, "bahan_bakar": "bensin",
  "tarif": {"dengan_sopir": 650000, "dengan_sopir_manual": 650000, "dengan_sopir_matic": null, "lepas_kunci_manual": 300000, "lepas_kunci_matic": null},
  "transmisi_tersedia": ["manual"],
  "thumbnail": "https://.../tipe/1/thumbnail/kartu.webp",
  "galeri": ["https://.../brio-1.jpg", "https://.../brio-2.jpg"],
  "foto": ["https://.../brio-1.jpg", "https://.../brio-2.jpg"], "rating_rata": 4.8, "sisa_unit": 2,
  "sisa_per_transmisi": {"manual": 2, "matic": 0}
}]}
```
Tipe dengan `sisa_unit = 0` tidak ditampilkan. Aturan menghitung `sisa_unit` ada di bagian 12.
- `transmisi_tersedia`: transmisi yang bisa dipesan lepas kunci pada rentang `tgl_mulai` sampai `tgl_mulai + durasi - 1`, yaitu yang tarifnya diisi **dan** masih punya sisa unit transmisi itu pada rentang tersebut: unit aktif (status `tersedia`, tidak terhapus) dikurangi pesanan yang menahan unit (menunggu pembayaran yang belum lewat batas, dikonfirmasi, berjalan, pengajuan pembatalan), dengan aturan yang sama dengan pemeriksaan saat memesan (bagian 12 no. 1). Urut abjad, `[]` bila tidak ada. Contoh: 1 unit matic dan 1 manual, matic sudah dikonfirmasi pada tanggal beririsan: `["manual"]` dan `tarif.lepas_kunci_matic: null`. Tanpa tanggal (hanya mungkin di detail tipe): hanya melihat unit aktif dan tarif.
- `tarif.lepas_kunci_manual` / `tarif.lepas_kunci_matic` bernilai `null` bila transmisi itu tidak ada di `transmisi_tersedia`.
- `tarif.dengan_sopir_manual` / `tarif.dengan_sopir_matic`: tarif sewa dengan sopir per transmisi. `null` berarti transmisi itu tidak bisa dipesan dengan sopir: tarifnya kosong atau tidak ada sisa unitnya (aturan stok sama dengan lepas kunci). Pilihan transmisi dan harga di form pesan memakai dua field ini.
- `tarif.dengan_sopir` (dipertahankan untuk tampilan lama): tarif sopir terendah tipe itu tanpa melihat stok, `null` bila keduanya kosong. Hanya cocok untuk teks "mulai dari", **bukan** dasar tagihan.
- `sisa_per_transmisi`: `{"manual": n, "matic": n}`, sisa unit tiap transmisi pada rentang tanggal (bagian 12 no. 1), berlaku untuk kedua jenis sewa dan tidak terpengaruh filter `transmisi` maupun tarif. Kedua kunci selalu ada. Dipakai tampilan untuk menyembunyikan transmisi yang sisanya 0, untuk kedua jenis sewa. `null` tanpa tanggal (hanya mungkin di detail tipe).
- `thumbnail`: URL gambar kartu katalog. Thumbnail khusus tipe (terpisah dari galeri, lihat bagian 8); bila belum ada, cadangan foto galeri pertama; bila galeri juga kosong, `null`.
- `galeri`: URL foto galeri tipe (`tipe_foto`, urut `urutan`), tanpa thumbnail khusus; `[]` bila kosong. `foto`: isi sama dengan `galeri`, dipertahankan untuk tampilan lama.

### GET `/katalog/tipe/{id}`
Query sama dengan daftar, semuanya opsional: `tgl_mulai` dan `durasi` (keduanya harus diisi agar dipakai; aturan validasi sama). Dengan tanggal, `sisa_unit`, `sisa_per_transmisi`, `transmisi_tersedia`, `tarif.dengan_sopir_manual`, `tarif.dengan_sopir_matic`, dan `tarif.lepas_kunci_*` dihitung untuk rentang itu (form pesan wajib mengirimnya agar transmisi yang sudah diambil tidak ditawarkan); tanpa tanggal `sisa_unit` dan `sisa_per_transmisi` bernilai `null` dan `transmisi_tersedia` hanya melihat unit aktif. **200:** bentuk sama dengan satu elemen daftar (`tarif`, `transmisi_tersedia`, `thumbnail` dengan cadangan yang sama, `galeri`, `foto`, `sisa_unit`, `sisa_per_transmisi`), ditambah `review` (hanya yang `tampil_di_katalog = true`: `rating`, `komentar`, `nama`, `tgl_review`).

### GET `/info`
**200:** `{"data": {"jam_operasional": "07.00-21.00", "alamat": "...", "telepon": "...", "email": "...", "batas_antar_gratis": "Tlogomas"}}`.

## 6. User: pemesanan

### POST `/pemesanan`
Membuat pesanan berstatus `menunggu_pembayaran` dan transaksi Midtrans.

| Field | Aturan |
|---|---|
| `id_tipe` | wajib |
| `jenis_sewa` | wajib, `dengan_sopir` atau `lepas_kunci` |
| `tgl_mulai` | wajib, paling cepat hari ini (tanggal WIB, zona aplikasi Asia/Jakarta), paling jauh 30 hari. Sebelum hari ini: 422 "Tanggal mulai paling cepat hari ini" |
| `durasi` | wajib, 1 sampai 30 |
| `metode_ambil` | wajib untuk `lepas_kunci`: `ambil_di_kantor` atau `diantar`; tidak dipakai untuk `dengan_sopir` |
| `jam_serah` | wajib. Lepas kunci: jam ambil di kantor atau jam antar, antara 07:00 dan 21:00. Dengan sopir: jam jemput, bebas. Bila `tgl_mulai` hari ini (kedua jenis sewa): harus lebih lambat dari jam sekarang WIB, selain itu 422 "Jam serah hari ini harus lebih lambat dari jam sekarang". Untuk tanggal sesudah hari ini tidak ada batasan jam sekarang |
| `lokasi_jemput` | wajib untuk `dengan_sopir`; untuk `lepas_kunci` wajib hanya jika `diantar` (alamat bebas), kosong jika `ambil_di_kantor` |
| `catatan` | opsional |
| `setuju_syarat` | wajib `true` (semua jenis sewa) |
| `transmisi` | wajib untuk **semua** jenis sewa: `manual` atau `matic` (422 "Transmisi wajib dipilih"). Tarif kedua jenis sewa mengikuti transmisi. Transmisi yang tarifnya kosong untuk jenis sewa itu: 422 `errors.transmisi` "Tipe ini tidak melayani pilihan tersebut" |
| `setuju_syarat_jaminan` | wajib `true` untuk `lepas_kunci` |
| `tujuan` | wajib untuk `dengan_sopir`, teks bebas maks 1000 karakter (boleh lebih dari satu tujuan), tanpa pembatasan wilayah. Tampil di detail pesanan user dan admin (`data.tujuan`). Biaya luar kota tidak dihitung saat memesan: ditentukan admin saat pengembalian lewat `biaya_tambahan[lainnya]` |

Urutan pemeriksaan (galat pertama yang kena dikembalikan):
1. Validasi 422.
2. 422 `DURASI_MELEBIHI_BATAS` (durasi di atas `maks_durasi`, pengaman di service) dan 422 `TOTAL_MELEBIHI_BATAS`: tarif x durasi melebihi `config('rental.maks_total_biaya')` (bawaan 300.000.000; env `RENTAL_MAKS_TOTAL_BIAYA`), mis. tipe lama bertarif tidak wajar. Ditolak sebelum pesanan disimpan dan sebelum Midtrans dipanggil (tanpa batas ini Midtrans menolak `gross_amount` di atas 99.999.999.999 dan pemesan mendapat 502).
3. 409 `TAGIHAN_BELUM_LUNAS`: user masih punya tagihan tambahan belum lunas.
4. 409 `PESANAN_MENUNGGU_ADA`: user sudah punya satu pesanan `menunggu_pembayaran`.
5. 409 `UNIT_TIDAK_TERSEDIA`: "Mobil ini sudah habis dipesan untuk tanggal ini, silakan ubah tanggal atau pilih mobil lain." (tipe penuh). Lalu diperiksa khusus transmisi yang dipilih (bagian 12 no. 1): tipe masih punya unit kosong tetapi bukan transmisi itu (tidak ada unit transmisi itu sama sekali, atau semuanya sudah dipesan) dijawab **422** `TRANSMISI_TIDAK_TERSEDIA`: "Transmisi matic sudah tidak tersedia untuk tanggal ini, silakan pilih manual atau ubah tanggal." (transmisi lain disebut hanya bila masih punya unit pada rentang itu dan tarifnya untuk jenis sewa itu diisi; selain itu "..., silakan ubah tanggal."). Bayar ulang memakai "untuk tanggal pesanan ini, silakan buat pesanan baru dengan transmisi atau tanggal lain", perpanjang "untuk hari tambahan tersebut, silakan kurangi jumlah hari atau hubungi admin".
6. 409 `SOPIR_TIDAK_TERSEDIA`: jumlah sopir tidak cukup (hanya jika pengaturan jumlah sopir terisi).

**201:**
```json
{"data": {
  "id": 15, "nomor": "PSN-0015", "status": "menunggu_pembayaran",
  "tgl_mulai": "2026-11-10", "durasi": 3, "tgl_kembali": "2026-11-12",
  "total_biaya": 900000, "batas_pembayaran": "2026-11-02T10:55:00+07:00",
  "midtrans": {"snap_token": "...", "kode_pembayaran": "PSN-0015-1"}
}}
```
Pemeriksaan ketersediaan dan pembuatan pesanan berjalan dalam satu transaksi database dengan kunci baris (lihat bagian 12). Unit ditahan sampai `batas_pembayaran` (1 jam).

### GET `/pemesanan`
Daftar pesanan milik user. Query: `tab` (`berlangsung` berisi `menunggu_pembayaran`, `dikonfirmasi`, `berjalan`, `pengajuan_pembatalan`; `riwayat` berisi `selesai`, `dibatalkan`), `page`, `per_page`.
**200:** daftar ringkas (`id`, `nomor`, `status`, `tipe`, `tgl_mulai`, `durasi`, `total_biaya`, `aksi_utama`). `tipe` = `{id, nama, tahun}`; tahun dipakai membedakan tipe bernama sama (Avanza 2019 vs 2024), sama di detail dan di daftar/detail admin.

### GET `/pemesanan/{id}`
**200:** detail milik user. Bentuk khusus user: `plat_nomor` hanya terisi saat status `berjalan` atau setelahnya, tanpa `catatan_admin` dan `log_aktivitas`.
```json
{"data": {
  "id": 15, "nomor": "PSN-0015", "status": "dikonfirmasi",
  "tipe": {"id": 1, "nama": "Brio", "tahun": 2022}, "jenis_sewa": "lepas_kunci", "transmisi": "manual",
  "tgl_mulai": "2026-11-10", "durasi": 3, "tgl_kembali": "2026-11-12", "jam_serah": "09:00",
  "metode_ambil": "diantar", "lokasi_jemput": "Jl. Veteran No. 5", "tujuan": null, "total_biaya": 900000, "plat_nomor": null,
  "pembayaran": {"metode": "qris", "status": "lunas", "kode_pembayaran": "PSN-0015-1"},
  "tagihan_tambahan": null, "tagihan_tambahan_belum_lunas": false, "label_status_tampilan": "Dikonfirmasi", "jaminan": null, "hasil_pemeriksaan": null,
  "review": null,
  "aksi": {"bisa_bayar": false, "bisa_batalkan": false, "bisa_ajukan_pembatalan": true,
           "bisa_review": false, "alasan_review": null, "bisa_unduh_nota": true, "bisa_perpanjang": false, "bisa_pesan_lagi": false,
           "tarif_per_hari": null, "maks_perpanjang_hari": null}
}}
```
`review`: penilaian pelanggan untuk pesanan ini, `{"rating": 5, "komentar": "...", "tgl_review": "2026-11-13"}` (`komentar` boleh `null`), atau `null` bila belum dinilai. Tetap terlihat oleh pemiliknya walau belum ditampilkan di katalog.

Objek `aksi` menentukan tombol di tampilan (tombol yang tidak boleh tidak ditampilkan). Nilainya dihitung dari status dan tanggal. `bisa_review` hanya `true` untuk pesanan `selesai` yang belum direview dan tidak punya tagihan tambahan belum lunas; bila hanya tagihan itu yang menghalangi, `alasan_review` berisi "Selesaikan dulu tagihan tambahan sebelum memberi penilaian." (selain itu `null`) supaya tombol bisa dinonaktifkan dengan keterangan. `bisa_perpanjang` hanya `true` saat status `berjalan` dan tidak ada perpanjangan yang menunggu pembayaran; tombol Perpanjang sewa memanggil `POST /pemesanan/{id}/perpanjang` (bukan membuat pesanan baru). `aksi.tarif_per_hari` (angka yang sama persis dengan yang dipakai backend menagih: `total_biaya / durasi`) dan `aksi.maks_perpanjang_hari` (batas `tambah_hari`, config `rental.maks_perpanjang_hari`) terisi hanya saat status `berjalan`, selain itu `null`; tampilan memakainya untuk perkiraan biaya (tarif x tambah hari) dan pilihan hari.

### POST `/pemesanan/{id}/pembayaran`
Mengembalikan `snap_token` baru untuk pesanan `menunggu_pembayaran` yang belum lewat `batas_pembayaran` (tombol Bayar sekarang).
- **200:** `{"data": {"snap_token": "...", "batas_pembayaran": "..."}}`. **409** `PEMBAYARAN_KEDALUWARSA` jika sudah lewat. **422** `TOTAL_MELEBIHI_BATAS` bila `total_biaya` pesanan (mis. pesanan lama dari tarif tidak wajar) melebihi `maks_total_biaya`: Midtrans tidak dipanggil, percobaan ditandai `gagal`, pesanan tetap menunggu sampai kedaluwarsa. Unit diperiksa ulang pada rentang pesanan (kecuali pesanan lama tanpa transmisi) (mis. unit dinonaktifkan admin selama menunggu; pesanan ini sendiri tidak dihitung): 409 `UNIT_TIDAK_TERSEDIA` bila tipe penuh pada rentang itu (seperti dulu); **422** `TRANSMISI_TIDAK_TERSEDIA` bila tipe masih punya unit kosong tetapi bukan transmisi yang dipilih (tidak ada unit transmisi itu sama sekali, atau semuanya sudah dipesan), tanpa percobaan pembayaran baru.

### POST `/pemesanan/{id}/sinkron-pembayaran`
Cadangan webhook (webhook tidak menjangkau localhost, atau telat/gagal di produksi). Body opsional: `{"transaction_id": "<dari callback Snap>"}` (huruf, angka, tanda hubung, maks 64; selain itu **422** `errors.transaction_id`). Untuk setiap pembayaran `sewa`/`perpanjangan` pesanan ini yang masih `menunggu`, server memanggil `GET {api_url}/v2/{order_id}/status` Midtrans (server key, sandbox atau produksi menurut `MIDTRANS_IS_PRODUCTION`) lalu menerapkan hasilnya lewat logika yang **sama** dengan `POST /webhook/midtrans` (bagian 7): `settlement` dan `capture` (fraud `accept`) menjadi lunas atau dikonfirmasi (termasuk pemeriksaan nominal dan jatah unit), `pending` tidak mengubah apa pun, `expire` membatalkan pesanan (perpanjangan: hanya pembayarannya gagal), `deny`/`cancel` menandai pembayaran gagal. Midtrans menjawab "transaksi tidak ada" (pelanggan belum memilih metode bayar): tidak ada perubahan. Idempoten: pembayaran yang sudah final (juga yang sudah diproses webhook) tidak ditanyakan lagi, jadi tidak ada efek ganda.
- **DANA:** Get Status Midtrans untuk DANA hanya menerima `transaction_id`; dengan `order_id` Midtrans menjawab "Transaction doesn't exist" walau sudah settlement. Maka bila `order_id` tidak dikenal, server bertanya lagi memakai `transaction_id` (yang tersimpan, atau yang dikirim FE). Jawaban dipakai hanya bila `order_id` di jawaban Midtrans sama dengan pembayaran pesanan ini (id milik pesanan lain tidak berefek), lalu `transaction_id` disimpan di `pembayaran.transaction_id_midtrans` sehingga sinkron berikutnya tidak perlu mengirimnya lagi. FE wajib mengirim `result.transaction_id` dari callback `snap.pay` (`onSuccess`/`onPending`) pada sinkron pertama setelah membayar.
- Hanya pemilik pesanan (role user). Pesanan milik akun lain atau tidak ada: **404**; admin: **403**. Throttle **10 per menit per akun** (**429**), cukup untuk pemanggilan otomatis tiap 15 detik (4 per menit) di dua tab.
- **200:** bentuk sama persis dengan `GET /pemesanan/{id}` (status pesanan di `data.status`, pembayaran sewa di `data.pembayaran.status`, tombol di `data.aksi`), ditambah `meta.midtrans_terjangkau`:
```json
{"data": {"id": 15, "nomor": "PSN-0015", "status": "dikonfirmasi", "...": "...",
  "pembayaran": {"metode": "qris", "status": "lunas", "kode_pembayaran": "PSN-0015-1"}, "aksi": {"...": "..."}},
 "meta": {"midtrans_terjangkau": true}}
```
- Midtrans galat, timeout, atau server key kosong: tetap **200** dengan status saat ini tanpa perubahan apa pun dan `meta.midtrans_terjangkau: false` (galat dicatat di log server). Gateway `palsu` (lokal tanpa Midtrans) tidak punya transaksi: tidak ada perubahan.

### POST `/pemesanan/{id}/perpanjang`
Perpanjang sewa: menambah durasi pada **pesanan yang sama**. Body: `tambah_hari` (bilangan bulat, 1 sampai `config('rental.maks_perpanjang_hari')`, bawaan 7; env `RENTAL_MAKS_PERPANJANG_HARI`; di luar itu 422).
- Syarat: pesanan milik sendiri (selain itu 404), status `berjalan` (selain itu **409** `STATUS_TIDAK_VALID`), dan tidak ada perpanjangan lain yang menunggu pembayaran (**409** `PERPANJANGAN_MENUNGGU`).
- Ketersediaan: hari tambahan (sehari setelah `tgl_kembali` sampai `tgl_kembali` baru) harus punya sisa unit tipe, dan sopir bila dengan sopir, terhadap pesanan lain yang dikonfirmasi, berjalan, pengajuan pembatalan, atau menunggu pembayaran yang belum lewat batas. Pesanan ini tidak dihitung di rentang itu: unitnya tetap dipegang. Gagal: **409** `UNIT_TIDAK_TERSEDIA` (tipe penuh) atau `SOPIR_TIDAK_TERSEDIA`; juga diperiksa khusus transmisi unit yang dipegang: **422** `TRANSMISI_TIDAK_TERSEDIA` bila unit kosong yang tersisa bukan transmisi itu.
- Biaya = tarif harian pesanan x `tambah_hari`. Tarif harian = `total_biaya / durasi` (tarif saat pesanan dibuat; `durasi` dan `total_biaya` ikut bertambah tiap perpanjangan, jadi tarifnya tetap).
- Membuat pembayaran `jenis = perpanjangan`, `status = menunggu`, kolom `tambah_hari`, `order_id` mengikuti pola `PSN-0015-{urut}-{acak}` (urutan dihitung bersama pembayaran sewa). Masa berlaku token = `batas_bayar_menit` (60 menit) sejak dibuat; sesudahnya perpanjangan itu tidak lagi dianggap menunggu.
- **201:** `{"data": {"tambah_hari": 2, "jumlah": 600000, "tgl_kembali_baru": "2026-12-16", "batas_pembayaran": "...", "midtrans": {"snap_token": "...", "kode_pembayaran": "PSN-0015-2"}}}`. **422** `TOTAL_MELEBIHI_BATAS` bila tarif harian x `tambah_hari` melebihi `maks_total_biaya` (tanpa tagihan, Midtrans tidak dipanggil). **502** `PEMBAYARAN_GAGAL` bila Midtrans gagal (percobaan ditandai `gagal`, pesanan tidak berubah).
- **Pengaman pusat:** semua tagihan Midtrans (pesan baru, bayar ulang, perpanjang, bayar ulang perpanjangan) lewat satu titik di `PemesananService` yang menolak `gross_amount` di atas `maks_total_biaya` dengan **422** `TOTAL_MELEBIHI_BATAS` sebelum Snap dipanggil. Tagihan tambahan tidak lewat Midtrans (tunai atau transfer), jadi dibatasi di input pengembalian.
- Pesanan baru berubah saat webhook `settlement`/`capture` (lihat bagian webhook). Selama ada perpanjangan menunggu: perpanjangan baru ditolak, dan penyelesaian/pengembalian oleh admin ditolak **409** `PERPANJANGAN_MENUNGGU`. Pembatalan dan pengajuan pembatalan memang hanya untuk status `menunggu_pembayaran` dan `dikonfirmasi`, jadi tidak pernah berlaku pada pesanan berjalan.

### POST `/pemesanan/{id}/perpanjang/pembayaran`
Bayar ulang bila token kedaluwarsa atau popup ditutup: snap token baru (percobaan pembayaran baru dengan `order_id` baru, `tambah_hari` dan `jumlah` sama) untuk perpanjangan yang masih menunggu. **200** dengan bentuk data sama seperti di atas; **409** `STATUS_TIDAK_VALID` bila tidak ada perpanjangan menunggu. **422** `TOTAL_MELEBIHI_BATAS` bila `jumlah` melebihi `maks_total_biaya` (percobaan ditandai `gagal`). Token mana pun yang dibayar dikenali; percobaan lainnya menjadi `gagal`.

### POST `/pemesanan/{id}/batalkan`
Hanya status `menunggu_pembayaran` (belum ada uang). Body kosong (konfirmasi "yakin?" di tampilan).
- **200:** status `dibatalkan`, unit dilepas. **409** `STATUS_TIDAK_VALID` untuk status lain.

### POST `/pemesanan/{id}/ajukan-pembatalan`
Hanya status `dikonfirmasi` dan paling lambat H-1 sebelum `tgl_mulai`. Body: `alasan` (wajib). Untuk pembayaran virtual account juga wajib `bank`, `no_rekening`, dan `nama_rekening` (tujuan refund); untuk QRIS tidak perlu.
- **200:** status `pengajuan_pembatalan`, `status_sebelumnya` disimpan, tanggal tetap terblokir, dan pengajuan masuk ke daftar admin. Tidak ada WhatsApp: seluruhnya lewat web.
- **409** `LEWAT_BATAS_H1`: "Pesanan tidak bisa dibatalkan". **409** `STATUS_TIDAK_VALID`.

### GET `/pemesanan/{id}/nota`
PDF nota (nomor, rincian biaya, status; mobil ditulis "Nama Tahun", mis. Brio 2022). Hanya untuk status `dikonfirmasi` ke atas. **200** `application/pdf`; **409** jika belum dibayar.

### POST `/pemesanan/{id}/review`
Hanya status `selesai`, sekali per pesanan, dan tidak ada tagihan tambahan (pembayaran `jenis` tambahan) yang belum lunas. Body: `rating` (1 sampai 5), `komentar` (opsional, maks 500).
- **201** berhasil. **409** `SUDAH_ADA_REVIEW`, **409** `STATUS_TIDAK_VALID`, **409** `TAGIHAN_BELUM_LUNAS`: "Selesaikan dulu tagihan tambahan sebelum memberi penilaian." Jaminan yang masih ditahan tidak dihitung terpisah: jaminan hanya ditahan selama tagihan itu belum lunas.

## 7. Webhook dan tugas terjadwal

### POST `/webhook/midtrans` (publik, tanpa token)
Menerima notifikasi pembayaran Midtrans. Bila webhook tidak sampai, status yang sama bisa ditarik pelanggan lewat `POST /pemesanan/{id}/sinkron-pembayaran` (bagian 6), yang memakai logika transisi status ini. Wajib memeriksa `signature_key = sha512(order_id + status_code + gross_amount + ServerKey)`; jika tidak cocok, 403.

| `transaction_status` | Akibat |
|---|---|
| `settlement` atau `capture` | pembayaran `lunas`, pesanan `dikonfirmasi` (tanggal terblokir), catat metode, log "Pembayaran berhasil" oleh Sistem. Sisa unit dicek ulang di dalam database transaction. Jika pesanan sudah `dibatalkan` karena kedaluwarsa dan jatah tipe masih ada, pesanan dihidupkan kembali menjadi `dikonfirmasi`; jika jatah sudah terpakai, pembayaran dibatalkan otomatis dan direfund penuh (QRIS lewat Midtrans, virtual account ditandai untuk ditransfer admin), tanpa pesanan baru |
| `expire` | pembayaran `gagal`, pesanan `dibatalkan`, unit dilepas |
| `deny` atau `cancel` | pembayaran `gagal`, pesanan tetap `menunggu_pembayaran` sampai kedaluwarsa |
| `pending` | tidak ada perubahan |

Untuk pembayaran `jenis = perpanjangan`: `settlement`/`capture` memajukan `tgl_kembali` sebanyak `tambah_hari`, menambah `durasi` dan `total_biaya` (sebesar `jumlah`), unit tetap sama, status pesanan tetap `berjalan`, dan mencatat log "Perpanjangan N hari dibayar" dari Sistem. Jatah hari tambahan dicek ulang di dalam transaksi; bila pesanan sudah tidak `berjalan` atau hari itu sudah dipakai pesanan lain, pesanan tidak diubah dan pembayaran direfund penuh (pola sama dengan pembayaran sewa terlambat). `expire`, `deny`, dan `cancel` hanya menjadikan pembayaran itu `gagal`; pesanan tidak berubah. Nominal tidak cocok diabaikan. Idempoten.

Webhook bersifat idempoten (notifikasi yang sama dua kali tidak mengubah apa pun). Respons selalu **200** setelah diproses: `{"status": "berhasil", "message": "Notifikasi diterima"}` (sebelumnya `{"message": "OK"}`).

### Tugas terjadwal (scheduler, tiap menit)
Pesanan `menunggu_pembayaran` yang lewat `batas_pembayaran`: pembayaran `gagal`, pesanan `dibatalkan`, unit dilepas, log dari Sistem. Ini cadangan jika notifikasi `expire` terlambat.

## 8. Admin: kelola mobil

### Tipe: `/admin/tipe`
- **GET** `/admin/tipe` (daftar dengan `jumlah_unit`), **GET** `/admin/tipe/{id}`.
- **POST** `/admin/tipe` (tambah) dan **POST** `/admin/tipe/{id}` (ubah; tidak ada `PUT`), keduanya `multipart/form-data`:

| Field | Aturan |
|---|---|
| `nama`, `merk` | wajib. Dirapikan otomatis: spasi ditrim dan digabung, huruf kapital di awal tiap kata (`tOYOta` menjadi `Toyota`); singkatan 1 sampai 3 huruf yang kapital semua dibiarkan (`BMW`, `CR-V`). Kombinasi nama + merk + `tahun` **unik** (nama dan merk tanpa peka huruf besar kecil; Avanza 2019 dan Avanza 2024 adalah dua tipe berbeda): bila sudah ada di tipe aktif, **422** `TIPE_SUDAH_ADA` (`errors.nama`); bila sama dengan tipe di tempat sampah, **422** `TIPE_ADA_DI_SAMPAH` (lihat "Tempat sampah" di bawah); tipe itu sendiri tidak dianggap duplikat saat ubah |
| `tahun` | wajib, bilangan bulat 1990 sampai tahun berjalan + 1. Atribut tipe, bukan unit; respons tipe (admin, katalog, tempat sampah) memuat `tahun` |
| `kursi` | wajib, bilangan bulat |
| `bahan_bakar` | wajib (`bensin`, `diesel`) |
| `harga_sopir_manual`, `harga_sopir_matic`, `harga_lepas_kunci_manual`, `harga_lepas_kunci_matic` | minimal satu terisi; masing-masing bilangan bulat 1 sampai `config('rental.maks_tarif_per_hari')` (bawaan 10.000.000; env `RENTAL_MAKS_TARIF_PER_HARI`). Di atas itu **422** per kolom: "Tarif maksimal Rp 10.000.000 per hari" (berlaku untuk tambah dan ubah). Kosong berarti tidak ditawarkan. Kedua tarif sopir **wajib dikirim** walau kosong (422 "Tarif sopir manual wajib dikirim (kosongkan bila tidak ditawarkan)"), supaya form lama tidak mengosongkannya tanpa sengaja. `harga_sopir_per_hari` tidak lagi diterima atau dikembalikan |
| `foto[]` | maksimal `config('rental.maks_foto_tipe')` berkas (bawaan 5; env `RENTAL_MAKS_FOTO_TIPE`), jpg atau png, maks 2 MB. Batas berlaku untuk total galeri: saat ubah, foto yang dikirim ditambahkan ke yang sudah ada. Thumbnail tidak dihitung. **422** `errors.foto`: "Foto maksimal 5 berkas.", "Foto tinggal bisa ditambah 1 lagi (sudah ada 4, maksimal 5).", atau "Foto sudah 5 (maksimal 5). Hapus foto lama dulu sebelum menambah." |

- **Thumbnail katalog** terpisah dari galeri: satu berkas per tipe (kolom `tipe_kendaraan.thumbnail_path`), `tipe_foto` tetap galeri saja. Mengganti thumbnail tidak mengubah galeri, dan menambah atau menghapus foto galeri tidak mengubah thumbnail. Respons tipe admin memuat `thumbnail` (URL thumbnail khusus, `null` bila belum diunggah, **tanpa** cadangan galeri) dan `foto: [{"id", "url"}]` (galeri):
```json
{"data": {"id": 1, "nama": "Brio", "merk": "Honda", "tahun": 2022, "kursi": 5, "bahan_bakar": "bensin",
  "harga_sopir_manual": 650000, "harga_sopir_matic": 700000, "harga_lepas_kunci_manual": 300000, "harga_lepas_kunci_matic": 350000,
  "thumbnail": "https://.../storage/tipe/1/thumbnail/kartu.webp",
  "foto": [{"id": 8, "url": "https://.../storage/tipe/1/a.jpg"}], "jumlah_foto": 1, "jumlah_unit": 3}}
```
- **POST** `/admin/tipe/{id}/thumbnail` (`multipart/form-data`, field `thumbnail`: wajib, jpg/png/webp, maks 2 MB): simpan atau **ganti** thumbnail; berkas lama dihapus dari storage setelah berhasil. **200** bentuk tipe admin. **422** pesan per field `errors.thumbnail`: "Pilih berkas thumbnail", "Thumbnail harus berformat jpg, png, atau webp", "Thumbnail maksimal 2 MB". **404** bila tipe tidak ada (termasuk tipe di tempat sampah).
- **DELETE** `/admin/tipe/{id}/thumbnail`: hapus thumbnail beserta berkasnya (katalog kembali memakai foto galeri pertama). **200** bentuk tipe admin dengan `thumbnail: null`; tanpa thumbnail pun tetap 200. **404** bila tipe tidak ada.
- Tipe yang di-soft-delete tetap menyimpan berkas thumbnail (seperti foto galeri); berkas ikut terhapus saat hapus permanen.

- **DELETE** `/admin/tipe/{id}`: **soft delete** (hanya mengisi `deleted_at`; foto, thumbnail, berkasnya, dan tarif tetap ada) dan **200** (`status` dan `message`, tanpa `data`). **409** `TIPE_MASIH_DIPAKAI` jika masih punya unit aktif atau pemesanan ("hapus unit tipe ini lebih dulu"). Konfirmasi "yakin hapus?" di tampilan. Tipe terhapus hilang dari katalog, daftar admin, dan ketersediaan, dan dijawab 404 di endpoint tipe; pulihkan lewat bagian "Tempat sampah". **DELETE** `/admin/tipe/{id}/foto/{id_foto}` (satu foto) tetap **dihapus permanen** bersama berkasnya: foto yang dibuang admin satu per satu sengaja tidak dianggap data yang perlu dipulihkan.
- Perubahan tarif hanya berlaku untuk pesanan baru. Pesanan lama menyimpan `total_biaya` sendiri.

### Unit: `/admin/unit`
- **GET** `/admin/unit` (query `id_tipe`, `status`), **GET** `/admin/unit/{id}` (termasuk detail kendaraan).
- **POST** `/admin/unit` dan **PUT** `/admin/unit/{id}`:

| Field | Aturan |
|---|---|
| `id_tipe`, `warna`, `transmisi` | wajib. Field `tahun` tidak lagi diterima di unit: bila terkirim diabaikan. Respons unit (admin dan tempat sampah) tetap memuat `tahun`, diambil dari tipenya |
| `plat_nomor` | wajib, unik (422 "plat nomor sudah terdaftar"); bila sama dengan unit di tempat sampah, **422** `UNIT_ADA_DI_SAMPAH` |
| `km_terakhir` | bilangan bulat |
| `detail.nama_pemilik`, `detail.status_kepemilikan` | `milik_perusahaan` atau `titipan` |
| `detail.no_rangka`, `detail.no_mesin`, `detail.no_bpkb`, `detail.masa_berlaku_stnk`, `detail.catatan` | `no_rangka` dan `no_mesin` wajib; `no_bpkb`, `masa_berlaku_stnk`, `catatan` opsional. Ketiga nomor unik; bentrok dengan unit aktif 422 per kolom, dengan unit di tempat sampah 422 `UNIT_ADA_DI_SAMPAH` |

  Unit baru berstatus `tersedia`.
- **DELETE** `/admin/unit/{id}`: **soft delete** (hanya mengisi `deleted_at`; detail unit tetap ada) dan **200** (`status` dan `message`, tanpa `data`). Unit yang punya riwayat pemesanan, serah terima, atau servis **boleh** dihapus. **409** hanya bila unit sedang disewa (`UNIT_SEDANG_DISEWA`, ada pesanan berjalan), sedang dalam servis (`UNIT_DALAM_SERVIS`), atau `PESANAN_TERDAMPAK` (kirim ulang dengan `konfirmasi: true`). Unit terhapus hilang dari daftar admin, katalog, ketersediaan, pemilihan unit serah terima, dan servis (404), tetapi riwayat pesanan, nota, dan laporan tetap menampilkan plat dan datanya. Pulihkan lewat bagian "Tempat sampah".
- **PATCH** `/admin/unit/{id}/status`: body `status` (`tidak_tersedia` atau `tersedia`), `konfirmasi` (opsional).
  - **409** `UNIT_SEDANG_DISEWA` atau `UNIT_DALAM_SERVIS`.
  - **409** `PESANAN_TERDAMPAK` jika menandai tidak tersedia membuat unit tipe itu tidak cukup untuk pesanan `dikonfirmasi`. Respons memuat `pesanan_terdampak` (daftar `id`, `nama`, `tgl_mulai`, `tgl_kembali`). Kirim ulang dengan `konfirmasi: true` untuk tetap melanjutkan (peringatan, bukan larangan).
  - **200** berhasil.


### Tempat sampah: `/admin/sampah`
Hapus tipe dan unit adalah **soft delete** (data bisa dipulihkan). Semua endpoint di bagian ini hanya untuk admin, dan hak aksesnya sama dengan endpoint admin lain.

- **GET** `/admin/sampah`: **200** `{"data": {"hari_sampah": 30, "tipe": [...], "unit": [...]}}`. Tiap tipe: `id`, `nama`, `merk`, `tahun`, `kursi`, `bahan_bakar`, `jumlah_foto`, `jumlah_unit_di_sampah`, `dihapus_pada`, `sisa_hari`. Tiap unit: `id`, `plat_nomor`, `tahun`, `warna`, `transmisi`, `tipe` (`id`, `nama`, `terhapus`), `punya_riwayat`, `dihapus_pada`, `sisa_hari`. `sisa_hari` = hari sebelum dibuang permanen (0 bila sudah lewat batas dan menunggu pembersihan berikutnya); **`null` untuk unit berriwayat** (`punya_riwayat: true`, pernah dipakai pesanan, serah terima, atau servis), karena unit itu tidak pernah dibuang permanen. `tipe.terhapus: true` berarti tipe unit itu juga di tempat sampah.
- **POST** `/admin/tipe/{id}/pulihkan`: **200** (isi sama dengan detail tipe). **409** `TIDAK_DI_SAMPAH` bila tipe masih aktif; **404** bila tidak ada.
- **POST** `/admin/unit/{id}/pulihkan`: **200** (isi sama dengan detail unit). Hanya bila tipenya aktif; bila tipenya di tempat sampah: **409** `UNIT_TIPE_DI_SAMPAH` (`detail` memuat `id` dan `nama` tipe), pulihkan tipe dulu. **409** `TIDAK_DI_SAMPAH` bila unit masih aktif.
- **DELETE** `/admin/sampah/tipe/{id}` dan `/admin/sampah/unit/{id}`: **hapus permanen satu data**, tidak bisa dibatalkan. Wajib `konfirmasi=true` (query atau body); tanpa itu **409** `KONFIRMASI_DIPERLUKAN` (`detail` memuat gambaran yang akan terhapus) dan tidak ada yang berubah. Hanya untuk data yang sudah di tempat sampah: data aktif **409** `TIDAK_DI_SAMPAH`, tidak ada sama sekali **404**. Tipe: foto (baris dan berkas) ikut terhapus, dan unit milik tipe itu yang juga di tempat sampah ikut dibuang permanen (**200** `{"data": {"id", "unit_ikut_dihapus", "foto_dihapus"}}`). Unit: detail ikut terhapus (**200** `{"data": {"id"}}`). Unit **berriwayat** ditolak **409** `UNIT_PUNYA_RIWAYAT` (dicek sebelum konfirmasi; `detail`: `jenis`, `id`, `plat_nomor`, `punya_riwayat: true`): sarannya pulihkan unit itu.
- Pulihkan dan hapus permanen dicatat di log aktivitas.
- **Pembuangan otomatis:** perintah `php artisan sampah:bersihkan` (terjadwal harian pukul 02:00) membuang permanen tipe dan unit **tanpa riwayat** yang di tempat sampah lebih dari `config('rental.hari_sampah')` hari (bawaan 30, bisa diubah lewat `HARI_SAMPAH` di `.env`), beserta berkas foto dan detailnya. Hanya menyentuh baris ber-`deleted_at`; berkas yang sudah hilang atau satu data bermasalah tidak menghentikan yang lain. Unit berriwayat selalu dilewati (tidak pernah dibuang otomatis), dan tipe yang masih punya unit (termasuk unit berriwayat atau yang belum kedaluwarsa) dilewati.

**Keunikan dan tempat sampah.** Nama + merk + tahun tipe, plat, `no_rangka`, `no_mesin`, dan `no_bpkb` tetap unik di database, termasuk terhadap data di tempat sampah. Membuat atau mengubah data yang bentrok dengan data di tempat sampah dijawab **422** dengan kode khusus dan data lama di `detail`:

```json
{
  "message": "Plat nomor, No rangka sama dengan unit N 1234 AB yang ada di tempat sampah. Pulihkan unit itu, atau hapus permanen dulu lalu buat ulang.",
  "code": "UNIT_ADA_DI_SAMPAH",
  "errors": {"plat_nomor": ["..."]},
  "detail": {
    "jenis": "unit",
    "id": 12,
    "plat_nomor": "N 1234 AB",
    "kolom_bentrok": ["plat_nomor", "no_rangka"],
    "punya_riwayat": false,
    "dihapus_pada": "2026-11-20T09:10:00+07:00",
    "sisa_hari": 28
  }
}
```

`TIPE_ADA_DI_SAMPAH` serupa, dengan `detail`: `jenis: "tipe"`, `id`, `nama`, `merk`, `tahun`, `kolom_bentrok: ["nama", "merk", "tahun"]`, `dihapus_pada`, `sisa_hari`. Bila beberapa unit di tempat sampah bentrok sekaligus, yang dilaporkan unit dengan `id` terkecil. Untuk unit, `detail.punya_riwayat: true` (dengan `sisa_hari: null`) berarti unit lama itu berriwayat dan tidak bisa dihapus permanen: tampilkan pop-up hanya dengan pilihan **pulihkan** (tanpa tombol hapus permanen). Bentrok dengan data **aktif** tetap memakai kode lama (`TIPE_SUDAH_ADA`, atau 422 per kolom untuk unit).

**Alur pop-up tiga pilihan** (tampilan):
1. `POST /admin/tipe` atau `POST /admin/unit` (juga `POST /admin/tipe/{id}` dan `PUT /admin/unit/{id}`) dijawab 422 `TIPE_ADA_DI_SAMPAH` atau `UNIT_ADA_DI_SAMPAH`. Tampilkan pop-up dari `detail` (nama atau plat, tanggal dihapus, sisa hari) dengan tiga pilihan.
2. **Pulihkan:** `POST /admin/tipe/{detail.id}/pulihkan` (atau `/admin/unit/{detail.id}/pulihkan`). Bila 409 `UNIT_TIPE_DI_SAMPAH`, pulihkan tipenya dulu. Data lama kembali aktif; permintaan buat baru tidak perlu diulang.
3. **Hapus permanen lalu buat baru:** `DELETE /admin/sampah/tipe/{detail.id}?konfirmasi=true` (atau `/unit/`), lalu kirim ulang permintaan buat semula (sekarang berhasil 201). Tampilkan peringatan "tidak bisa dibatalkan" sebelum memanggil.
4. **Batal:** tidak ada panggilan.

## 9. Admin: pemesanan

### GET `/admin/pemesanan`
Query: `status`, `q` (nomor atau nama pelanggan), `page`, `per_page`. **200:** daftar ringkas (`id`, `nomor`, `tgl_pesan`, `pelanggan.nama`, `tipe`, `plat_nomor`, `tgl_mulai`, `status`, tiga field tagihan/perpanjangan). Daftar hanya memuat objek `aksi` berisi `bisa_serahkan`, `bisa_selesaikan`, `serah_paling_cepat`, `selesai_paling_cepat` per baris, dengan aturan yang sama persis seperti di detail (lihat di bawah; `tgl_kembali` sudah termasuk perpanjangan lunas). Tombol lain tidak ada di daftar.

### GET `/admin/pemesanan/{id}`
Detail lengkap: semua field detail user, ditambah `pelanggan` (nama, no_hp, email, provinsi, kota, no_identitas), `serah_terima`, `jaminan`, `pengembalian`, `review`, `catatan_admin`, dan `log_aktivitas` (`waktu`, `aksi`, `oleh`: nama admin atau "Sistem" atau "Pelanggan"). Objek `aksi` berisi `bisa_serahkan`, `bisa_selesaikan`, `bisa_setujui`, `bisa_tolak`, `bisa_refund_selesai`, `bisa_tandai_lunas`, `bisa_kembalikan_jaminan`, `serah_paling_cepat`, `selesai_paling_cepat` (tidak ada pengingat dan tidak ada tombol pembatalan oleh admin). Bila `rental.batasi_tanggal` aktif, `bisa_serahkan` false selama hari ini (tanggal Jakarta) sebelum `tgl_mulai`, dan `bisa_selesaikan` false selama sebelum `tgl_kembali` (sudah termasuk perpanjangan lunas). `serah_paling_cepat` (= `tgl_mulai`, saat status `dikonfirmasi`) dan `selesai_paling_cepat` (= `tgl_kembali`, saat status `berjalan`) berisi tanggal `YYYY-MM-DD` agar tampilan bisa menjelaskan tombol yang nonaktif; selain itu `null`, juga bila pembatasan mati. Aturan penolakan di endpoint (`PENYELESAIAN_BELUM_WAKTUNYA` dan serah terima sebelum `tgl_mulai`) tidak berubah. Detail juga memuat `refund`, `refund_menunggu[]`, `alasan_pengajuan`, `alasan_pembatalan`, dan `status_sebelumnya`.

### PUT `/admin/pemesanan/{id}/catatan`
Body: `catatan_admin` (wajib dikirim, boleh `null`, maks 2000 karakter). **200.** Bila isinya benar-benar berubah, ditulis ke `log_aktivitas` atas nama admin beserta isinya, sehingga `log_aktivitas` di detail admin menjadi riwayat catatan: `Catatan admin diperbarui: "<isi baru>"`, atau saat dikosongkan `Catatan admin dihapus: "<isi lama>"`. Menyimpan isi yang sama tidak menambah log. Kolom `log_aktivitas.aksi` bertipe `text`, jadi isi tidak dipotong. Riwayat ini hanya ada di respons admin (tidak di detail pelanggan maupun nota); teks dikirim apa adanya, dan tampilan wajib meloloskan HTML.

### GET `/admin/pemesanan/{id}/unit-tersedia`
Untuk halaman Serahkan unit. **200:**
```json
{"data": {"unit": [{"id": 3, "plat_nomor": "N 1234 AB", "warna": "Putih", "transmisi": "manual", "km_terakhir": 45800}],
          "jumlah": 1}}
```
`unit` adalah unit tipe dan transmisi yang sama dengan pesanan (pesanan lama tanpa transmisi: semua transmisi) yang bebas pada tanggal sewa (disaring sistem). Karena jatah dijamin database transaction, daftar ini tidak pernah kosong untuk pesanan Dikonfirmasi yang sudah dibayar; jika kosong, itu kesalahan admin (mis. menandai unit tidak tersedia atau servis) dan tampilan menampilkan galat.

### POST `/admin/pemesanan/{id}/serah-terima`
Status harus `dikonfirmasi`. **Hanya `multipart/form-data`**; `application/json` dijawab **415** `FORMAT_TIDAK_DIDUKUNG`.

| Field | Aturan |
|---|---|
| `id_kendaraan` | wajib, harus ada di daftar `unit` dari endpoint di atas. Transmisi berbeda dengan pesanan: **422** `errors.id_kendaraan` "Unit N 1234 AB bertransmisi matic, sedangkan pesanan ini memesan manual. Pilih unit manual." Pesanan lama tanpa transmisi boleh memakai unit mana saja |
| `catatan_kondisi` | opsional |
| `foto_kondisi[]` | opsional (gambar, maks 5 MB per berkas, maks 10) |
| **Khusus `lepas_kunci`** | |
| `jaminan[dokumen_tambahan]` | wajib, jenis dokumen: `ktm`, `kk`, `npwp`, `bpjs`, `paspor` (butir c) |
| `foto_jaminan[ktp_asli]`, `foto_jaminan[sim_c_asli]` | **berkas foto wajib** (butir a dan b) |
| `foto_jaminan[dokumen_tambahan]` | berkas foto wajib (butir c) |
| `foto_jaminan[motor_stnk]` | berkas foto wajib jika domisili pesanan `malang_raya` (butir d) |
| `foto_jaminan[booking_transportasi]`, `foto_jaminan[booking_hotel]` | berkas foto wajib jika domisili pesanan `luar_malang_raya` (butir e) |
| `domisili_disesuaikan` | opsional (`malang_raya` atau `luar_malang_raya`); diisi jika KTP asli berbeda dengan domisili pesanan, menentukan foto yang wajib, dicatat di log aktivitas |
| `no_identitas` | wajib |
| `bbm_awal` | wajib |

Foto jaminan: jpg atau png, maks 2 MB per berkas, disimpan di penyimpanan privat (bukan publik). Foto yang kurang menolak serah terima dengan **422** per item (mis. `foto_jaminan.ktp_asli`: "Foto KTP asli wajib diunggah") dan status pesanan tidak berubah. Untuk `dengan_sopir` tidak ada jaminan dan tidak ada foto jaminan.

- **200:** status `berjalan`, unit dianggap disewa, `jaminan.status = ditahan` (lepas kunci), tersimpan di `serah_terima`.
`odometer_awal` tidak diisi admin untuk semua jenis sewa (diabaikan bila dikirim): diambil otomatis dari `km_terakhir` unit (tercatat dari input unit, servis, dan pengembalian). Bila `RENTAL_BATASI_TANGGAL=true` (bawaan), serah terima sebelum `tgl_mulai` ditolak **409** `SERAH_TERIMA_BELUM_WAKTUNYA`.
- **409** `UNIT_SUDAH_DIPAKAI`, **409** `STATUS_TIDAK_VALID`, **422** validasi.

### POST `/admin/pemesanan/{id}/pengembalian/preview`
Menghitung ringkasan biaya tanpa menyimpan (untuk ringkasan yang berubah langsung saat form diisi). Body sama dengan endpoint pengembalian. **200:** objek `ringkasan` (lihat di bawah).

### POST `/admin/pemesanan/{id}/pengembalian`
Menyelesaikan pesanan. Status harus `berjalan`. **Hanya `multipart/form-data`** (JSON dijawab **415** `FORMAT_TIDAK_DIDUKUNG`); field diratakan per bagian dan per jenis. Preview (`.../pengembalian/preview`) memakai body yang sama dan format yang sama, tanpa menuntut foto dan persetujuan penyewa.

| Field | Aturan |
|---|---|
| `tgl_kembali`, `jam_kembali` | wajib (tanggal dan jam aktual) |
| `kondisi[<bagian>]` | wajib untuk ke-8 bagian (`depan`, `belakang`, `sisi_kiri`, `sisi_kanan`, `atap`, `kaca_lampu`, `ban_velg`, `interior`); nilai `baik`, `lecet`, `penyok`, `retak`, `rusak` |
| `biaya[<bagian>]` | bulat 0 sampai `config('rental.maks_nominal_admin')` (bawaan 100.000.000; env `RENTAL_MAKS_NOMINAL_ADMIN`); wajib jika `kondisi[<bagian>]` bukan `baik`, diabaikan jika `baik`. Di atas batas **422** "Biaya perbaikan bagian depan maksimal Rp 100.000.000" |
| `keterangan[<bagian>]` | wajib jika `kondisi[<bagian>]` bukan `baik` (catatan kerusakan masuk tagihan tambahan); maks 255 karakter |
| `foto[<bagian>]` | satu foto per bagian; wajib jika `kondisi[<bagian>]` bukan `baik`; opsional untuk bagian baik. Disimpan privat dan terkait ke bagiannya, sehingga terlihat bagian mana yang perlu diservis |
| `biaya_tambahan[<jenis>]` | opsional, nominal per jenis (maks `maks_nominal_admin`, di atasnya **422** "Biaya biaya antar maksimal Rp 100.000.000"): `cuci`, `kelengkapan_hilang`, `biaya_antar`, `lainnya` (kosong atau 0 = tidak ada; satu isian per jenis). Biaya luar kota pada sewa dengan sopir ditentukan admin dan diisi di `lainnya`; bila ada biaya lain-lain lagi, jumlahkan dan rinci di catatannya. Tol dan parkir tidak dicatat: pada sewa dengan sopir dibayar langsung oleh penyewa saat perjalanan |
| `keterangan_tambahan[<jenis>]` | wajib jika `biaya_tambahan[<jenis>]` lebih dari 0 (**422** "Catatan biaya lainnya wajib diisi karena biayanya lebih dari 0"); maks 255 karakter |
| `disetujui_penyewa` | wajib `true` |
| `catatan_admin` | opsional |
| `status_pembayaran_tagihan` | `belum_dibayar`, `tunai`, atau `transfer` |
| `unit_perlu_servis` | boolean; jika `true`, wajib `servis[tingkat]` dan `servis[keperluan]` |
| `odometer_akhir` | wajib untuk semua jenis sewa, harus **lebih besar** dari odometer awal (sama persis ditolak), di preview maupun saat menyimpan: **422** `errors.odometer_akhir` "Odometer akhir harus lebih besar dari odometer awal (10.000 km)." Memperbarui `km_terakhir` unit, sehingga pengingat servis ikut bergerak |
| **Khusus `lepas_kunci`** | |
| `bbm_akhir`, `biaya_kekurangan_bbm`, `kebersihan` | wajib; `biaya_kekurangan_bbm` maks `maks_nominal_admin` (**422** "Biaya kekurangan BBM maksimal Rp 100.000.000") |

Total tagihan tambahan (denda + BBM + kerusakan + biaya tambahan) melebihi `maks_total_biaya` dijawab **422** `TOTAL_MELEBIHI_BATAS`, baik di preview maupun saat menyimpan (tidak ada yang disimpan).

**200:**
```json
{"data": {"status": "selesai",
  "ringkasan": {"biaya_sewa": 900000, "hari_terlambat": 1, "denda_keterlambatan": 300000,
                "kekurangan_bbm": 30000, "biaya_kerusakan": 200000, "biaya_lain": 0,
                "tagihan_tambahan": 530000, "total_akhir": 1430000},
  "tagihan_status": "belum", "jaminan_status": "ditahan", "unit_status": "tersedia"}}
```
Akibat: status `selesai`, kilometer unit diperbarui, `tagihan_tambahan` tercatat sebagai pembayaran berjenis `tambahan`. Unit menjadi `tersedia`, atau `dalam_perawatan` beserta catatan servis (asal pesanan) jika `unit_perlu_servis`. Jaminan (lepas kunci) **otomatis** `dikembalikan` bila tagihan tambahan 0 atau tagihan langsung lunas (`status_pembayaran_tagihan` `tunai` atau `transfer`), karena pegawai yang menerima mobil memegang jaminan. Bila tagihan belum lunas, jaminan `ditahan` dan otomatis `dikembalikan` begitu tagihan itu lunas lewat `POST .../tagihan/lunas`. Dengan sopir tidak punya jaminan (`jaminan_status` `null`).
Bila `RENTAL_BATASI_TANGGAL=true` (bawaan), penyelesaian sebelum `tgl_kembali` rencana (hari ini lebih awal) ditolak **409** `PENYELESAIAN_BELUM_WAKTUNYA`.
- **409** `STATUS_TIDAK_VALID`, **409** `PENYELESAIAN_BELUM_WAKTUNYA`, **422** validasi (mis. odometer akhir tidak lebih besar dari odometer awal, foto tidak ada).

### POST `/admin/pemesanan/{id}/setujui-pembatalan`
Status harus `pengajuan_pembatalan`. Konfirmasi "yakin?" di tampilan.
- **200:** status `dibatalkan`, unit dilepas (bisa dipesan lagi), pembayaran `dikembalikan`, dana kembali penuh. `refund.cara`: `midtrans` untuk QRIS (sistem memanggil refund Midtrans), `transfer_admin` untuk virtual account (admin mentransfer ke rekening yang diisi pelanggan di luar sistem, lalu menandai refund selesai).

### POST `/admin/pemesanan/{id}/refund-selesai`
Untuk semua pembayaran sewa `lunas` dengan `refund_cara = transfer_admin` dan `refund_selesai = false`, apa pun status pesanannya (pesanan dibatalkan, atau kelebihan bayar pada pesanan yang tetap aktif). Admin menekan ini setelah mentransfer di luar sistem. Bila satu pesanan punya lebih dari satu refund menunggu, kirim `id_pembayaran` (422 bila tidak).
- **200:** `refund_selesai = true` dan dicatat di log. **409** jika tidak ada refund yang menunggu.

### POST `/admin/pemesanan/{id}/tolak-pembatalan`
**200:** status kembali ke `status_sebelumnya`.

### POST `/admin/pemesanan/{id}/tagihan/lunas`
Status `selesai` dan tagihan `belum`. **200:** `tagihan_status` `lunas` dan `jaminan_status` (`dikembalikan` otomatis bila pesanan punya jaminan, `null` bila tidak). **409** jika tidak ada tagihan.

### POST `/admin/pemesanan/{id}/jaminan/kembalikan`
Status `selesai`, jenis `lepas_kunci`, jaminan `ditahan`. Dengan pengembalian otomatis, jalur manual ini hanya perlu untuk data lama yang jaminannya masih ditahan walau tagihan sudah lunas.
- **200:** jaminan `dikembalikan`. **409** `TAGIHAN_BELUM_LUNAS`: jaminan ditahan sampai tagihan lunas.

### PATCH `/admin/review/{id}`
Body: `tampil_di_katalog` (boolean). **200.** Dicatat di log.

## 10. Admin: servis

### GET `/admin/servis`
**200:** `ringkasan` (`unit_dalam_servis`, `unit_tersedia`, `total_biaya_bengkel`, `total_ditagih`, `total_ditanggung_perusahaan` = jumlah `biaya_ditanggung_perusahaan` tiap servis selesai). Tiap servis memuat `biaya_ditanggung_perusahaan` (`null` bila belum selesai atau dibatalkan) dan `biaya_bengkel` (`null` bila belum selesai atau dibatalkan; biaya hanya diisi saat servis diselesaikan, tidak ada estimasi dan `estimasi_biaya` yang dikirim diabaikan), `sedang_servis[]`, `riwayat[]`. Servis dari pengembalian memuat `asal_pesanan`. Tiap servis di `sedang_servis[]` dan `riwayat[]` juga memuat `tipe_id` dan `tipe_nama` unitnya. `tipe_nama` dan `unit` ("Nama Tahun plat", mis. `Brio 2022 N 4321 XY`) memakai format "Nama Tahun" supaya tipe bernama sama beda tahun terbedakan.

### GET `/admin/servis/status-unit`
Pengingat berkala per unit. **200:** daftar `unit` (tiap unit memuat `tipe_id` dan `tipe_nama` berformat "Nama Tahun", mis. `Avanza 2019`, untuk mengelompokkan per tipe; `unit` = "Nama Tahun plat"), `km_terakhir`, `servis_terakhir`, `km_sejak_servis`, `status` (`aman`, `segera`, `perlu_servis`, `sedang_diservis`; unit yang sedang diservis tidak diberi pengingat), `label_status` (teks tampilan, mis. `Sedang diservis`), `sedang_disewa` (boolean, ada pesanan `berjalan` untuk unit itu; tidak memblokir pemesanan baru, tetapi catat servis untuk unit itu ditolak 409 `UNIT_SEDANG_DISEWA`), `pesanan_berjalan` (`{id, nomor, tgl_kembali}` pesanan yang memakai unit, atau `null`), `sisa_km`. Aturan hitung ada di bagian 12.

### POST `/admin/servis`
| Field | Aturan |
|---|---|
| `id_kendaraan`, `jenis_servis`, `tingkat_servis`, `tgl_perawatan`, `bengkel` | wajib |
| `km_saat_ini` | opsional; tidak boleh lebih kecil dari `km_terakhir` |
| `catatan` | opsional |

- **201:** servis `berlangsung`, unit `dalam_perawatan` (hilang dari katalog), `km_terakhir` diperbarui.
- **409** `UNIT_SEDANG_DISEWA`: "unit sedang disewa, perawatan ditunda". **409** `UNIT_SUDAH_DALAM_SERVIS`.
- **409** `PESANAN_TERDAMPAK` (seperti PATCH status unit): kirim ulang dengan `konfirmasi: true` untuk tetap mencatat.
- **422** `km_saat_ini` lebih kecil dari sebelumnya.

### POST `/admin/servis/{id}/selesai`
Body `multipart/form-data` (seperti `POST /admin/servis`; tidak ada field file): `komponen[]` (ulangi field untuk tiap komponen, minimal satu, terbaca sebagai array string), `biaya_bengkel` (wajib, bilangan bulat 0 sampai `maks_nominal_admin`, bawaan 100.000.000; di atasnya **422** "Biaya bengkel maksimal Rp 100.000.000"), `km_saat_ini` (wajib, tidak boleh lebih kecil).
```
komponen[]: Oli mesin dan filter
komponen[]: Rem
biaya_bengkel: 850000
km_saat_ini: 46100
```
`biaya_ditagih_ke_penyewa` bukan input dan bila dikirim diabaikan (tanpa 422). Nilainya dihitung saat selesai dan disimpan: bila servis berasal dari pengembalian (`asal_pesanan` terisi), sama dengan `biaya_kerusakan` pengembalian pesanan itu (jumlah biaya kondisi selain `baik`); servis manual, termasuk servis yang dibuat ulang setelah yang dari pengembalian dibatalkan, bernilai 0. Ini taksiran kerusakan dari pengembalian, bukan jumlah yang sudah dibayar penyewa (tagihan bisa masih `belum`). Satu pesanan hanya punya satu servis asal (unik).
- **200:** servis `selesai`, unit `tersedia`, `km_berikutnya = km_saat_ini + interval_km`, `tgl_berikutnya = tanggal selesai + 6 bulan`, `biaya_ditanggung_perusahaan = max(0, biaya_bengkel - biaya_ditagih)` (tidak pernah negatif), masuk riwayat.

### POST `/admin/servis/{id}/batal`
**200:** servis `dibatalkan`, unit `tersedia`.

### PUT `/admin/servis/interval`
Body: `interval_km` (> 0, bawaan 5000). **200:** status pengingat dihitung ulang.

## 11. Admin: dashboard dan laporan

### GET `/admin/dashboard`
**200:**
```json
{"data": {
  "hitungan": {"menunggu_pembayaran": 1, "dikonfirmasi": 2, "berjalan": 1, "pengajuan_pembatalan": 1,
               "unit_tersedia": 4, "unit_dalam_servis": 1},
  "tugas_admin": [{"id": 12, "jenis": "pengajuan_pembatalan", "keterangan": "..."}],
  "pengingat_servis": [{"id_kendaraan": 3, "plat_nomor": "N 1234 AB", "status": "segera"}]
}}
```
Nama mobil di keterangan tugas memakai format "Nama Tahun" (mis. "Serahkan Brio 2022 (PSN-0015) ..."). `tugas_admin` berisi pengajuan pembatalan, Serahkan unit (mulai hari ini atau besok), pengembalian jatuh tempo, tagihan belum dibayar, dan jaminan yang siap dikembalikan.

### GET `/admin/laporan`
| Query | Aturan |
|---|---|
| `periode` | `7` (bawaan), `30`, `bulan_ini`, `bulan_lalu`; dihitung dari `tgl_mulai` |
| `status` | opsional, satu nilai `pemesanan.status` |

**200:**
```json
{"data": {"periode": {"dari": "2026-10-23", "sampai": "2026-10-29"},
  "ringkasan": {"total_pendapatan": 3200000, "jumlah_transaksi": 6, "jumlah_dibatalkan": 1,
                "per_status": {"dikonfirmasi": 2, "berjalan": 1, "selesai": 2, "dibatalkan": 1}},
  "data": [{"tgl_mulai": "...", "nomor": "...", "pelanggan": "...", "unit": "Brio 2022 N 1234 AB", "status": "...", "sewa": 900000, "tagihan_tambahan": 0}]}}
```
`unit` di laporan (dan PDF-nya) berformat "Nama Tahun plat", mis. `Brio 2022 N 1234 AB` (tanpa plat bila belum ada unit: `Brio 2022`). `total_pendapatan` hanya menjumlah pesanan berstatus `dikonfirmasi`, `berjalan`, dan `selesai` (biaya sewa + tagihan tambahan). Biaya sewa memakai `total_biaya`, yang baru bertambah saat perpanjangan lunas, sehingga perpanjangan yang masih menunggu, gagal, atau kedaluwarsa tidak dihitung. Jika `data` kosong, tampilan menampilkan "tidak ada data pada periode ini" dan admin memilih periode lain (respons tetap 200).

### GET `/admin/laporan/pdf`
Query sama. **200** `application/pdf` (periode, tabel, jumlah transaksi, total pendapatan). **409** `DATA_KOSONG` jika tidak ada data (tombol PDF dinonaktifkan di tampilan).

## 12. Aturan hitung (server)

1. **Ketersediaan tipe pada rentang `[tgl_mulai, tgl_kembali]`:**
   - `kapasitas` = jumlah unit tipe dengan status `tersedia` (tidak `dalam_perawatan` atau `tidak_tersedia`).
   - `terpakai` = jumlah pesanan tipe yang rentangnya beririsan dengan status `menunggu_pembayaran` (yang belum lewat `batas_pembayaran`), `dikonfirmasi`, `berjalan`, atau `pengajuan_pembatalan`.
   - `sisa_unit = kapasitas - terpakai` (nilai minimum di antara semua hari pada rentang). Tersedia jika `sisa_unit >= 1`.
   - Per transmisi T, lepas kunci maupun dengan sopir (pemesanan baru, bayar ulang, perpanjangan, webhook pembayaran terlambat; juga `sisa_per_transmisi` dan filter `transmisi` katalog): per hari `min(kapasitas_T - terpakai_T, kapasitas - terpakai)`, dengan `kapasitas_T` unit tersedia bertransmisi T dan `terpakai_T` semua pesanan bertransmisi T. Pesanan yang sudah diserahkan dihitung menurut transmisi unitnya. Pesanan lama dengan sopir (transmisi `null`) yang belum diserahkan boleh memakai unit mana saja, jadi hanya ikut di suku kedua.
   - `sisa_unit` tidak melebihi sisa manual + sisa matic: satu pesanan butuh transmisi yang sama selama seluruh rentang.
   - Untuk `dengan_sopir`, `jumlah_sopir` (pengaturan) juga dihitung dengan cara yang sama; pengaturan kosong berarti tidak dibatasi.
2. **Tanggal kembali:** `tgl_kembali = tgl_mulai + durasi - 1`.
3. **Biaya sewa:** `total_biaya = tarif_per_hari × durasi`; tarif dari tipe sesuai `jenis_sewa` dan `transmisi`.
4. **Denda keterlambatan:** `hari_terlambat = max(0, tanggal_kembali_aktual - tgl_kembali)` (selisih tanggal kalender; sampai 23.59 tanggal kembali tidak terlambat). `denda = hari_terlambat × tarif_per_hari` pesanan itu. `tgl_kembali` yang dipakai adalah yang sudah diperbarui oleh perpanjangan lunas.
5. **Tagihan tambahan:** `denda + biaya_kekurangan_bbm + jumlah biaya kerusakan + jumlah biaya_tambahan`.
6. **Status servis unit:** dari servis `selesai` terakhir. `perlu_servis` jika `km_terakhir >= km_berikutnya` atau hari ini `>= tgl_berikutnya`. `segera` jika sisa km `<= 1000` atau sisa hari `<= 30`. `aman` selain itu. Unit yang belum pernah diservis memakai patokan saat diinput: `km_berikutnya = km_awal + interval_km` (`km_awal` = kilometer saat unit dibuat, default 0) dan `tgl_berikutnya = tanggal unit dibuat + 6 bulan`; `servis_terakhir` tetap `null` dan `km_sejak_servis` dihitung dari `km_awal`. Setelah ada servis selesai, patokan pindah ke servis terakhir.
7. **Batas pembatalan:** pengajuan hanya jika hari ini `<= tgl_mulai - 1 hari`.
8. **Peringatan pesanan terdampak:** `kapasitas` tipe setelah unit dinonaktifkan atau diservis dibandingkan dengan jumlah pesanan `dikonfirmasi` (belum punya plat) yang beririsan pada tanggal yang sama; jika kurang, kembalikan `PESANAN_TERDAMPAK`. Diperiksa juga khusus transmisi unit itu: jumlah unit cukup tetapi bukan transmisi yang dipesan tetap memberi peringatan.

## 13. Catatan implementasi

- **Transaksi dan kunci:** `POST /pemesanan` dan `POST /admin/pemesanan/{id}/serah-terima` memakai transaksi database dengan `lockForUpdate()` pada unit atau tipe, agar dua pemesan tidak mengambil unit terakhir yang sama. Serah terima memeriksa ulang ketersediaan.
- **Log aktivitas:** setiap aksi admin menulis ke `log_aktivitas` (`id_akun`, `aksi`, `objek`, `id_objek`, `waktu`). Aksi sistem (webhook, scheduler) memakai pelaku "Sistem".
- **Pembatasan data per peran:** gunakan API Resource terpisah untuk user dan admin. Resource user tidak memuat `catatan_admin`, `log_aktivitas`, `no_identitas`, atau detail internal kendaraan. Filter kepemilikan: `where id_pelanggan = user saat ini`.
- **Pembatasan laju:** login 20 per menit per IP, 5 gagal per menit per email dan IP, dan 10 gagal per jam per email; lupa kata sandi 5 per menit per IP dan 3 per jam per email; reset kata sandi 5 per menit per IP; registrasi 30 per jam per IP dan 5 per jam per email; kirim ulang verifikasi 3 per jam per email dan 20 per jam per IP (kegagalan server mengirim tidak dihitung). Lewat batas dijawab 429 `TERLALU_BANYAK_PERCOBAAN`.
- **Berkas:** foto disimpan di penyimpanan privat untuk kondisi unit, dan publik untuk foto tipe.
- **Midtrans:** gunakan sandbox saat pengembangan. Aplikasi harus bisa menerima webhook (server publik atau tunnel) saat demo.
- **Status pembayaran dan refund:** refund QRIS dipicu lewat Midtrans saat admin menyetujui pembatalan. Refund virtual account ditandai `dikembalikan` oleh admin lewat `/refund-selesai` setelah ditransfer di luar sistem.
- **Database transaction:** `POST /pemesanan` dan pengecekan ulang di webhook berjalan dalam satu transaksi dengan `lockForUpdate()` pada tipe, sehingga siapa yang tiba lebih dulu mendapat jatah dan yang kedua ditolak tanpa tagihan.
- **Tugas terjadwal tambahan:** pesanan `dikonfirmasi` yang lewat tanggal kembali tanpa serah terima ditutup menjadi `dibatalkan` (alasan `tidak_diambil`), pembayaran tetap `lunas`, tanpa refund.

## 14. Pemetaan flowchart ke endpoint

| Halaman flowchart | Endpoint |
|---|---|
| admin&user-log&register | `/auth/register`, `/auth/verifikasi-email`, `/auth/kirim-ulang-verifikasi`, `/auth/login`, `/auth/lupa-password`, `/auth/reset-password` |
| User-Profile User | `/profil`, `/profil/password` |
| user-pesan mobil | `/katalog/tipe`, `/katalog/tipe/{id}`, `/pemesanan`, `/pemesanan/{id}/pembayaran`, `/webhook/midtrans`, `/pemesanan/{id}/nota` |
| usert-cek riwayat transaksi, user-Lihat Detail Pesanan | `/pemesanan`, `/pemesanan/{id}`, `/pemesanan/{id}/review` |
| user-Batalkan Pemesanan | `/pemesanan/{id}/batalkan`, `/pemesanan/{id}/ajukan-pembatalan` |
| admin-Update, Input, dan Hapus Data Kendaraan | `/admin/tipe`, `/admin/unit`, `/admin/unit/{id}/status`, `/admin/sampah`, `/admin/tipe/{id}/pulihkan`, `/admin/unit/{id}/pulihkan`, `/admin/sampah/tipe/{id}`, `/admin/sampah/unit/{id}` |
| admin-Lihat Detail Pesanan | `/admin/pemesanan`, `/admin/pemesanan/{id}`, `/admin/pemesanan/{id}/unit-tersedia`, `/serah-terima`, `/refund-selesai`, `/tagihan/*`, `/jaminan/kembalikan`, `/admin/review/{id}` |
| admin-pengembalian mobil dan biaya tambahan | `/admin/pemesanan/{id}/pengembalian/preview`, `/pengembalian` |
| admin-Ubah Status Pemesanan | `/admin/pemesanan/{id}/setujui-pembatalan`, `/tolak-pembatalan` |
| admin-Perawatan Mobil Berkala | `/admin/servis`, `/admin/servis/status-unit`, `/admin/servis/{id}/selesai`, `/batal`, `/admin/servis/interval` |
| admin-Laporan Transaksi | `/admin/laporan`, `/admin/laporan/pdf` |
| Dashboard admin | `/admin/dashboard` |

## 15. Kode galat bisnis

| Kode | Status | Arti |
|---|---|---|
| `KREDENSIAL_SALAH` | 401 | email atau kata sandi salah |
| `EMAIL_BELUM_TERVERIFIKASI` | 403 | akun user lama (alur sebelum pendaftaran tertunda) belum memverifikasi email |
| `TOKEN_TIDAK_VALID` | 422 | token verifikasi email atau reset kata sandi salah, email tidak cocok, sudah diganti, atau (reset) sudah dipakai |
| `TOKEN_SUDAH_DIPAKAI` | 422 | tautan verifikasi email sudah dipakai dan akunnya sudah terverifikasi |
| `TOKEN_KEDALUWARSA` | 422 | token verifikasi email (10 menit) atau reset kata sandi (60 menit) lewat masa berlaku |
| `TOTAL_MELEBIHI_BATAS` | 422 | total biaya pesanan, bayar ulang, perpanjangan, atau tagihan tambahan pengembalian melebihi `RENTAL_MAKS_TOTAL_BIAYA` (bawaan 300.000.000); ditolak sebelum Midtrans dan sebelum disimpan |
| `DURASI_MELEBIHI_BATAS` | 422 | durasi pesanan melebihi `maks_durasi` (30 hari) |
| `AKUN_NONAKTIF` | 403 | akun admin nonaktif |
| `EMAIL_TIDAK_TERDAFTAR` | 404 | email kirim ulang verifikasi tidak ada di akun maupun pendaftaran tertunda |
| `EMAIL_SUDAH_TERVERIFIKASI` | 409 | kirim ulang verifikasi untuk akun yang sudah terverifikasi |
| `EMAIL_SUDAH_TERDAFTAR` | 409 | verifikasi email saat akun dengan email itu sudah ada |
| `EMAIL_GAGAL_DIKIRIM` | 503 | kirim ulang verifikasi: server gagal mengirim email; tidak memakan jatah |
| `TAGIHAN_BELUM_LUNAS` | 409 | user masih punya tagihan tambahan belum lunas (pesanan baru, atau review pesanan itu) |
| `PESANAN_MENUNGGU_ADA` | 409 | sudah ada satu pesanan menunggu pembayaran |
| `UNIT_TIDAK_TERSEDIA` | 409 | tidak ada unit tipe itu pada tanggal tersebut |
| `TRANSMISI_TIDAK_TERSEDIA` | 422 | semua jenis sewa: tipe masih punya unit kosong, tetapi bukan transmisi yang dipilih (pesan baru, bayar ulang, perpanjang) |
| `SOPIR_TIDAK_TERSEDIA` | 409 | sopir tidak cukup pada tanggal itu |
| `PEMBAYARAN_KEDALUWARSA` | 409 | lewat batas 1 jam |
| `PERPANJANGAN_MENUNGGU` | 409 | sudah ada perpanjangan menunggu pembayaran (perpanjangan baru, atau penyelesaian oleh admin) |
| `LEWAT_BATAS_H1` | 409 | pengajuan pembatalan lewat H-1 |
| `STATUS_TIDAK_VALID` | 409 | aksi tidak boleh pada status pesanan saat ini |
| `SUDAH_ADA_REVIEW` | 409 | review hanya sekali per pesanan |
| `TIPE_MASIH_DIPAKAI` | 409 | tipe masih punya unit atau pemesanan |
| `UNIT_PUNYA_PEMESANAN` | 409 | tipe unit tidak bisa diubah karena unit pernah dipakai pemesanan |
| `UNIT_SEDANG_DISEWA` | 409 | unit tidak bisa dihapus karena ada pesanan berjalan |
| `UNIT_DALAM_SERVIS` | 409 | unit tidak bisa dihapus karena sedang dalam servis |
| `UNIT_PUNYA_RIWAYAT` | 409 | hapus permanen unit berriwayat ditolak; pulihkan saja |
| `UNIT_SEDANG_DISEWA` | 409 | unit disewa, tidak bisa diubah atau diservis |
| `UNIT_DALAM_SERVIS` / `UNIT_SUDAH_DALAM_SERVIS` | 409 | unit sudah dalam servis |
| `UNIT_SUDAH_DIPAKAI` | 409 | unit yang dipilih sudah tidak bebas saat serah terima |
| `PESANAN_TERDAMPAK` | 409 | peringatan, kirim ulang dengan `konfirmasi: true` |
| `TAGIHAN_BELUM_LUNAS` (admin) | 409 | jaminan ditahan sampai tagihan lunas |
| `DATA_KOSONG` | 409 | laporan PDF tidak ada datanya |


### Tagihan tambahan di respons pesanan
Daftar dan detail pesanan (pelanggan dan admin) memuat tiga field turunan; status pesanan di database tetap `selesai`:

- `tagihan_tambahan`: `null`, atau `{"jumlah": 530000, "catatan": "Denda keterlambatan: 2 hari\nKerusakan depan: Bemper penyok\nBiaya antar: Di luar area yang ditentukan", "status": "menunggu|lunas", "lunas": false}`. `catatan` memuat jenis dan alasan tiap komponen (satu baris per komponen) dan disimpan di kolom `pembayaran.catatan`.
- `tagihan_tambahan_belum_lunas`: `true` bila ada tagihan tambahan berstatus `menunggu`.
- `perpanjangan`: `null` bila belum pernah diperpanjang; selain itu `{"jumlah_hari": 2, "biaya": 600000, "status": "menunggu|lunas|gagal", "menunggu": null}`. `jumlah_hari` dan `biaya` hanya menjumlah yang sudah lunas; `status` = `menunggu` bila ada permintaan yang belum lewat batas bayar, selain itu `lunas` bila ada yang lunas, selain itu `gagal`; `menunggu` berisi `{tambah_hari, jumlah, batas_pembayaran}` selama menunggu. Riwayat pembayaran di detail admin memuat `jenis: perpanjangan` dan `tambah_hari`.
- `label_status_tampilan`: teks status untuk tampilan, mis. `Selesai, menunggu pelunasan tagihan` bila pesanan `selesai` dan tagihan belum lunas.

Detail pesanan admin memuat `unit_perlu_servis_awal` (true bila pesanan `berjalan` dan pengingat unit `perlu_servis`): tampilan memakainya sebagai nilai awal centang `unit_perlu_servis` di form pengembalian, admin tetap bisa mengubahnya. Riwayat pembayaran di detail admin juga memuat `catatan`. Daftar servis `sedang_servis` dan `riwayat` memuat `catatan` (isi dari saat servis dicatat).
