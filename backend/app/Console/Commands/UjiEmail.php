<?php

namespace App\Console\Commands;

use App\Support\PemeriksaanGateway;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/** Kirim satu email uji dengan pengaturan MAIL_* yang aktif, supaya salah konfigurasi ketahuan sebelum pelanggan mendaftar. */
class UjiEmail extends Command
{
    protected $signature = 'email:uji {email : satu alamat email tujuan}';

    protected $description = 'Kirim email uji ke satu alamat untuk memeriksa pengaturan MAIL_*';

    public function handle(): int
    {
        $email = trim((string) $this->argument('email'));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Ditolak: isi tepat satu alamat email.');

            return self::FAILURE;
        }

        $mailer = config('mail.default');
        $this->line("Mailer: {$mailer}, pengirim: ".config('mail.from.address').', tautan email: '.config('rental.frontend_url'));
        foreach (PemeriksaanGateway::masalahMail(config('mail')) as $masalah) {
            $this->warn($masalah);
        }

        try {
            Mail::raw('Ini email uji dari '.config('mail.from.name').'. Bila Anda menerimanya, pengaturan email sudah benar.',
                fn ($pesan) => $pesan->to($email)->subject('Email uji '.config('mail.from.name')));
        } catch (\Throwable $e) {
            $this->error('Gagal mengirim: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Email uji diserahkan ke mailer {$mailer}. Pastikan sampai di kotak masuk atau folder spam {$email}.");

        return self::SUCCESS;
    }
}
