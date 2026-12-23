"use client";

import Link from "next/link";
import { useState } from "react";
import { useSearchParams } from "next/navigation";
import { Car, Trash } from "@/components/ui/ikon";
import { api } from "@/lib/api";
import { namaTipe, rupiah } from "@/lib/format";
import { fotoKartu } from "@/lib/fotoMobil";
import { useMuat } from "@/lib/useMuat";
import { useKonfirmasi } from "@/components/admin/Konfirmasi";
import Kosong from "@/components/ui/Kosong";
import Rangka from "@/components/ui/Rangka";

export const STATUS_UNIT = {
  tersedia: "Tersedia",
  disewa: "Disewa",
  dalam_perawatan: "Dalam servis",
  dalam_servis: "Dalam servis",
  tidak_tersedia: "Tidak tersedia",
};
export const BAHAN_BAKAR = { bensin: "Bensin", diesel: "Diesel" };
const OK = { tipe: "Tipe tersimpan. Katalog sudah diperbarui." };

const harga = (n) => (n ? rupiah(n) : "-");

// Dua tarif dalam satu sel supaya tabel muat di layar 1280 px tanpa digulir.
function TarifTumpuk({ manual, matic }) {
  return (
    <div className="tarif-tumpuk">
      <span className="abu">Manual</span>
      <span>{harga(manual)}</span>
      <span className="abu">Matic</span>
      <span>{harga(matic)}</span>
    </div>
  );
}

// Kelola Mobil: GET /admin/tipe dan hapus tipe. Unit dikelola di halaman tipe (UnitTipe).
export default function DaftarMobil() {
  const q = useSearchParams();
  // Next.js menyimpan halaman yang pernah dibuka (state ikut tersimpan), jadi pesan dicatat bersama alamatnya.
  const alamat = q.toString();
  const [infoAksi, setInfoAksi] = useState(null);
  const info =
    infoAksi?.alamat === alamat ? infoAksi : OK[q.get("ok")] ? { teks: OK[q.get("ok")], jenis: "sukses" } : null;
  const setInfo = (x) => setInfoAksi({ ...x, alamat });
  const { data, galat, awal, muatUlang } = useMuat(async () => {
    return { tipe: (await api.get("/admin/tipe")).data };
  });
  const { buka, modal } = useKonfirmasi({
    onBerhasil: (a) => {
      setInfo({ teks: a.ok, jenis: "sukses" });
      muatUlang();
    },
    onGagal: (err) => setInfo({ teks: err.message, jenis: "galat" }),
  });

  if (awal) return <Rangka label="Memuat data mobil" baris={5} />;
  if (galat) return <div className="alert galat">{galat.message}</div>;
  // nama dulu, lalu tahun lama ke baru, supaya tipe bernama sama berdekatan
  const tipe = [...data.tipe].sort((a, b) => a.nama.localeCompare(b.nama, "id") || (a.tahun ?? 0) - (b.tahun ?? 0));

  function hapusTipe(t) {
    buka({
      judul: "Hapus tipe?",
      teks: `Tipe ${namaTipe(t)} dipindahkan ke tempat sampah dan tidak tampil di katalog. Tipe yang masih punya unit tidak bisa dihapus.`,
      label: "Ya, hapus",
      bahaya: true,
      ok: `Tipe ${namaTipe(t)} dihapus.`,
      jalan: () => api.del(`/admin/tipe/${t.id}`),
    });
  }

  return (
    <>
      {info && (
        <div className={`alert ${info.jenis}`} role="status">
          {info.teks}
        </div>
      )}
      <div className="baris" style={{ marginBottom: "16px" }}>
        <Link href="/admin/kelola-mobil/tipe/baru" className="btn">
          Tambah tipe
        </Link>
        <Link href="/admin/kelola-mobil/sampah" className="btn garis">
          Tempat sampah
        </Link>
      </div>
      <section className="kartu">
        <h2>Tipe mobil</h2>
        <p className="ket">
          Tarif per hari. Unit mobil dikelola di dalam tipenya: klik jumlah unit atau Ubah. Tipe yang masih punya unit
          atau pemesanan tidak bisa dihapus.
        </p>
        <div className="tabel-bungkus">
          <table className="tabel tabel-tipe">
            <thead>
              <tr>
                <th></th>
                <th>Tipe</th>
                <th>Merk</th>
                <th>Tahun</th>
                <th>Kursi</th>
                <th>BBM</th>
                <th>Lepas kunci</th>
                <th>Dengan sopir</th>
                <th>Unit</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              {!tipe.length && (
                <tr>
                  <td colSpan={10}>
                    <Kosong
                      Ikon={Car}
                      teks="Belum ada tipe mobil."
                      href="/admin/kelola-mobil/tipe/baru"
                      aksi="Tambah tipe"
                    />
                  </td>
                </tr>
              )}
              {tipe.map((t) => (
                <tr key={t.id}>
                  <td>
                    {}
                    <img
                      className="thumb"
                      src={
                        t.thumbnail ||
                        t.foto?.[0]?.url ||
                        fotoKartu(
                          { nama: t.nama, foto: [] },
                          t.harga_sopir_manual || t.harga_sopir_matic ? "dengan_sopir" : "lepas_kunci",
                        )
                      }
                      alt=""
                    />
                  </td>
                  <td className="tebal">{t.nama}</td>
                  <td>{t.merk}</td>
                  <td>{t.tahun ?? "-"}</td>
                  <td>{t.kursi}</td>
                  <td>{BAHAN_BAKAR[t.bahan_bakar] || t.bahan_bakar}</td>
                  <td>
                    <TarifTumpuk manual={t.harga_lepas_kunci_manual} matic={t.harga_lepas_kunci_matic} />
                  </td>
                  <td>
                    <TarifTumpuk manual={t.harga_sopir_manual} matic={t.harga_sopir_matic} />
                  </td>
                  <td>
                    <Link href={`/admin/kelola-mobil/tipe/${t.id}`} className="tautan nowrap">
                      {t.jumlah_unit} unit
                    </Link>
                  </td>
                  <td>
                    <div className="aksi-sejajar">
                      <Link href={`/admin/kelola-mobil/tipe/${t.id}/ubah`} className="tautan">
                        Ubah
                      </Link>
                      <button type="button" className="tautan" onClick={() => hapusTipe(t)}>
                        <Trash size={16} aria-hidden="true" /> Hapus
                      </button>
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </section>
      {modal}
    </>
  );
}
