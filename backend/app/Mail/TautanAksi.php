<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

/**
 * Email bertautan aksi (verifikasi email, reset kata sandi). Bagian HTML menampilkan tautan sebagai tombol;
 * bagian teks polos tetap memuat URL apa adanya. $menit = masa berlaku tautan, $tokenCadangan tampil di bawah tautan.
 */
class TautanAksi extends Mailable
{
    /** Nama yang dilihat penerima sebagai pengirim (MAIL_FROM_NAME, bawaan APP_NAME). */
    public string $aplikasi;

    public function __construct(
        public string $subjek,
        public string $tujuan,
        public string $label,
        public string $url,
        public int $menit,
        public ?string $nama = null,
        public ?string $tokenCadangan = null,
    ) {
        $this->aplikasi = (string) config('mail.from.name');
        // Nama diisi bebas oleh pendaftar, yang belum tentu pemilik email: yang mirip tautan tidak ditampilkan (celah phishing)
        $nama = Str::squish((string) $nama);
        $this->nama = $nama === '' || preg_match('~[/:@]|\.\S~', $nama) ? null : $nama;
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjek);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.tautan-aksi', text: 'mail.tautan-aksi-teks');
    }

    /** Isi bagian teks polos, sama dengan yang dikirim. */
    public function teks(): string
    {
        return view('mail.tautan-aksi-teks', $this->buildViewData())->render();
    }
}
