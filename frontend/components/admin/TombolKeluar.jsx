"use client";

import { SignOut } from "@/components/ui/ikon";
import { useSesi } from "@/components/sesi/SesiProvider";

// Tombol Keluar admin: memanggil POST /auth/logout lalu kembali ke halaman login.
export default function TombolKeluar({ className, ...sisa }) {
  const { keluar } = useSesi();
  return (
    <a
      className={className}
      {...sisa}
      href="/masuk"
      onClick={(e) => {
        e.preventDefault();
        keluar();
      }}
    >
      <SignOut size={18} aria-hidden="true" />
      <span>Keluar</span>
    </a>
  );
}
