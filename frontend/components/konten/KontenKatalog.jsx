import { Suspense } from "react";
import FormCari, { FormCariKerangka } from "@/components/katalog/FormCari";

import PreloadHero from "@/components/PreloadHero";
// Isi halaman yang sama untuk pengunjung (base "") dan pelanggan (base "/user").
export default function KontenKatalog() {
  return (
    <>
      <PreloadHero />
      <section className="hero banner">
        <h1>
          {"KATALOG "}
          <span>MOBIL</span>
        </h1>
      </section>
      <main className="publik wrap">
        <Suspense fallback={<FormCariKerangka />}>
          <FormCari />
        </Suspense>
        <p className="kecil">Tanggal mulai paling cepat hari ini dan paling jauh 30 hari. Durasi 1 sampai 30 hari.</p>
        <div className="kotak kosong jarak-kecil">
          <div className="ikon" aria-hidden="true">
            📅
          </div>
          <h2>Pilih tanggal dan durasi</h2>
          <p className="abu">Pilih tanggal dan durasi untuk melihat mobil yang tersedia.</p>
        </div>
      </main>
    </>
  );
}
