import Link from "next/link";
import { Suspense } from "react";
import Rangka from "@/components/ui/Rangka";
import HalamanAdmin from "@/components/admin/HalamanAdmin";
import { DetailAtauForm } from "@/components/admin/mobil/DetailTipe";

export const metadata = { title: "Tipe Mobil - Admin GantengnyaJatim Group" };

export default function HalamanTipe() {
  return (
    <HalamanAdmin>
      <main className="halaman">
        <Link className="kembali" href="/admin/kelola-mobil">
          ← Kembali ke Kelola Mobil
        </Link>
        <Suspense fallback={<Rangka label="Memuat tipe" baris={4} />}>
          <DetailAtauForm />
        </Suspense>
      </main>
    </HalamanAdmin>
  );
}
