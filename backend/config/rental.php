<?php

return [
    // Tautan di email mengarah ke aplikasi tampilan (frontend)
    'frontend_url' => rtrim(env('FRONTEND_URL', 'http://localhost:5173'), '/'),

    // Masa berlaku token login (menit), berlaku sebagai idle timeout: setiap permintaan terautentikasi yang berhasil memperpanjang
    // expires_at (hanya bila sisa waktu tinggal separuh, lihat PerpanjangToken). Diatur lewat TOKEN_ADMIN_MENIT dan TOKEN_USER_MENIT.
    'token_admin_menit' => (int) env('TOKEN_ADMIN_MENIT', 120),
    'token_user_menit' => (int) env('TOKEN_USER_MENIT', 120),

    // Masa berlaku tautan verifikasi email (menit). Diatur lewat VERIFIKASI_MENIT; token reset kata sandi memakai reset_menit.
    'verifikasi_menit' => max(1, (int) env('VERIFIKASI_MENIT', 10)),
    // Akun user belum terverifikasi baru bisa ditimpa pendaftaran ulang (email sama) setelah sekian menit sejak dibuat.
    // Sebelum itu pendaftaran ulang ditolak, supaya orang lain tidak bisa memasang kata sandinya sendiri di akun yang baru dibuat.
    'daftar_ulang_tunggu_menit' => (int) env('DAFTAR_ULANG_TUNGGU_MENIT', 60),

    // Masa berlaku token reset kata sandi (menit)
    'reset_menit' => 60,

    // Akun admin awal (seeder). Kata sandi diatur lewat ADMIN_PASSWORD; kosong memakai nilai bawaan (ditolak di production).
    'admin_email' => env('ADMIN_EMAIL', 'admin@rental.test'),
    'admin_password' => env('ADMIN_PASSWORD') ?: 'rahasia1',
    'admin_nama' => env('ADMIN_NAMA', 'Admin Utama'),

    // Aturan tanggal pemesanan
    'maks_hari_ke_depan' => 30,
    'maks_durasi' => 30,
    'batas_bayar_menit' => 60,
    // Batas tarif per hari tiap jenis sewa di form tipe (RENTAL_MAKS_TARIF_PER_HARI) dan batas total biaya satu pesanan
    // (RENTAL_MAKS_TOTAL_BIAYA, bawaan tarif maks x durasi maks). Pesanan di atas batas ditolak 422 sebelum Midtrans dipanggil
    // (gross_amount Midtrans maks 99.999.999.999; tanpa batas ini tarif tidak wajar berujung 502).
    'maks_tarif_per_hari' => (int) env('RENTAL_MAKS_TARIF_PER_HARI', 10000000),
    'maks_total_biaya' => (int) env('RENTAL_MAKS_TOTAL_BIAYA', 300000000),
    // Batas tiap nominal yang diinput admin: biaya kerusakan per bagian, biaya tambahan per jenis, kekurangan BBM, biaya bengkel
    // (RENTAL_MAKS_NOMINAL_ADMIN). Total tagihan tambahan pengembalian tetap dibatasi maks_total_biaya.
    'maks_nominal_admin' => (int) env('RENTAL_MAKS_NOMINAL_ADMIN', 100000000),
    // Maksimal foto galeri per tipe (RENTAL_MAKS_FOTO_TIPE); thumbnail terpisah dan tidak dihitung
    'maks_foto_tipe' => max(1, (int) env('RENTAL_MAKS_FOTO_TIPE', 5)),
    // Perpanjang sewa: maksimal hari tambahan per permintaan (RENTAL_MAKS_PERPANJANG_HARI)
    'maks_perpanjang_hari' => max(1, (int) env('RENTAL_MAKS_PERPANJANG_HARI', 7)),

    // Serah terima hanya pada atau setelah tgl_mulai, penyelesaian hanya pada atau setelah tgl_kembali. Matikan (RENTAL_BATASI_TANGGAL=false) untuk demo dan uji manual.
    'batasi_tanggal' => filter_var(env('RENTAL_BATASI_TANGGAL', true), FILTER_VALIDATE_BOOLEAN),

    // Jam serah lepas kunci (ambil di kantor atau diantar)
    'jam_serah_mulai' => '07:00',
    'jam_serah_akhir' => '21:00',

    // Kota yang dihitung Malang Raya (huruf kecil); selain itu luar_malang_raya
    'kota_malang_raya' => ['kota malang', 'kabupaten malang', 'kota batu'],

    // php artisan demo:reset: satu-satunya database yang boleh direset, dan folder upload milik aplikasi ini (per disk).
    // Nama lain ditolak. Diatur lewat DEMO_RESET_DATABASE; rentalmobil dan rentalmobil_test (proyek lain) selalu ditolak, apa pun isinya.
    'demo_reset_database' => env('DEMO_RESET_DATABASE', 'rental_mobil'),
    'demo_reset_terlarang' => ['rentalmobil', 'rentalmobil_test'],
    'folder_upload' => [
        'public' => ['tipe', 'profil'],
        'local' => ['jaminan', 'serah-terima', 'pengembalian'],
    ],

    // php artisan pelanggan:hapus {email}: khusus pengujian, menghapus satu akun pelanggan beserta datanya. Bawaan false (ditolak);
    // set RENTAL_IZINKAN_HAPUS_PELANGGAN=true hanya selama pengujian, termasuk di server (APP_ENV=production).
    'izinkan_hapus_pelanggan' => filter_var(env('RENTAL_IZINKAN_HAPUS_PELANGGAN', false), FILTER_VALIDATE_BOOLEAN),

    // php artisan db:seed --class=KatalogDemoSeeder: di APP_ENV=local langsung jalan, selain itu ditolak kecuali
    // RENTAL_IZINKAN_SEED_DEMO=true. Hanya menambah tipe yang belum ada; kembalikan ke false setelah dipakai.
    'izinkan_seed_demo' => filter_var(env('RENTAL_IZINKAN_SEED_DEMO', false), FILTER_VALIDATE_BOOLEAN),

    // Tempat sampah tipe dan unit: lama (hari) sebelum dibuang permanen oleh `php artisan sampah:bersihkan` (terjadwal harian)
    'hari_sampah' => (int) env('HARI_SAMPAH', 30),

    // Interval servis bawaan (km); nilai aktif ada di tabel pengaturan
    'interval_km' => 5000,
    'interval_bulan' => 6,
];
