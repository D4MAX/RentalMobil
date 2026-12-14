import Link from "next/link";
import { SquaresFour, Car, ClipboardText, Wrench, ChartBar } from "@/components/ui/ikon";
import Penjaga from "@/components/sesi/Penjaga";
import TombolKeluar from "./TombolKeluar";

// Kerangka halaman admin dengan sidebar (Dashboard, Kelola Mobil, Pesanan, Servis, Laporan).
const MENU = [
  { kunci: "dashboard", label: "Dashboard", Ikon: SquaresFour },
  { kunci: "kelola-mobil", label: "Kelola Mobil", Ikon: Car },
  { kunci: "pesanan", label: "Pesanan", Ikon: ClipboardText },
  { kunci: "servis", label: "Servis", Ikon: Wrench },
  { kunci: "laporan", label: "Laporan", Ikon: ChartBar },
];

export default function PanelAdmin({ aktif, children }) {
  return (
    <div className="h-admin">
      <div className="app">
        <aside className="side">
          <Link className="brand" href="/admin/dashboard">
            <img src="/img/logo.png" alt="" width="83" height="79" />
            <span>
              Gantengnya Admin<small>Rental Mobil</small>
            </span>
          </Link>
          <nav aria-label="Menu admin">
            {MENU.map((m) => (
              <Link key={m.kunci} className={m.kunci === aktif ? "aktif" : undefined} href={`/admin/${m.kunci}`}>
                <m.Ikon size={20} weight={m.kunci === aktif ? "bold" : "regular"} aria-hidden="true" />
                <span>{m.label}</span>
              </Link>
            ))}
          </nav>
          <div className="keluar">
            <TombolKeluar />
          </div>
        </aside>
        <Penjaga akses="admin">{children}</Penjaga>
      </div>
    </div>
  );
}
