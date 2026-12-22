"use client";

import { useSyncExternalStore } from "react";

const KUNCI = "pesan_email_gagal";
const BAWAAN = "Pendaftaran tersimpan, tetapi email verifikasi belum terkirim. Coba kirim ulang.";
const tanpaLangganan = () => () => {};

/** Titipkan pesan back-end untuk halaman Cek Email; tidak lewat alamat agar isinya tidak bisa dipalsukan lewat tautan. */
export function simpanPesanKirim(pesan) {
  try {
    sessionStorage.setItem(KUNCI, pesan || "");
  } catch {
    // penyimpanan diblokir: teks bawaan yang dipakai
  }
}

function bacaPesan() {
  try {
    return sessionStorage.getItem(KUNCI) || BAWAAN;
  } catch {
    return BAWAAN;
  }
}

// Peringatan di halaman Cek Email saat pendaftaran tersimpan tetapi email verifikasinya gagal dikirim.
export default function PeringatanKirim() {
  const pesan = useSyncExternalStore(tanpaLangganan, bacaPesan, () => BAWAAN);
  return (
    <div className="alert peringatan" role="alert">
      {pesan}
    </div>
  );
}
