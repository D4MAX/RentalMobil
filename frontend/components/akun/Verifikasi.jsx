"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useSearchParams } from "next/navigation";
import { api } from "@/lib/api";
import { CheckCircle, CircleNotch, WarningCircle } from "@/components/ui/ikon";
import KirimUlang from "./KirimUlang";

// Akunnya sudah ada (tautan diklik lagi, atau email sudah terdaftar): cukup masuk, bukan kegagalan.
const SUDAH_ADA = ["TOKEN_SUDAH_DIPAKAI", "EMAIL_SUDAH_TERDAFTAR"];

// Dibuka dari tautan di email: /verifikasi-email?token=...
export default function Verifikasi() {
  const params = useSearchParams();
  const token = params.get("token");
  const emailUrl = params.get("email");
  const [galat, setGalat] = useState(null);
  const [berhasil, setBerhasil] = useState(false);

  useEffect(() => {
    if (!token) return;
    api.post("/auth/verifikasi-email", { json: { token }, auth: false }).then(
      (res) => {
        setBerhasil(true);
        // Beri tahu tab Cek Email di browser yang sama. Email belum dikirim back-end, jadi null kecuali ada di alamat/respons.
        try {
          if (typeof BroadcastChannel !== "undefined") {
            const kanal = new BroadcastChannel("verifikasi-email");
            kanal.postMessage({ terverifikasi: true, email: res?.data?.email || emailUrl || null });
            kanal.close();
          }
        } catch {
          // sinyal antar tab hanya kemudahan; tombol Lanjut ke Login tetap ada
        }
      },
      (err) => setGalat(err),
    );
  }, [token, emailUrl]);

  if (berhasil) {
    return (
      <div className="tengah">
        <div className="status-akun" role="status">
          <span className="ikon-akun sukses">
            <CheckCircle size={40} aria-hidden="true" />
          </span>
          <h2>Akun berhasil dibuat</h2>
          <p>Silakan masuk.</p>
        </div>
        <Link className="btn blok" href="/masuk?verif=1">
          Masuk
        </Link>
      </div>
    );
  }
  if (SUDAH_ADA.includes(galat?.code)) {
    return (
      <div className="tengah">
        <div className="status-akun" role="status">
          <span className="ikon-akun sukses">
            <CheckCircle size={40} aria-hidden="true" />
          </span>
          <h2>{galat.message}</h2>
        </div>
        <Link className="btn blok" href="/masuk">
          Masuk
        </Link>
      </div>
    );
  }
  if (token && !galat) {
    return (
      <div className="tengah">
        <div className="status-akun" role="status">
          <span className="ikon-akun">
            <CircleNotch className="ikon-putar" size={40} aria-hidden="true" />
          </span>
          <h2>Memverifikasi email...</h2>
        </div>
      </div>
    );
  }
  return (
    <div className="tengah">
      <div key="gagal" className="status-akun" role="alert">
        <span className="ikon-akun galat">
          <WarningCircle size={40} aria-hidden="true" />
        </span>
        <h2>Verifikasi gagal</h2>
        <p>
          {galat?.status === 0
            ? galat.message
            : "Tautan verifikasi tidak valid, sudah dipakai, atau sudah kedaluwarsa (berlaku 10 menit)."}
        </p>
      </div>
      <p className="pengantar">
        Akun dibuat setelah tautan verifikasi diklik. Minta tautan baru dengan email yang Anda pakai saat mendaftar;
        bila akun sudah dibuat, silakan masuk.
      </p>
      <KirimUlang pakaiIsian />
      <p className="tautan-akun">
        <Link className="tautan" href="/masuk">
          Kembali ke Login
        </Link>
      </p>
    </div>
  );
}
