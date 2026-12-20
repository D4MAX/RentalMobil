"use client";

import { useEffect, useState } from "react";
import { CaretLeft, CaretRight } from "@/components/ui/ikon";

const JEDA = 5000; // ms antar-geser otomatis

// Galeri foto: tombol kiri/kanan, foto kecil untuk lompat langsung, dan geser otomatis tiap 5 detik.
// Geser otomatis berhenti saat kursor/fokus di galeri, tab tidak terlihat, atau pengguna memilih kurangi gerak.
export default function Galeri({ nama, foto }) {
  const n = foto.length;
  const [idx, setIdx] = useState(0);
  const [jeda, setJeda] = useState(false);
  const [putar, setPutar] = useState(0); // naik tiap interaksi manual supaya hitungan 5 detik mulai ulang
  const aktif = n ? idx % n : 0;

  useEffect(() => {
    if (n < 2 || jeda || window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;
    const t = setInterval(() => {
      if (!document.hidden) setIdx((i) => (i + 1) % n);
    }, JEDA);
    return () => clearInterval(t);
  }, [n, jeda, putar]);

  const ke = (i) => {
    setIdx((i + n) % n);
    setPutar((p) => p + 1);
  };

  return (
    <div
      className="galeri"
      role="region"
      aria-roledescription="carousel"
      aria-label={`Foto ${nama}`}
      onMouseEnter={() => setJeda(true)}
      onMouseLeave={() => setJeda(false)}
      onFocus={() => setJeda(true)}
      onBlur={(e) => !e.currentTarget.contains(e.relatedTarget) && setJeda(false)}
      onKeyDown={(e) => {
        if (n < 2) return;
        if (e.key === "ArrowLeft") ke(aktif - 1);
        if (e.key === "ArrowRight") ke(aktif + 1);
      }}
    >
      <div className="foto-besar">
        {foto.map((src, i) => (
          <img
            key={src + i}
            className={i === aktif ? "fu tampil" : "fu"}
            src={src}
            alt={`${nama} foto ${i + 1} dari ${n}`}
            aria-hidden={i !== aktif}
            loading={i === 0 ? "eager" : "lazy"}
          />
        ))}
        {n > 1 && (
          <>
            <button type="button" className="geser kiri" onClick={() => ke(aktif - 1)} aria-label="Foto sebelumnya">
              <CaretLeft size={20} weight="bold" aria-hidden="true" />
            </button>
            <button type="button" className="geser kanan" onClick={() => ke(aktif + 1)} aria-label="Foto berikutnya">
              <CaretRight size={20} weight="bold" aria-hidden="true" />
            </button>
            <span className="hitung-foto">
              {aktif + 1} / {n}
            </span>
          </>
        )}
      </div>
      {n > 1 && (
        <div className="galeri-kecil">
          {foto.map((src, i) => (
            <button
              key={src + i}
              type="button"
              className={i === aktif ? "kecil-foto dipilih" : "kecil-foto"}
              onClick={() => ke(i)}
              aria-label={`Lihat foto ${i + 1}`}
              aria-current={i === aktif ? "true" : undefined}
            >
              <img src={src} alt="" loading="lazy" />
            </button>
          ))}
        </div>
      )}
    </div>
  );
}
