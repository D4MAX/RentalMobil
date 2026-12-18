"use client";

import { useSearchParams } from "next/navigation";
import { tambahHari } from "@/lib/format";
import { useKlien } from "@/lib/useKlien";

// Isian form pencarian. Dipakai FormCari dan kerangkanya (tinggi sama, jadi halaman tidak bergeser saat form muncul).
function Isian({ q, batas, mati }) {
  return (
    <>
      <div>
        <label htmlFor="tgl">Tanggal mulai</label>
        <input
          id="tgl"
          name="tgl_mulai"
          type="date"
          defaultValue={q.get("tgl_mulai") || ""}
          min={batas.min}
          max={batas.max}
          required
          disabled={mati}
        />
      </div>
      <div>
        <label htmlFor="dur">Durasi (hari)</label>
        <input
          id="dur"
          name="durasi"
          type="number"
          defaultValue={q.get("durasi") || ""}
          min="1"
          max="30"
          step="1"
          required
          disabled={mati}
        />
      </div>
      <div>
        <label htmlFor="kursi">Kursi</label>
        <select id="kursi" name="kursi" defaultValue={q.get("kursi") || ""} disabled={mati}>
          <option value="">Semua</option>
          <option value="5">5 kursi</option>
          <option value="7">7 kursi</option>
          <option value="9+">9 ke atas</option>
        </select>
      </div>
      <div>
        <label htmlFor="trans">Transmisi</label>
        <select id="trans" name="transmisi" defaultValue={q.get("transmisi") || ""} disabled={mati}>
          <option value="">Semua</option>
          <option value="manual">Manual</option>
          <option value="matic">Matic</option>
        </select>
      </div>
      <div>
        <button className="btn" type="submit" disabled={mati}>
          Cari
        </button>
      </div>
    </>
  );
}

// Kerangka untuk fallback Suspense: markup yang sama dengan form asli, tanpa nilai dan tidak bisa diisi.
export function FormCariKerangka() {
  return (
    <form className="kotak pencarian" aria-hidden="true">
      <Isian q={new URLSearchParams()} batas={{}} mati />
    </form>
  );
}

// Form pencarian katalog. Tanggal mulai paling cepat hari ini (WIB), paling jauh 30 hari lagi.
export default function FormCari() {
  const q = useSearchParams();
  const klien = useKlien(); // tanggal hari ini dihitung di browser
  const batas = klien ? { min: tambahHari(0), max: tambahHari(30) } : {};

  return (
    <form className="kotak pencarian" action="/katalog-hasil" method="get" key={q.toString()}>
      <Isian q={q} batas={batas} />
    </form>
  );
}
