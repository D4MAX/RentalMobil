import Link from "next/link";

// Keadaan kosong: ikon, kalimat singkat, dan (bila ada) tombol aksi. Dipakai di dalam sel tabel atau kartu.
export default function Kosong({ Ikon, judul, teks, href, aksi }) {
  return (
    <div className="kosong-isi">
      <Ikon size={32} weight="duotone" aria-hidden="true" />
      {judul && <h2>{judul}</h2>}
      <p>{teks}</p>
      {href && (
        <Link className="btn sm" href={href}>
          {aksi}
        </Link>
      )}
    </div>
  );
}
