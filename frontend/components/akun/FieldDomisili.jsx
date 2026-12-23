"use client";

import { useState } from "react";
import ComboBox from "@/components/ui/ComboBox";
import { GalatKolom, tandai } from "@/components/ui/Galat";
import { PROVINSI, WILAYAH } from "@/lib/wilayah";

const cari = (daftar, nilai) => daftar.find((x) => x.toLowerCase() === nilai.trim().toLowerCase()) || "";

// Provinsi dan kabupaten/kota, keduanya harus dari daftar; mengetik hanya menyaring.
// Nilai lama di luar daftar (dulu kota boleh teks bebas) dikosongkan supaya dipilih ulang.
// onKota (opsional) dipanggil setiap nilai kota berubah, termasuk saat dikosongkan karena provinsi diganti.
export default function FieldDomisili({ galat, provinsi = "", kota = "", onKota }) {
  const [prov, setProv] = useState(() => cari(PROVINSI, provinsi));
  const [kt, setKt] = useState(() => cari(WILAYAH[cari(PROVINSI, provinsi)] || [], kota));
  const daftarKota = WILAYAH[prov] || [];

  function ubahKota(nilai) {
    setKt(nilai);
    onKota?.(nilai);
  }

  function ubahProvinsi(baru) {
    setProv(baru);
    // kota yang tidak ada di daftar provinsi baru dikosongkan agar tidak salah pasangan
    if (kt && !(WILAYAH[baru] || []).includes(kt)) ubahKota("");
  }

  return (
    <>
      <div className="field">
        <label htmlFor="provinsi">Provinsi domisili</label>
        <ComboBox
          id="provinsi"
          name="provinsi"
          required
          opsi={PROVINSI}
          value={prov}
          onChange={ubahProvinsi}
          placeholder="Pilih atau ketik provinsi"
          {...tandai(galat, "provinsi")}
        />
        <GalatKolom galat={galat} nama="provinsi" />
      </div>
      <div className="field">
        <label htmlFor="kota">Kabupaten/kota</label>
        <ComboBox
          id="kota"
          name="kota"
          required
          opsi={daftarKota}
          kosongTeks="Pilih provinsi dulu"
          value={kt}
          onChange={ubahKota}
          placeholder="Pilih atau ketik untuk mencari"
          {...tandai(galat, "kota")}
        />
        {kota && !kt && <p className="hint">Tersimpan sebelumnya: {kota}. Pilih ulang dari daftar.</p>}
        <p className="hint">
          Domisili Kota Malang, Kabupaten Malang, atau Kota Batu menentukan syarat jaminan sewa lepas kunci.
        </p>
        <GalatKolom galat={galat} nama="kota" />
      </div>
    </>
  );
}
