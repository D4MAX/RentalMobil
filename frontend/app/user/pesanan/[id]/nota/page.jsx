import { Suspense } from "react";
import Halaman from "@/components/Halaman";
import Nota from "@/components/pesanan/Nota";
import Rangka from "@/components/ui/Rangka";

import PreloadHero from "@/components/PreloadHero";
export const metadata = { title: "Nota Pemesanan" };

export default function HalamanNota() {
  return (
    <Halaman aktif="riwayat" gaya={["riwayat"]} akses="user">
      <PreloadHero />
      <section className="hero banner">
        <h1>
          NOTA <span>PEMESANAN</span>
        </h1>
      </section>
      <main className="wrap">
        <Suspense fallback={<Rangka label="Memuat nota" baris={5} polos />}>
          <Nota />
        </Suspense>
      </main>
    </Halaman>
  );
}
