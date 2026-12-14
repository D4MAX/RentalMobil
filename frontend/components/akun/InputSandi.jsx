"use client";

import { useState } from "react";
import { Eye, EyeSlash } from "@/components/ui/ikon";

// Isian kata sandi dengan tombol lihat/sembunyikan. Semua props lain diteruskan ke <input> (validasi tidak berubah).
export default function InputSandi({ id, ...sisa }) {
  const [lihat, setLihat] = useState(false);
  return (
    <div className="sandi-bungkus">
      <input {...sisa} id={id} type={lihat ? "text" : "password"} />
      <button
        type="button"
        className="sandi-tombol"
        aria-label={lihat ? "Sembunyikan kata sandi" : "Tampilkan kata sandi"}
        aria-pressed={lihat}
        aria-controls={id}
        onClick={() => setLihat(!lihat)}
      >
        {lihat ? <EyeSlash size={20} aria-hidden="true" /> : <Eye size={20} aria-hidden="true" />}
      </button>
    </div>
  );
}
