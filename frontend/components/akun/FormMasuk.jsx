"use client";

import Link from "next/link";
import { useState } from "react";
import { useRouter, useSearchParams } from "next/navigation";
import { api, nextAman, sesi, tujuanSetelahLogin } from "@/lib/api";
import { useKirim } from "@/lib/useKirim";
import { AlertGalat, GalatKolom, tandai } from "@/components/ui/Galat";
import InputSandi from "@/components/akun/InputSandi";

// Form login pelanggan dan admin (POST /auth/login). Admin ke dashboard admin, pelanggan ke beranda; ?next= didahulukan.
export default function FormMasuk() {
  const router = useRouter();
  const q = useSearchParams();
  const { sibuk, galat, kirim } = useKirim();
  const [emailTerakhir, setEmailTerakhir] = useState("");

  async function onSubmit(e) {
    e.preventDefault();
    const fd = new FormData(e.currentTarget);
    const email = String(fd.get("email")).trim();
    setEmailTerakhir(email);
    await kirim(async () => {
      const res = await api.post("/auth/login", { json: { email, password: fd.get("password") }, auth: false });
      const d = res.data;
      // Satu halaman login untuk pelanggan dan admin: tujuan sesudah login mengikuti peran akun.
      sesi.set(d);
      const aman = nextAman(q.get("next"), d.user.role);
      router.replace(aman || tujuanSetelahLogin(d));
    });
  }

  return (
    <form className="form-umum" onSubmit={onSubmit} noValidate={false}>
      {q.get("sesi") === "habis" && (
        <div className="alert info" role="status">
          Sesi berakhir, silakan masuk lagi.
        </div>
      )}
      {q.get("reset") === "1" && (
        <div className="alert sukses" role="status">
          Kata sandi berhasil diganti. Silakan login dengan kata sandi baru.
        </div>
      )}
      {q.get("verif") === "1" && (
        <div className="alert sukses" role="status">
          Email berhasil diverifikasi. Silakan login.
        </div>
      )}
      <AlertGalat galat={galat} />
      {galat?.code === "EMAIL_BELUM_TERVERIFIKASI" && <KirimUlangSingkat email={emailTerakhir} />}
      <div className="field">
        <label htmlFor="email">Email</label>
        <input id="email" name="email" type="email" required autoComplete="username" {...tandai(galat, "email")} />
        <GalatKolom galat={galat} nama="email" />
      </div>
      <div className="field">
        <label htmlFor="sandi">Kata sandi</label>
        <InputSandi
          id="sandi"
          name="password"
          required
          autoComplete="current-password"
          {...tandai(galat, "password")}
        />
        <GalatKolom galat={galat} nama="password" />
        <p className="hint">
          <Link href="/lupa-sandi" className="tautan">
            Lupa Kata Sandi?
          </Link>
        </p>
      </div>
      <button className="btn blok" type="submit" disabled={sibuk}>
        {sibuk ? "Masuk..." : "Login"}
      </button>
    </form>
  );
}

function KirimUlangSingkat({ email }) {
  const { sibuk, galat, kirim } = useKirim();
  const [terkirim, setTerkirim] = useState(false);
  if (terkirim) {
    return <p className="kecil">Tautan verifikasi baru sudah dikirim ke {email}. Cek kotak masuk atau folder spam.</p>;
  }
  return (
    <div className="kecil">
      <AlertGalat
        galat={
          galat &&
          (galat.status === 429 ? { message: "Tautan sudah dikirim 3 kali dalam satu jam. Coba lagi nanti." } : galat)
        }
      />
      <button
        type="button"
        className="btn garis sm"
        disabled={sibuk}
        onClick={() =>
          kirim(async () => {
            await api.post("/auth/kirim-ulang-verifikasi", { json: { email }, auth: false });
            setTerkirim(true);
          })
        }
      >
        {sibuk ? "Mengirim..." : "Kirim ulang tautan verifikasi"}
      </button>
    </div>
  );
}
