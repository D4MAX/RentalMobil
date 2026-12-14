"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { SquaresFour, Car, ClipboardText, Wrench, ChartBar } from "@/components/ui/ikon";
import TombolKeluar from "./TombolKeluar";

const MENU = [
  { kunci: "dashboard", label: "Dashboard", Ikon: SquaresFour },
  { kunci: "kelola-mobil", label: "Kelola Mobil", Ikon: Car },
  { kunci: "pesanan", label: "Pesanan", Ikon: ClipboardText },
  { kunci: "servis", label: "Servis", Ikon: Wrench },
  { kunci: "laporan", label: "Laporan", Ikon: ChartBar },
];

// Menu samping mini (ikon saja) untuk halaman detail dan form admin. Menu aktif mengikuti alamat halaman.
export default function MenuMini() {
  const aktif = usePathname().split("/")[2];
  return (
    <aside className="side mini">
      <nav aria-label="Menu admin">
        {MENU.map(({ kunci, label, Ikon }) => (
          <Link
            key={kunci}
            href={`/admin/${kunci}`}
            className={kunci === aktif ? "aktif" : undefined}
            aria-label={label}
            title={label}
            aria-current={kunci === aktif ? "page" : undefined}
          >
            <Ikon size={22} weight={kunci === aktif ? "bold" : "regular"} aria-hidden="true" />
          </Link>
        ))}
      </nav>
      <div className="keluar">
        <TombolKeluar aria-label="Keluar" title="Keluar" />
      </div>
    </aside>
  );
}
