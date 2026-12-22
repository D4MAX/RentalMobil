"use client";

import { useState } from "react";
import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { api } from "@/lib/api";
import { useKirim } from "@/lib/useKirim";
import { AlertGalat, GalatKolom, tandai } from "@/components/ui/Galat";
import { CircleNotch } from "@/components/ui/ikon";

// Tombol kirim ulang tautan verifikasi (halaman Cek Email dan Verifikasi gagal). Tanpa ?email= kolom email ditampilkan.
export default function KirimUlang({ pakaiIsian: isian = false }) {
  const router = useRouter();
  const params = useSearchParams();
  const emailUrl = params.get("email") || "";
  const belumTerkirim = params.get("terkirim") === "0"; // email pertama gagal dikirim saat mendaftar
  const pakaiIsian = isian || !emailUrl;
  const { sibuk, galat, kirim } = useKirim();
  const [terkirim, setTerkirim] = useState("");
  // satu tombol utama per kartu: kirim ulang jadi sekunder bila bukan aksi pokok atau tombol Masuk/Daftar ulang tampil
  const utama = (isian || belumTerkirim) && galat?.status !== 409 && galat?.status !== 404;

  async function onSubmit(e) {
    e.preventDefault();
    const email = pakaiIsian ? String(new FormData(e.currentTarget).get("email")).trim() : emailUrl;
    setTerkirim("");
    await kirim(async () => {
      try {
        await api.post("/auth/kirim-ulang-verifikasi", { json: { email }, auth: false });
      } catch (err) {
        // 404: data pendaftaran tertunda tidak ada atau kedaluwarsa (akun baru dibuat setelah tautan diklik)
        if (err.status === 404)
          err.message = "Data pendaftaran tidak ditemukan atau sudah kedaluwarsa. Silakan daftar ulang.";
        if (err.status === 409) err.message = "Email sudah terverifikasi. Silakan masuk.";
        if (err.status === 429) err.message = "Terlalu banyak percobaan. Coba lagi beberapa saat lagi.";
        if (err.code === "EMAIL_GAGAL_DIKIRIM")
          err.message = "Email belum bisa dikirim saat ini. Coba lagi beberapa saat lagi.";
        throw err;
      }
      setTerkirim(email);
      // email sudah terkirim: peringatan diganti langkah-langkah biasa
      if (belumTerkirim) router.replace("/cek-email?email=" + encodeURIComponent(email));
    });
  }

  return (
    <form className="form-umum" onSubmit={onSubmit}>
      <AlertGalat galat={galat} />
      {galat?.status === 409 && (
        <p>
          <Link className="btn blok" href="/masuk">
            Masuk
          </Link>
        </p>
      )}
      {galat?.status === 404 && (
        <p>
          <Link className="btn blok" href="/daftar">
            Daftar ulang
          </Link>
        </p>
      )}
      {terkirim && (
        <div className="alert sukses" role="status">
          Tautan verifikasi baru sudah dikirim ke {terkirim}. Tautan lama tidak berlaku lagi.
        </div>
      )}
      {pakaiIsian && (
        <div className="field">
          <label htmlFor="email-ulang">Email</label>
          <input
            id="email-ulang"
            name="email"
            type="email"
            required
            defaultValue={emailUrl}
            autoComplete="email"
            {...tandai(galat, "email")}
          />
          <GalatKolom galat={galat} nama="email" />
        </div>
      )}
      <button className={utama ? "btn blok" : "btn garis blok"} type="submit" disabled={sibuk}>
        {sibuk && <CircleNotch className="ikon-putar" size={18} weight="bold" aria-hidden="true" />}
        {sibuk ? "Mengirim..." : "Kirim ulang email verifikasi"}
      </button>
      <p className="hint batas-kirim">Kirim ulang maksimal 3 kali per jam.</p>
    </form>
  );
}
