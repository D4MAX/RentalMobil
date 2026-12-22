// Kotak pesan galat di atas form, dan pesan per kolom (422) di bawah isian.
import { WarningCircle } from "@/components/ui/ikon";

export function AlertGalat({ galat }) {
  if (!galat) return null;
  const adaKolom = galat.errors && Object.keys(galat.errors).length > 0;
  return (
    <div className="alert galat" role="alert">
      <span className="isi-galat">
        <WarningCircle size={18} weight="fill" aria-hidden="true" />
        <span>{adaKolom ? "Periksa lagi isian yang ditandai." : galat.message || String(galat)}</span>
      </span>
    </div>
  );
}

export function GalatKolom({ galat, nama }) {
  const pesan = galat?.errors?.[nama];
  if (!pesan) return null;
  return (
    <p id={`galat-${nama}`} className="hint galat-kolom" role="alert">
      <WarningCircle size={16} weight="fill" aria-hidden="true" />
      <span>{[].concat(pesan).join(" ")}</span>
    </p>
  );
}

/** Props aria-invalid dan aria-describedby (ke teks galat kolom) untuk isian yang punya galat. */
export function tandai(galat, nama) {
  return galat?.errors?.[nama] ? { "aria-invalid": true, "aria-describedby": `galat-${nama}` } : {};
}

export function Memuat({ teks = "Memuat..." }) {
  return (
    <p className="memuat" role="status">
      {teks}
    </p>
  );
}
