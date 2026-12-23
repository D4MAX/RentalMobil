"use client";

import { useEffect, useEffectEvent, useState } from "react";

const DIAM_MAKS = 15 * 60 * 1000;
// "wheel", bukan "scroll": scroll juga terpicu sendiri saat isi halaman berubah, padahal tidak ada orangnya
const INTERAKSI = ["mousemove", "pointerdown", "keydown", "touchstart", "touchmove", "wheel"];

/**
 * Ambil data saat komponen tampil: { data, galat, memuat, awal, muatUlang, ganti }.
 * ambilData: fungsi async yang mengembalikan data. kunci: daftar nilai; data diambil ulang bila berubah.
 * tiap (ms, opsional): segarkan diam-diam selama tab terlihat dan saat tab difokuskan lagi. Penyegaran yang gagal
 * diabaikan (data lama tetap tampil) dan dilewati bila permintaan sebelumnya belum selesai. Tanpa interaksi pengguna
 * selama DIAM_MAKS penyegaran berhenti (tiap permintaan memperpanjang token, sesi harus bisa habis), lalu segarkan
 * sekali dan lanjut begitu ada interaksi.
 */
export function useMuat(ambilData, kunci = [], { tiap = 0 } = {}) {
  const [ulang, setUlang] = useState(0);
  const [hasil, setHasil] = useState({ kunci: null, data: null, galat: null });
  const kunciSekarang = JSON.stringify(kunci) + "#" + ulang;
  const ambil = useEffectEvent(ambilData);

  useEffect(() => {
    let batal = false;
    let jalan = false;
    function muat(diam) {
      if (jalan) return;
      jalan = true;
      ambil()
        .then(
          (data) => !batal && setHasil({ kunci: kunciSekarang, data, galat: null }),
          (galat) => !batal && !diam && setHasil({ kunci: kunciSekarang, data: null, galat }),
        )
        .finally(() => (jalan = false));
    }
    muat(false);
    if (!tiap) return () => (batal = true);

    let terakhir = Date.now();
    const diam = () => Date.now() - terakhir >= DIAM_MAKS;
    const segarkan = () => !document.hidden && !diam() && muat(true);
    const interaksi = () => {
      const lanjut = diam();
      terakhir = Date.now();
      if (lanjut) segarkan();
    };
    for (const e of INTERAKSI) window.addEventListener(e, interaksi, { capture: true, passive: true });
    const jam = setInterval(segarkan, tiap);
    document.addEventListener("visibilitychange", segarkan);
    window.addEventListener("focus", segarkan);
    return () => {
      batal = true;
      clearInterval(jam);
      document.removeEventListener("visibilitychange", segarkan);
      window.removeEventListener("focus", segarkan);
      for (const e of INTERAKSI) window.removeEventListener(e, interaksi, { capture: true });
    };
  }, [kunciSekarang, tiap]);

  const memuat = hasil.kunci !== kunciSekarang;
  return {
    data: hasil.data,
    galat: memuat ? null : hasil.galat,
    memuat,
    // memuat pertama kali (belum ada data sama sekali)
    awal: memuat && hasil.kunci === null,
    muatUlang: () => setUlang((u) => u + 1),
    // ganti data dengan data baru dari respons lain (mis. POST yang menjawab bentuk sama), tanpa mengambil ulang
    ganti: (data) => setHasil({ kunci: kunciSekarang, data, galat: null }),
  };
}
