"use client";

import { useEffect, useId, useMemo, useRef, useState } from "react";

// Combobox buatan sendiri (pengganti datalist dan select bawaan browser).
// Nilai harus salah satu opsi; mengetik hanya menyaring. Saat fokus pergi, teks yang tidak sama dengan opsi dikosongkan.
// kosongTeks : isi panel bila tidak ada opsi sama sekali (mis. provinsi belum dipilih).
export default function ComboBox({ id, value, onChange, opsi, kosongTeks = "", ...sisa }) {
  const uid = useId();
  const idDaftar = `${uid}-daftar`;
  const [buka, setBuka] = useState(false);
  const [kueri, setKueri] = useState(""); // kosong = belum mengetik, tampilkan semua opsi
  const [ketik, setKetik] = useState(null); // teks sementara sebelum dipilih
  const [aktif, setAktif] = useState(-1);

  const tampil = ketik ?? value;
  const ref = useRef(null);
  // form tidak bisa dikirim selama isinya masih ketikan (mis. diisi otomatis oleh browser tanpa fokus)
  useEffect(() => ref.current.setCustomValidity(ketik ? "Pilih dari daftar." : ""), [ketik]);
  const cocok = useMemo(() => {
    const q = kueri.trim().toLowerCase();
    return q ? opsi.filter((o) => o.toLowerCase().includes(q)) : opsi;
  }, [opsi, kueri]);

  useEffect(() => {
    if (buka && aktif >= 0) document.getElementById(`${uid}-${aktif}`)?.scrollIntoView({ block: "nearest" });
  }, [buka, aktif, uid]);

  function tutup(batalkan) {
    setBuka(false);
    setAktif(-1);
    setKueri("");
    if (ketik !== null) {
      const t = ketik.trim().toLowerCase();
      if (!batalkan) onChange(opsi.find((o) => o.toLowerCase() === t) || "");
      setKetik(null);
    }
  }

  function pilih(o) {
    onChange(o);
    setKetik(null);
    setKueri("");
    setBuka(false);
    setAktif(-1);
  }

  function onInput(e) {
    const v = e.target.value;
    setKetik(v);
    setKueri(v);
    setBuka(true);
    const q = v.trim().toLowerCase();
    setAktif(q && opsi.some((o) => o.toLowerCase().includes(q)) ? 0 : -1);
  }

  function onKeyDown(e) {
    if (e.key === "ArrowDown" || e.key === "ArrowUp") {
      e.preventDefault();
      if (!buka) {
        setBuka(true);
        setAktif(Math.max(0, cocok.indexOf(value)));
        return;
      }
      if (!cocok.length) return;
      setAktif((a) => (e.key === "ArrowDown" ? Math.min(a + 1, cocok.length - 1) : Math.max(a - 1, 0)));
    } else if (e.key === "Enter") {
      if (!buka) return;
      e.preventDefault(); // memilih opsi atau menutup daftar, bukan mengirim form
      if (cocok[aktif]) pilih(cocok[aktif]);
      else tutup();
    } else if (e.key === "Escape" && buka) {
      e.preventDefault();
      e.stopPropagation();
      tutup(true); // kembali ke pilihan sebelumnya
    }
  }

  return (
    <div className="kombo">
      <input
        {...sisa}
        ref={ref}
        id={id}
        type="text"
        role="combobox"
        aria-expanded={buka}
        aria-controls={idDaftar}
        aria-autocomplete="list"
        aria-activedescendant={buka && aktif >= 0 ? `${uid}-${aktif}` : undefined}
        autoComplete="off"
        value={tampil}
        onChange={onInput}
        onKeyDown={onKeyDown}
        onFocus={() => setBuka(true)}
        onClick={() => setBuka(true)}
        onBlur={() => tutup()}
      />
      <span className="kombo-panah" aria-hidden="true" />
      {buka && (
        <ul
          id={idDaftar}
          role="listbox"
          className="kombo-daftar"
          aria-label={sisa["aria-label"] || undefined}
          onMouseDown={(e) => e.preventDefault()} /* fokus tetap di input, termasuk saat menggeser daftar */
        >
          {cocok.length ? (
            cocok.map((o, i) => (
              <li
                key={o}
                id={`${uid}-${i}`}
                role="option"
                aria-selected={o === value}
                className={`kombo-item${i === aktif ? " aktif" : ""}${o === value ? " dipilih" : ""}`}
                onMouseMove={() => aktif !== i && setAktif(i)}
                onClick={() => pilih(o)}
              >
                {o}
              </li>
            ))
          ) : (
            <li className="kombo-kosong" role="option" aria-disabled="true" aria-selected="false">
              {opsi.length || !kosongTeks ? "Tidak ditemukan" : kosongTeks}
            </li>
          )}
        </ul>
      )}
    </div>
  );
}
