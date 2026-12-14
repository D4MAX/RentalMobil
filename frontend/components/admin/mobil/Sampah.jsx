"use client";

import Link from "next/link";
import { useState } from "react";
import { ArrowCounterClockwise, Trash } from "@/components/ui/ikon";
import { api } from "@/lib/api";
import { namaTipe, tanggal } from "@/lib/format";
import { useMuat } from "@/lib/useMuat";
import { useKonfirmasi } from "@/components/admin/Konfirmasi";
import Plat from "@/components/Plat";
import Kosong from "@/components/ui/Kosong";
import Rangka from "@/components/ui/Rangka";

const sisa = (h) => (h === 0 ? "Menunggu pembersihan" : `${h} hari lagi`);

// Tempat sampah: GET /admin/sampah, POST /admin/{tipe|unit}/{id}/pulihkan, DELETE /admin/sampah/{tipe|unit}/{id}?konfirmasi=true.
export default function Sampah() {
  const { data, galat, awal, muatUlang } = useMuat(async () => (await api.get("/admin/sampah")).data);
  const [info, setInfo] = useState(null);
  const [sibuk, setSibuk] = useState(false);
  const { buka, modal } = useKonfirmasi({
    onBerhasil: (a) => {
      setInfo({ teks: a.ok, jenis: "sukses" });
      muatUlang();
    },
    onGagal: (err) => setInfo({ teks: err.message, jenis: "galat" }),
  });

  if (awal) return <Rangka label="Memuat tempat sampah" baris={4} />;
  if (galat) return <div className="alert galat">{galat.message}</div>;
  const { tipe, unit } = data;

  async function pulihkan(jenis, id, nama) {
    setSibuk(true);
    try {
      await api.post(`/admin/${jenis}/${id}/pulihkan`);
      setInfo({ teks: `${nama} dipulihkan.`, jenis: "sukses" });
      muatUlang();
    } catch (err) {
      setInfo({
        teks: err.code === "UNIT_TIPE_DI_SAMPAH" ? `Pulihkan tipenya dulu. ${err.message}` : err.message,
        jenis: "galat",
      });
    } finally {
      setSibuk(false);
    }
  }

  function hapusPermanen(jenis, id, nama, teks) {
    buka({
      judul: "Hapus permanen?",
      teks: `${teks} Tindakan ini tidak bisa dibatalkan.`,
      label: "Ya, hapus permanen",
      bahaya: true,
      ok: `${nama} dihapus permanen.`,
      jalan: () => api.del(`/admin/sampah/${jenis}/${id}?konfirmasi=true`),
    });
  }

  const aksi = ({ jenis, id, nama, teks, boleh = true, ket }) => (
    <td className="aksi-baris">
      {ket ? (
        <span className="kecil abu">{ket}</span>
      ) : (
        <button type="button" className="btn sm" disabled={sibuk} onClick={() => pulihkan(jenis, id, nama)}>
          <ArrowCounterClockwise size={16} aria-hidden="true" /> Pulihkan
        </button>
      )}{" "}
      {boleh && (
        <button type="button" className="tautan" onClick={() => hapusPermanen(jenis, id, nama, teks)}>
          <Trash size={16} aria-hidden="true" /> Hapus permanen
        </button>
      )}
    </td>
  );

  const tabel = ({ judul, kepala, kosong, rows, jumlah }) => (
    <section className="kartu jarak">
      <h2>{judul}</h2>
      <div className="tabel-bungkus">
        <table className="tabel">
          <thead>
            <tr>
              {kepala.map((k) => (
                <th key={k}>{k}</th>
              ))}
              <th></th>
            </tr>
          </thead>
          <tbody>
            {!jumlah && (
              <tr>
                <td colSpan={kepala.length + 1}>
                  <Kosong Ikon={Trash} teks={kosong} />
                </td>
              </tr>
            )}
            {rows}
          </tbody>
        </table>
      </div>
    </section>
  );

  return (
    <>
      <p>
        <Link className="tautan" href="/admin/kelola-mobil">
          &larr; Kembali ke Kelola Mobil
        </Link>
      </p>
      {info && (
        <div className={`alert ${info.jenis}`} role="status">
          {info.teks}
        </div>
      )}
      {!tipe.length && !unit.length ? (
        <section className="kartu">
          <Kosong Ikon={Trash} teks="Tempat sampah kosong." href="/admin/kelola-mobil" aksi="Kembali ke Kelola Mobil" />
        </section>
      ) : (
        <>
          {tabel({
            judul: "Tipe",
            kepala: ["Tipe", "Unit di sampah", "Dihapus", "Sisa waktu"],
            kosong: "Tidak ada tipe.",
            jumlah: tipe.length,
            rows: tipe.map((t) => (
              <tr key={t.id}>
                <td>
                  {t.merk} {t.nama} {t.tahun}
                </td>
                <td>{t.jumlah_unit_di_sampah}</td>
                <td>{tanggal(t.dihapus_pada, true)}</td>
                <td>{sisa(t.sisa_hari)}</td>
                {aksi({
                  jenis: "tipe",
                  id: t.id,
                  nama: `Tipe ${namaTipe(t)}`,
                  teks: `Tipe ${namaTipe(t)} beserta fotonya${t.jumlah_unit_di_sampah ? ` dan ${t.jumlah_unit_di_sampah} unit di tempat sampah` : ""} dihapus selamanya.`,
                })}
              </tr>
            )),
          })}
          {tabel({
            judul: "Unit",
            kepala: ["Unit", "Tipe", "Dihapus", "Sisa waktu"],
            kosong: "Tidak ada unit.",
            jumlah: unit.length,
            rows: unit.map((u) => (
              <tr key={u.id}>
                <td>
                  <Plat>{u.plat_nomor}</Plat> {u.warna}
                </td>
                <td>{u.tipe ? namaTipe({ nama: u.tipe.nama, tahun: u.tahun }) : "-"}</td>
                <td>{tanggal(u.dihapus_pada, true)}</td>
                <td>{u.punya_riwayat ? "Punya riwayat, tidak dibuang otomatis" : sisa(u.sisa_hari)}</td>
                {aksi({
                  jenis: "unit",
                  id: u.id,
                  nama: `Unit ${u.plat_nomor}`,
                  teks: `Unit ${u.plat_nomor} dihapus selamanya.`,
                  boleh: !u.punya_riwayat,
                  ket: u.tipe?.terhapus ? "Pulihkan tipenya dulu" : null,
                })}
              </tr>
            )),
          })}
        </>
      )}
      {modal}
    </>
  );
}
