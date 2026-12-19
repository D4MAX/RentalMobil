import Halaman from "@/components/Halaman";
import GantiSandi from "@/components/profil/GantiSandi";

import PreloadHero from "@/components/PreloadHero";
export const metadata = { title: "Ganti Kata Sandi" };

export default function HalamanGantiSandi() {
  return (
    <Halaman akses="user">
      <PreloadHero />
      <section className="hero banner">
        <h1>
          {"GANTI "}
          <span>KATA SANDI</span>
        </h1>
      </section>
      <main className="wrap wrap-sempit">
        <GantiSandi />
      </main>
    </Halaman>
  );
}
