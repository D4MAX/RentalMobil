import { Suspense } from "react";
import Halaman from "@/components/Halaman";
import Pembayaran from "@/components/pesanan/Pembayaran";
import Rangka from "@/components/ui/Rangka";

import PreloadHero from "@/components/PreloadHero";
export const metadata = { title: "Pembayaran" };

export default function HalamanPembayaran() {
  return (
    <Halaman aktif="katalog" akses="user">
      <PreloadHero />
      <section className="hero banner">
        <h1>PEMBAYARAN</h1>
      </section>
      <main className="wrap wrap-sempit latar-bayar">
        <Suspense fallback={<Rangka label="Memuat pesanan" baris={4} polos />}>
          <Pembayaran />
        </Suspense>
      </main>
    </Halaman>
  );
}
