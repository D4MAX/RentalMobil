import Link from "next/link";
import { Suspense } from "react";
import KartuAkun from "@/components/akun/KartuAkun";
import EmailTujuan from "@/components/akun/EmailTujuan";
import KirimUlang from "@/components/akun/KirimUlang";
import PantauVerifikasi from "@/components/akun/PantauVerifikasi";
import PeringatanKirim from "@/components/akun/PeringatanKirim";
import { EnvelopeSimple } from "@/components/ui/ikon";

export const metadata = { title: "Cek Email" };

// ?dari=masuk: datang dari tautan kirim ulang di halaman masuk atau daftar, jadi belum ada email baru yang dikirim.
// ?terkirim=0: pendaftaran tersimpan, tetapi email verifikasinya gagal dikirim.
export default function HalamanCekEmail({ searchParams }) {
  return (
    <KartuAkun
      banner="VERIFIKASI EMAIL"
      judul={
        <>
          <span className="ikon-akun">
            <EnvelopeSimple size={40} aria-hidden="true" />
          </span>
          <Suspense fallback={"\u00a0"}>
            <Judul searchParams={searchParams} />
          </Suspense>
        </>
      }
    >
      <div className="tengah">
        <Isi searchParams={searchParams} />
        <p className="tautan-akun">
          <Link className="tautan" href="/masuk">
            Kembali ke Login
          </Link>
        </p>
        <PantauVerifikasi />
      </div>
    </KartuAkun>
  );
}

async function Judul({ searchParams }) {
  const { dari, terkirim } = await searchParams;
  return dari === "masuk" || terkirim === "0" ? "Kirim ulang email verifikasi" : "Cek email Anda";
}

async function Isi({ searchParams }) {
  const { dari, terkirim } = await searchParams;
  if (dari === "masuk") {
    return (
      <>
        <p className="pengantar">
          Jika email ini pernah didaftarkan dan belum diverifikasi, kami akan mengirim ulang tautannya.
        </p>
        <KirimUlang pakaiIsian />
      </>
    );
  }
  if (terkirim === "0") {
    return (
      <>
        <PeringatanKirim />
        <p className="pengantar">
          {"Tautan verifikasi akan dikirim ulang ke "}
          <EmailTujuan />.
        </p>
        <KirimUlang />
      </>
    );
  }
  return (
    <>
      <p className="pengantar">
        {"Kami mengirim tautan verifikasi ke "}
        <EmailTujuan />. Akun Anda baru dibuat setelah tautan itu diklik.
      </p>
      <ol className="langkah-akun">
        <li>Buka email Anda</li>
        <li>Klik tombol Verifikasi</li>
        <li>Masuk ke akun</li>
      </ol>
      <p className="catatan-akun">
        Tautan berlaku 10 menit.
        <br />
        Tidak menerima? Cek folder spam.
      </p>
      <KirimUlang />
    </>
  );
}
