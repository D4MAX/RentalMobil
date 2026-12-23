"use client";

import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, useSyncExternalStore } from "react";
import { useRouter } from "next/navigation";
import { api, sesi } from "@/lib/api";
import { useKlien } from "@/lib/useKlien";

// Menyimpan akun yang sedang login untuk seluruh aplikasi (state global lewat React Context).
const SesiContext = createContext({
  akun: null,
  siap: false,
  sesiBerakhir: false,
  tutupInfoSesi: () => {},
  keluar: () => {},
  sedangKeluar: () => false,
  selesaiKeluar: () => {},
});

export function useSesi() {
  return useContext(SesiContext);
}

// Akun dibaca dari localStorage dan diperbarui saat login/logout (juga dari tab lain).
function langganan(beritahu) {
  window.addEventListener("rental-sesi", beritahu);
  window.addEventListener("storage", beritahu);
  return () => {
    window.removeEventListener("rental-sesi", beritahu);
    window.removeEventListener("storage", beritahu);
  };
}
// Halaman yang memakai Penjaga akses="user"/"admin"; selain ini halaman umum.
const WAJIB_LOGIN = /^\/(admin|user)(\/|$)/;
const bacaAkun = () => (sesi.token() ? JSON.stringify(sesi.akun()) : "null");

export default function SesiProvider({ children }) {
  const router = useRouter();
  const siap = useKlien(); // false saat dirender di server
  const teksAkun = useSyncExternalStore(langganan, bacaAkun, () => "null");
  const akun = useMemo(() => JSON.parse(teksAkun), [teksAkun]);
  // saat keluar, penjaga halaman tidak perlu mengalihkan ke halaman login dengan ?next=
  const sedangKeluar = useRef(false);
  const [infoSesi, setInfoSesi] = useState(false);

  // token ditolak API (401), sesi sudah dihapus lib/api.js: halaman wajib login pindah ke /masuk, halaman umum tetap
  // terbuka dan Navbar menampilkan info "Sesi berakhir"
  useEffect(() => {
    const saatHabis = (e) => {
      if (e.detail?.jenis !== "habis") return;
      if (!WAJIB_LOGIN.test(window.location.pathname)) {
        setInfoSesi(true);
        return;
      }
      sedangKeluar.current = true; // Penjaga tidak ikut mengalihkan, supaya peringatan ?sesi=habis tidak hilang
      router.replace(
        "/masuk?sesi=habis&next=" + encodeURIComponent(window.location.pathname + window.location.search),
      );
    };
    window.addEventListener("rental-sesi", saatHabis);
    return () => window.removeEventListener("rental-sesi", saatHabis);
  }, [router]);

  // Keluar otomatis saat sesi habis, tanpa menunggu refresh. /auth/sesi tidak memperpanjang token; jawaban 401 ditangani
  // lib/api.js (peristiwa "habis" di atas). Dicek lagi saat tab dibuka kembali karena timer berhenti saat laptop tidur.
  const idAkun = akun?.id;
  useEffect(() => {
    if (!idAkun) return;
    let batal = false;
    let jam;
    async function cek() {
      clearTimeout(jam);
      let detik = 60; // server tidak terjangkau: coba lagi semenit kemudian
      try {
        detik = (await api.get("/auth/sesi")).data.sisa_detik;
      } catch {}
      clearTimeout(jam);
      // maksimal sehari: setTimeout langsung terpicu bila jedanya melewati batas 32 bit
      if (!batal && detik !== null) jam = setTimeout(cek, Math.min(detik + 1, 86400) * 1000);
    }
    const saatTerlihat = () => !document.hidden && cek();
    cek();
    document.addEventListener("visibilitychange", saatTerlihat);
    return () => {
      batal = true;
      clearTimeout(jam);
      document.removeEventListener("visibilitychange", saatTerlihat);
    };
  }, [idAkun]);

  const keluar = useCallback(async () => {
    const role = sesi.akun()?.role;
    sedangKeluar.current = true;
    try {
      await api.post("/auth/logout", { alihkan401: false });
    } catch {
      // token yang sudah tidak berlaku pun tetap dianggap keluar
    }
    sesi.hapus();
    router.replace("/masuk");
  }, [router]);

  const status = useMemo(
    () => ({
      sedangKeluar: () => sedangKeluar.current,
      selesaiKeluar: () => {
        sedangKeluar.current = false;
        setInfoSesi(false);
      },
      tutupInfoSesi: () => setInfoSesi(false),
    }),
    [],
  );
  const sesiBerakhir = infoSesi && !akun;
  const nilai = useMemo(
    () => ({ akun, siap, sesiBerakhir, keluar, ...status }),
    [akun, siap, sesiBerakhir, keluar, status],
  );
  return <SesiContext.Provider value={nilai}>{children}</SesiContext.Provider>;
}
