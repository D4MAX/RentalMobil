"use client";

import Link from "next/link";
import { Car, CheckCircle, Clock, Key, Wallet, WarningCircle, Wrench } from "@/components/ui/ikon";
import { api } from "@/lib/api";
import { rupiah } from "@/lib/format";
import { SEGARKAN_TIAP } from "@/lib/labelAdmin";
import { useMuat } from "@/lib/useMuat";
import Badge from "@/components/Badge";
import Plat from "@/components/Plat";
import Kosong from "@/components/ui/Kosong";
import Rangka from "@/components/ui/Rangka";

export const TUGAS = {
  pengajuan_pembatalan: "Putuskan pembatalan",
  refund_transfer: "Transfer refund",
  serahkan_unit: "Serahkan unit",
  pengembalian_jatuh_tempo: "Terima pengembalian",
  tagihan_belum_dibayar: "Tagih biaya tambahan",
  jaminan_siap_dikembalikan: "Kembalikan jaminan",
};
const PENGINGAT = { perlu_servis: ["Perlu servis", "perlu"], segera: ["Segera", "segera"], aman: ["Aman", "aman"] };

// Dashboard: GET /admin/dashboard, pendapatan 7 hari dari GET /admin/laporan?periode=7.
export default function Dashboard() {
  const { data, galat, awal } = useMuat(
    async () => {
      const [d, l] = await Promise.all([
        api.get("/admin/dashboard"),
        api.get("/admin/laporan", { query: { periode: "7" } }).catch(() => null),
      ]);
      return { ...d.data, pendapatan: l ? l.data.ringkasan.total_pendapatan : null };
    },
    [],
    { tiap: SEGARKAN_TIAP },
  );

  if (awal) return <Rangka label="Memuat ringkasan" kotak={4} baris={4} />;
  if (galat) return <div className="alert galat">{galat.message}</div>;
  const h = data.hitungan;
  const tugas = data.tugas_admin || [];
  const pengingat = data.pengingat_servis || [];

  const hitungServis = pengingat.reduce((n, x) => ({ ...n, [x.status]: (n[x.status] || 0) + 1 }), {});

  return (
    <>
      <h2 className="judul-grup">Pesanan</h2>
      <div className="grid grid-4">
        <Stat
          Ikon={Clock}
          label="Menunggu pembayaran"
          isi={h.menunggu_pembayaran}
          href="/admin/pesanan?status=menunggu_pembayaran"
        />
        <Stat Ikon={CheckCircle} label="Dikonfirmasi" isi={h.dikonfirmasi} href="/admin/pesanan?status=dikonfirmasi" />
        <Stat Ikon={Key} label="Berjalan" isi={h.berjalan} href="/admin/pesanan?status=berjalan" />
        <Stat
          Ikon={WarningCircle}
          label="Pengajuan pembatalan"
          isi={h.pengajuan_pembatalan}
          href="/admin/pesanan?status=pengajuan_pembatalan"
          perhatian
        />
      </div>
      <h2 className="judul-grup">Armada dan pendapatan</h2>
      <div className="grid grid-3">
        <Stat Ikon={Car} label="Unit tersedia" isi={h.unit_tersedia} ket="siap dipesan" />
        <Stat Ikon={Wrench} label="Unit dalam servis" isi={h.unit_dalam_servis} ket="tidak muncul di katalog" />
        <Stat
          Ikon={Wallet}
          label="Pendapatan terkonfirmasi"
          isi={data.pendapatan == null ? "-" : rupiah(data.pendapatan)}
          ket="7 hari terakhir (Dikonfirmasi, Berjalan, Selesai)"
          warna
        />
      </div>
      <section className="kartu jarak">
        <div className="baris sebar">
          <h2>Perlu tindakan</h2>
          <Badge jenis={tugas.length ? "perlu" : "aman"}>{tugas.length ? `${tugas.length} tugas` : "Beres"}</Badge>
        </div>
        <p className="ket">Pesanan yang menunggu keputusan atau pengerjaan admin.</p>
        <div className="tabel-bungkus">
          <table className="tabel">
            <thead>
              <tr>
                <th>Tindakan</th>
                <th>Keterangan</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              {!tugas.length && (
                <tr>
                  <td colSpan={3}>
                    <Kosong Ikon={CheckCircle} teks="Tidak ada yang perlu ditindaklanjuti." />
                  </td>
                </tr>
              )}
              {tugas.map((t, i) => (
                <tr key={`${t.jenis}-${t.id}-${i}`}>
                  <td className="tebal">{TUGAS[t.jenis] || t.jenis}</td>
                  <td>
                    <Link href={`/admin/pesanan/${t.id}`} className="tautan">
                      {t.keterangan}
                    </Link>
                  </td>
                  <td>
                    <Link href={`/admin/pesanan/${t.id}`} className="tautan">
                      Buka
                    </Link>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </section>
      <section className="kartu">
        <div className="baris sebar">
          <h2>Pengingat servis</h2>
          <div className="baris" style={{ gap: "6px" }}>
            {Object.entries(PENGINGAT).map(
              ([k, [label, jenis]]) =>
                hitungServis[k] > 0 && (
                  <Badge key={k} jenis={jenis}>
                    {label} {hitungServis[k]}
                  </Badge>
                ),
            )}
          </div>
        </div>
        <p className="ket">
          {"Status dihitung dari odometer dan jadwal servis. "}
          <Link href="/admin/servis" className="tautan">
            Buka halaman Servis
          </Link>
        </p>
        <div className="tabel-bungkus">
          <table className="tabel">
            <tbody>
              {!pengingat.length && (
                <tr>
                  <td colSpan={2}>
                    <Kosong Ikon={CheckCircle} teks="Semua unit masih aman dari jadwal servis." />
                  </td>
                </tr>
              )}
              {pengingat.map((x) => {
                const [label, jenis] = PENGINGAT[x.status] || [x.status, ""];
                return (
                  <tr key={x.id_kendaraan}>
                    <td className="tebal">
                      <Plat>{x.plat_nomor}</Plat>
                    </td>
                    <td>
                      <Badge jenis={jenis}>{label}</Badge>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      </section>
    </>
  );
}

function Stat({ Ikon, label, isi, ket, warna, href, perhatian }) {
  const isiKartu = (
    <>
      <div className="stat-kepala">
        <div className="label">{label}</div>
        <span className="stat-ikon">
          <Ikon size={20} weight="duotone" aria-hidden="true" />
        </span>
      </div>
      <div className={isi === 0 ? "angka nol" : "angka"}>{isi}</div>
      {ket && <p className="ket">{ket}</p>}
    </>
  );
  if (href)
    return (
      <Link
        href={href}
        className={perhatian && isi > 0 ? "kartu stat perhatian" : "kartu stat"}
        style={{ textDecoration: "none", color: "inherit" }}
      >
        {isiKartu}
      </Link>
    );
  return <div className={warna ? "kartu stat warna" : "kartu stat"}>{isiKartu}</div>;
}
