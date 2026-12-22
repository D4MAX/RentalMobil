"use client";

import Link from "next/link";
import { useState } from "react";
import { useRouter, useSearchParams } from "next/navigation";
import { api, nextAman, sesi, tujuanSetelahLogin } from "@/lib/api";
import { useKirim } from "@/lib/useKirim";
import { AlertGalat, GalatKolom, tandai } from "@/components/ui/Galat";
import { CircleNotch } from "@/components/ui/ikon";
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
      <p className="pengantar">Gunakan email dan kata sandi akun Anda.</p>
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
          Akun berhasil dibuat. Silakan masuk.
        </div>
      )}
      <AlertGalat galat={galat} />
      {galat?.code === "EMAIL_BELUM_TERVERIFIKASI" && <KirimUlangSingkat email={emailTerakhir} />}
      {/* Pendaftar yang belum verifikasi juga dijawab 401; teks netral, tidak menyiratkan email terdaftar */}
      {galat?.code === "KREDENSIAL_SALAH" && (
        <div className="bantuan-akun">
          <p>
            <span>Belum punya akun?</span>
            <Link className="tautan" href="/daftar">
              Daftar
            </Link>
          </p>
          <p>
            <span>Belum menerima email verifikasi?</span>
            <Link className="tautan" href={`/cek-email?email=${encodeURIComponent(emailTerakhir)}&dari=masuk`}>
              Kirim ulang
            </Link>
          </p>
        </div>
      )}
      <div className="field">
        <label htmlFor="email">Email</label>
        <input id="email" name="email" type="email" required autoComplete="email" {...tandai(galat, "email")} />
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
        {sibuk && <CircleNotch className="ikon-putar" size={18} weight="bold" aria-hidden="true" />}
        {sibuk ? "Masuk..." : "Login"}
      </button>
      {/* saat kredensial salah, tautan daftar sudah ada di blok bantuan */}
      {galat?.code !== "KREDENSIAL_SALAH" && (
        <p className="tautan-akun">
          Belum punya akun?{" "}
          <Link className="tautan" href="/daftar">
            Daftar
          </Link>
        </p>
      )}
    </form>
  );
}

function KirimUlangSingkat({ email }) {
  const { sibuk, galat, kirim } = useKirim();
  const [terkirim, setTerkirim] = useState(false);
  if (terkirim) {
    return (
      <div className="alert sukses" role="status">
        Tautan verifikasi baru sudah dikirim ke {email}. Cek kotak masuk atau folder spam.
      </div>
    );
  }
  return (
    <div className="kirim-ulang-singkat">
      <AlertGalat
        galat={
          galat &&
          (galat.status === 429 ? { message: "Terlalu banyak percobaan. Coba lagi beberapa saat lagi." } : galat)
        }
      />
      <button
        type="button"
        className="btn garis blok"
        disabled={sibuk}
        onClick={() =>
          kirim(async () => {
            await api.post("/auth/kirim-ulang-verifikasi", { json: { email }, auth: false });
            setTerkirim(true);
          })
        }
      >
        {sibuk && <CircleNotch className="ikon-putar" size={18} weight="bold" aria-hidden="true" />}
        {sibuk ? "Mengirim..." : "Kirim ulang tautan verifikasi"}
      </button>
    </div>
  );
}
