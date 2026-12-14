import Link from "next/link";
import { Suspense } from "react";
import Penjaga from "@/components/sesi/Penjaga";
import MenuMini from "./MenuMini";

// Kerangka halaman kerja admin: topbar dan menu samping mini (detail pesanan, serah terima, form tipe/unit).
export default function HalamanAdmin({ children }) {
  return (
    <div className="h-admin">
      <div className="app app-mini">
        <Suspense fallback={<aside className="side mini" />}>
          <MenuMini />
        </Suspense>
        <div className="isi-mini">
          <header className="topbar">
            <Link className="brand" href="/admin/dashboard">
              <img src="/img/logo.png" alt="Dashboard admin" width="83" height="79" />
            </Link>
            <span className="peran">Admin Rental</span>
          </header>
          <Penjaga akses="admin">{children}</Penjaga>
        </div>
      </div>
    </div>
  );
}
