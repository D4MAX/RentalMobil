import { Suspense } from "react";
import Halaman from "@/components/Halaman";
import { JenisSewa } from "@/components/pesan/JenisSewa";
import FormPesan from "@/components/pesan/FormPesan";
import Rangka from "@/components/ui/Rangka";

import PreloadHero from "@/components/PreloadHero";
export const metadata = { title: "Form Pesan" };

export default function HalamanPesan() {
  return (
    <Halaman aktif="katalog" gaya={["pesan"]}>
      <PreloadHero />
      <section className="hero banner">
        <h1>
          PESAN <span>MOBIL</span>
          <Suspense>
            <JenisSewa />
          </Suspense>
        </h1>
      </section>
      <main className="wrap">
        <Suspense fallback={<Rangka label="Memuat data mobil" baris={5} polos />}>
          <FormPesan />
        </Suspense>
      </main>
    </Halaman>
  );
}
