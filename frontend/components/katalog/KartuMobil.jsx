import Link from "next/link";
import { Armchair, Car, GasPump, Gear, Star } from "@/components/ui/ikon";
import { rupiah } from "@/lib/format";
import { fotoKartu } from "@/lib/fotoMobil";

const hurufAwal = (s) => String(s || "").replace(/^./, (c) => c.toUpperCase());
const SEDIKIT = 2; // sisa unit sebanyak ini atau kurang ditonjolkan dengan warna aksen

// Satu kartu di daftar katalog. tipe = data GET /katalog/tipe, jenis = dengan_sopir | lepas_kunci.
// Dipakai dari komponen klien (HasilKatalog), jadi ikon dari jalur ssr (tanpa Context) yang berlaku di keduanya.
export default function KartuMobil({ tipe, jenis, cari }) {
  const trans = cari.transmisi;
  const query = new URLSearchParams({ jenis, tgl_mulai: cari.tgl_mulai, durasi: cari.durasi });
  if (jenis === "lepas_kunci" && trans) query.set("transmisi", trans);

  const harga = (nilai) => (
    <span className="tarif-harga">
      <b className="oranye">{rupiah(nilai)}</b>/hari
    </span>
  );
  // lepas kunci: satu baris per transmisi tersedia (hanya yang dipilih bila difilter), dengan sopir: satu harga
  const barisTarif = (tipe.transmisi_tersedia || [])
    .filter((t) => !trans || t === trans)
    .map((t) => [t, tipe.tarif[`lepas_kunci_${t}`]])
    .filter(([, nilai]) => nilai != null);

  const sisa = tipe.sisa_unit;
  return (
    <div className="kotak mobil">
      <img src={fotoKartu(tipe, jenis, trans)} alt={tipe.nama} loading="lazy" />
      <div className="nama">{tipe.tahun ? `${tipe.nama} ${tipe.tahun}` : tipe.nama}</div>
      <div className="isi">
        <div className="merk">{tipe.merk}</div>
        <div className="spek">
          <span>
            <Armchair size={16} aria-hidden="true" /> {tipe.kursi} kursi
          </span>
          <span>
            <GasPump size={16} aria-hidden="true" /> {hurufAwal(tipe.bahan_bakar)}
          </span>
        </div>
        {jenis === "dengan_sopir" ? (
          harga(tipe.tarif.dengan_sopir)
        ) : (
          <span className="tarif-baris">
            {barisTarif.map(([t, nilai]) => (
              <span key={t} className="tarif-satu">
                <span className="tarif-label">
                  <Gear size={14} aria-hidden="true" /> {hurufAwal(t)}
                </span>
                {harga(nilai)}
              </span>
            ))}
          </span>
        )}
        <div className="info">
          <span className={`rating${tipe.rating_rata == null ? "" : " ada"}`}>
            <Star size={16} weight={tipe.rating_rata == null ? "regular" : "fill"} aria-hidden="true" />{" "}
            {tipe.rating_rata == null ? "Belum ada ulasan" : String(tipe.rating_rata).replace(".", ",")}
          </span>
          <span className={`sisa${sisa <= SEDIKIT ? " sedikit" : ""}`}>
            <Car size={16} aria-hidden="true" /> Sisa {sisa} unit
          </span>
        </div>
        <Link className="btn" href={`/pesan/${tipe.id}?${query}`}>
          Pesan
        </Link>
      </div>
    </div>
  );
}
