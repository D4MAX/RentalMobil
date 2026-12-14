"use client";

import Link from "next/link";
import { useState } from "react";
import { useSearchParams } from "next/navigation";
import { Car, Trash } from "@/components/ui/ikon";
import { api } from "@/lib/api";
import { useMuat } from "@/lib/useMuat";
import { useKonfirmasi } from "@/components/admin/Konfirmasi";
import Badge from "@/components/Badge";
import Plat from "@/components/Plat";
import Kosong from "@/components/ui/Kosong";
import Rangka from "@/components/ui/Rangka";
import { STATUS_UNIT } from "./DaftarMobil";

const BADGE_UNIT = {
  tersedia: "tersedia",
  disewa: "disewa",
  dalam_perawatan: "servis",
  dalam_servis: "servis",
  tidak_tersedia: "netral",
};

// Unit milik satu tipe: GET /admin/unit (disaring per tipe), hapus unit, PATCH status unit.
export default function UnitTipe({ idTipe }) {
  const q = useSearchParams();
  const [info, setInfo] = useState(null);
  const pesanSimpan = q.get("ok") === "unit" ? { teks: "Unit tersimpan.", jenis: "sukses" } : null;
  const { data, galat, awal, muatUlang } = useMuat(async () => (await api.get("/admin/unit")).data, []);
  const { buka, modal } = useKonfirmasi({
    id: "konfirmasi-unit", // beda dari pop-up simpan tipe di halaman yang sama
    onBerhasil: (a) => {
      setInfo({ teks: a.ok, jenis: "sukses" });
      muatUlang();
    },
    onGagal: (err) => setInfo({ teks: err.message, jenis: "galat" }),
  });
  const pesan = info || pesanSimpan;

  function hapusUnit(u) {
    buka({
      judul: "Hapus unit?",
      teks: `Unit ${u.plat_nomor} dipindahkan ke tempat sampah.`,
      label: "Ya, hapus",
      bahaya: true,
      ok: `Unit ${u.plat_nomor} dihapus.`,
      jalan: (k) => api.del(`/admin/unit/${u.id}`, { query: { konfirmasi: k ? 1 : undefined } }),
    });
  }
  function ubahStatus(u, ke) {
    const non = ke === "tidak_tersedia";
    buka({
      judul: non ? "Tandai tidak tersedia?" : "Tandai tersedia?",
      teks: non
        ? `Unit ${u.plat_nomor} tidak muncul di katalog sampai ditandai tersedia lagi. Jika ada pesanan Dikonfirmasi yang kekurangan unit, sistem menampilkan daftarnya lebih dulu.`
        : `Unit ${u.plat_nomor} kembali muncul di katalog dan bisa dipesan.`,
      label: "Ya, tandai",
      bahaya: non,
      ok: `Status unit ${u.plat_nomor} diubah menjadi ${STATUS_UNIT[ke].toLowerCase()}.`,
      jalan: (k) => api.patch(`/admin/unit/${u.id}/status`, { json: { status: ke, konfirmasi: k } }),
    });
  }

  const unit = (data || []).filter((u) => String(u.id_tipe) === String(idTipe));
  return (
    <section className="kartu" id="unit">
      <div className="baris" style={{ justifyContent: "space-between", alignItems: "center" }}>
        <h2>Unit tipe ini</h2>
        <Link href={`/admin/kelola-mobil/unit/baru?tipe=${idTipe}`} className="btn sm">
          Tambah unit
        </Link>
      </div>
      <p className="ket">
        Status Disewa mengikuti pesanan Berjalan. Unit yang sedang disewa tidak bisa diubah statusnya.
      </p>
      {pesan && (
        <div className={`alert ${pesan.jenis}`} role="status">
          {pesan.teks}
        </div>
      )}
      {awal ? (
        <Rangka label="Memuat unit" baris={3} polos />
      ) : galat ? (
        <div className="alert galat">{galat.message}</div>
      ) : (
        <div className="tabel-bungkus tabel-tumbuh">
          <table className="tabel">
            <thead>
              <tr>
                <th>Plat nomor</th>
                <th>Warna</th>
                <th>Transmisi</th>
                <th className="angka">Odometer</th>
                <th>Status</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              {!unit.length && (
                <tr>
                  <td colSpan={6}>
                    <Kosong
                      Ikon={Car}
                      teks="Belum ada unit untuk tipe ini."
                      href={`/admin/kelola-mobil/unit/baru?tipe=${idTipe}`}
                      aksi="Tambah unit"
                    />
                  </td>
                </tr>
              )}
              {unit.map((u) => {
                const s = u.status_tampil || u.status;
                const kunci = s === "disewa" || s === "dalam_perawatan" || s === "dalam_servis";
                return (
                  <tr key={u.id}>
                    <td>
                      <Plat>{u.plat_nomor}</Plat>
                    </td>
                    <td>{u.warna}</td>
                    <td>{u.transmisi === "matic" ? "Matic" : "Manual"}</td>
                    <td className="angka">
                      {u.km_terakhir != null ? `${Number(u.km_terakhir).toLocaleString("id-ID")} km` : "-"}
                    </td>
                    <td>
                      <Badge jenis={BADGE_UNIT[s] || ""}>{STATUS_UNIT[s] || s}</Badge>
                    </td>
                    <td className="aksi-baris">
                      {s === "tersedia" && (
                        <button type="button" className="btn garis sm" onClick={() => ubahStatus(u, "tidak_tersedia")}>
                          Tandai tidak tersedia
                        </button>
                      )}
                      {s === "tidak_tersedia" && (
                        <button type="button" className="btn garis sm" onClick={() => ubahStatus(u, "tersedia")}>
                          Tandai tersedia
                        </button>
                      )}{" "}
                      <Link href={`/admin/kelola-mobil/unit/${u.id}`} className="tautan">
                        Ubah
                      </Link>
                      {!kunci && (
                        <>
                          {" · "}
                          <button type="button" className="tautan" onClick={() => hapusUnit(u)}>
                            <Trash size={16} aria-hidden="true" /> Hapus
                          </button>
                        </>
                      )}
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      )}
      {modal}
    </section>
  );
}
