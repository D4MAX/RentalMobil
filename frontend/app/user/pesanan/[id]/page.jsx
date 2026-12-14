import Link from "next/link";
import { Suspense } from "react";
import Halaman from "@/components/Halaman";
import DetailPesanan from "@/components/pesanan/DetailPesanan";
import Rangka from "@/components/ui/Rangka";

import PreloadHero from "@/components/PreloadHero";
export const metadata = { title: "Detail Pesanan" };

export default function HalamanDetailPesanan() {
  return (
    <Halaman aktif="riwayat" gaya={["riwayat"]} akses="user">
      <PreloadHero />
      <section className="hero banner">
        <h1>
          DETAIL <span>PESANAN</span>
        </h1>
      </section>
      <main className="wrap">
        <p className="kecil">
          <Link className="tautan" href="/user/riwayat">
            ← Riwayat Pemesanan
          </Link>
        </p>
        <Suspense fallback={<Rangka label="Memuat pesanan" baris={5} polos />}>
          <DetailPesanan />
        </Suspense>
      </main>
    </Halaman>
  );
}
