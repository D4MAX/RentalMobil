"use client";

import Link from "next/link";
import { useState } from "react";
import { api, ApiError } from "@/lib/api";
import { useKirim } from "@/lib/useKirim";
import FieldSandi from "@/components/akun/FieldSandi";
import InputSandi from "@/components/akun/InputSandi";
import { ArrowLeft } from "@/components/ui/ikon";
import { AlertGalat, GalatKolom, tandai } from "@/components/ui/Galat";

// Ganti kata sandi pelanggan: PUT /profil/password.
export default function GantiSandi() {
  const { sibuk, galat, setGalat, kirim } = useKirim();
  const [ok, setOk] = useState(false);

  async function onSubmit(e) {
    e.preventDefault();
    const form = e.currentTarget;
    const fd = new FormData(form);
    setOk(false);
    if (fd.get("password_baru") !== fd.get("konfirmasi")) {
      setGalat(new ApiError(422, { errors: { konfirmasi: ["Harus sama dengan kata sandi baru."] } }));
      return;
    }
    await kirim(async () => {
      await api.put("/profil/password", {
        json: {
          password_lama: fd.get("password_lama"),
          password_baru: fd.get("password_baru"),
          konfirmasi: fd.get("konfirmasi"),
        },
      });
      form.reset();
      setOk(true);
    });
  }

  return (
    <>
      <Link className="profil-kembali" href="/user/profil">
        <ArrowLeft size={16} aria-hidden="true" /> Kembali ke profil
      </Link>
      <div className="kotak muncul profil-sandi">
        <h3>Ganti kata sandi</h3>
        <p className="kecil abu">Setelah diganti, akun ini otomatis keluar dari perangkat lain.</p>
        {ok && (
          <div className="alert sukses" role="status">
            Kata sandi berhasil diganti.
          </div>
        )}
        <form className="form-umum" onSubmit={onSubmit}>
          <AlertGalat galat={galat} />
          <div className="field">
            <label htmlFor="lama">Kata sandi lama</label>
            <InputSandi
              id="lama"
              name="password_lama"
              required
              autoComplete="current-password"
              {...tandai(galat, "password_lama")}
            />
            <GalatKolom galat={galat} nama="password_lama" />
          </div>
          <FieldSandi
            id="baru"
            nama="password_baru"
            label="Kata sandi baru"
            hint="Minimal 8 karakter dan ada angka."
            galat={galat}
          />
          <FieldSandi id="baru2" nama="konfirmasi" label="Konfirmasi kata sandi baru" galat={galat} />
          <div className="baris profil-simpan">
            <button className="btn" type="submit" disabled={sibuk}>
              {sibuk ? "Menyimpan..." : "Simpan Kata Sandi"}
            </button>
            <Link href="/user/profil" className="btn garis">
              Batal
            </Link>
          </div>
        </form>
      </div>
    </>
  );
}
