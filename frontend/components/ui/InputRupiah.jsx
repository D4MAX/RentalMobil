"use client";
// Input angka ribuan (nominal rupiah, odometer): tampil "1.500.000", yang terkirim (input hidden bernama `name`) tetap "1500000".
import { useEffect, useLayoutEffect, useRef, useState } from "react";

const digit = (s) => String(s ?? "").replace(/\D/g, "").replace(/^0+(?=\d)/, "");
// Nilai dari props/BE (angka atau "350000.00"), bukan teks ketikan.
const dariNilai = (v) => digit(String(v ?? "").split(".")[0]);
export const formatRibuan = (d) => d.replace(/\B(?=(\d{3})+(?!\d))/g, ".");

export default function InputRupiah({ name, value, defaultValue, onChange, min, ...rest }) {
  const [isi, setIsi] = useState(() => dariNilai(defaultValue));
  const d = value !== undefined ? dariNilai(value) : isi;
  const ref = useRef(null);
  const kursor = useRef(null); // jumlah digit di kiri kursor, dipulihkan setelah render

  useLayoutEffect(() => {
    const el = ref.current;
    if (kursor.current == null || !el) return;
    let n = kursor.current;
    let p = 0;
    while (p < el.value.length && n > 0) if (/\d/.test(el.value[p++])) n--;
    el.setSelectionRange(p, p);
    kursor.current = null;
  });

  // atribut min tidak berlaku di type="text", jadi lewat validasi kustom browser
  useEffect(() => {
    ref.current.setCustomValidity(min != null && d && Number(d) < min ? `Nilai minimal ${formatRibuan(String(min))}.` : "");
  }, [min, d]);

  // form.reset() tidak menyentuh state React; kembalikan ke nilai awal.
  useEffect(() => {
    const form = ref.current?.form;
    if (!form) return;
    const awal = () => setIsi(dariNilai(defaultValue));
    form.addEventListener("reset", awal);
    return () => form.removeEventListener("reset", awal);
  }, [defaultValue]);

  function ubah(e) {
    const el = e.target;
    const semua = el.value.replace(/\D/g, "");
    const kiri = el.value.slice(0, el.selectionStart ?? el.value.length).replace(/\D/g, "").length;
    const baru = digit(el.value);
    // nol di depan yang dibuang selalu berada di kiri kursor
    kursor.current = kiri - Math.min(semua.length - baru.length, kiri);
    setIsi(baru);
    onChange?.(baru);
  }

  return (
    <>
      <input {...rest} ref={ref} type="text" inputMode="numeric" autoComplete="off" value={formatRibuan(d)} onChange={ubah} />
      <input type="hidden" name={name} value={d} />
    </>
  );
}
