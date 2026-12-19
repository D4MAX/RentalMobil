"use client";

import { useEffect, useRef, useState } from "react";

const BINGKAI = 260; // sisi bingkai di layar (px), muat di HP 360px
const HASIL = 512; // sisi gambar hasil (px)

// Modal potong foto: geser (pointer/sentuh) dan zoom, hasilnya File JPEG persegi lewat onPakai.
export default function PotongFoto({ src, onPakai, onBatal }) {
  const [img, setImg] = useState(null);
  const [zoom, setZoom] = useState(1);
  const [geser, setGeser] = useState({ x: 0, y: 0 });
  const tarik = useRef(null);

  useEffect(() => {
    const i = new Image();
    i.onload = () => setImg(i);
    i.onerror = onBatal;
    i.src = src;
  }, [src, onBatal]);

  useEffect(() => {
    const esc = (e) => e.key === "Escape" && onBatal();
    window.addEventListener("keydown", esc);
    return () => window.removeEventListener("keydown", esc);
  }, [onBatal]);

  const skala = img ? (BINGKAI / Math.min(img.naturalWidth, img.naturalHeight)) * zoom : 1;
  const lebar = img ? img.naturalWidth * skala : 0;
  const tinggi = img ? img.naturalHeight * skala : 0;

  // Foto selalu menutupi bingkai: geseran dibatasi setengah kelebihan ukurannya.
  function batasi(p, l = lebar, t = tinggi) {
    const mx = (l - BINGKAI) / 2;
    const my = (t - BINGKAI) / 2;
    return { x: Math.max(-mx, Math.min(mx, p.x)), y: Math.max(-my, Math.min(my, p.y)) };
  }

  function ubahZoom(z) {
    setZoom(z);
    const s = (BINGKAI / Math.min(img.naturalWidth, img.naturalHeight)) * z;
    setGeser((p) => batasi(p, img.naturalWidth * s, img.naturalHeight * s));
  }

  function mulai(e) {
    e.currentTarget.setPointerCapture(e.pointerId);
    tarik.current = { px: e.clientX, py: e.clientY, ...geser };
  }
  function gerak(e) {
    const t = tarik.current;
    if (t) setGeser(batasi({ x: t.x + e.clientX - t.px, y: t.y + e.clientY - t.py }));
  }
  function lepas() {
    tarik.current = null;
  }

  function pakai() {
    const c = document.createElement("canvas");
    c.width = c.height = HASIL;
    const g = c.getContext("2d");
    g.fillStyle = "#fff"; // PNG transparan jadi putih, bukan hitam, di JPEG
    g.fillRect(0, 0, HASIL, HASIL);
    const sisi = BINGKAI / skala;
    const sx = (lebar / 2 - geser.x - BINGKAI / 2) / skala;
    const sy = (tinggi / 2 - geser.y - BINGKAI / 2) / skala;
    g.drawImage(img, sx, sy, sisi, sisi, 0, 0, HASIL, HASIL);
    // 512x512 JPEG 0,9 jauh di bawah batas BE 2 MB
    c.toBlob((b) => b && onPakai(new File([b], "foto.jpg", { type: "image/jpeg" })), "image/jpeg", 0.9);
  }

  return (
    <div className="modal tampil" role="dialog" aria-modal="true" aria-label="Atur foto profil">
      <div className="isi">
        <h3>Atur foto</h3>
        <p className="kecil abu">Geser foto dan atur zoom agar pas di lingkaran.</p>
        <div
          className="potong-bingkai"
          style={{ width: BINGKAI, height: BINGKAI }}
          onPointerDown={mulai}
          onPointerMove={gerak}
          onPointerUp={lepas}
          onPointerCancel={lepas}
        >
          {img && (
            <img
              src={src}
              alt=""
              draggable={false}
              style={{
                width: lebar,
                height: tinggi,
                left: BINGKAI / 2 - lebar / 2 + geser.x,
                top: BINGKAI / 2 - tinggi / 2 + geser.y,
              }}
            />
          )}
        </div>
        <div className="field" style={{ margin: "14px 0 0" }}>
          <label htmlFor="zoom-foto">Zoom</label>
          <input
            id="zoom-foto"
            type="range"
            min="1"
            max="3"
            step="0.01"
            value={zoom}
            disabled={!img}
            onChange={(e) => ubahZoom(Number(e.target.value))}
          />
        </div>
        <div className="baris">
          <button type="button" className="btn garis sm" onClick={onBatal}>
            Batal
          </button>
          <button type="button" className="btn sm" disabled={!img} onClick={pakai}>
            Pakai foto ini
          </button>
        </div>
      </div>
    </div>
  );
}
