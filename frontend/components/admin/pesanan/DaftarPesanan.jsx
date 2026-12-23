"use client";

import Link from "next/link";
import { ClipboardText } from "@/components/ui/ikon";
import { useRouter, useSearchParams } from "next/navigation";
import { api } from "@/lib/api";
import { namaTipe, tanggal } from "@/lib/format";
import { SEGARKAN_TIAP } from "@/lib/labelAdmin";
import { st, STATUS } from "@/lib/status";
import { useMuat } from "@/lib/useMuat";
import Badge from "@/components/Badge";
import Plat from "@/components/Plat";
import Kosong from "@/components/ui/Kosong";
import Rangka from "@/components/ui/Rangka";

// Tombol per status. Respons daftar tidak membawa flag aksi, jadi selesai dan dibatalkan tetap "Lihat detail".
const TOMBOL = {
  dikonfirmasi: { label: "Serahkan unit", ke: "/serah-terima" },
  berjalan: { label: "Selesaikan pesanan", ke: "/pengembalian" },
  pengajuan_pembatalan: { label: "Putuskan pembatalan", ke: "" },
};

// Bila flag aksi false karena tanggal belum tiba, baris hanya menampilkan "Lihat detail" (halaman serah
// terima/pengembalian akan mengalihkan ke detail juga). Tanggalnya ditampilkan di halaman detail.
const BELUM_WAKTUNYA = {
  dikonfirmasi: ["bisa_serahkan", "serah_paling_cepat"],
  berjalan: ["bisa_selesaikan", "selesai_paling_cepat"],
};
function belumWaktunya(p) {
  const [flag, tgl] = BELUM_WAKTUNYA[p.status] || [];
  return !!p.aksi && p.aksi[flag] === false && !!p.aksi[tgl];
}

// Daftar pesanan admin: GET /admin/pemesanan?status&q&page (15 per halaman).
// Filter status berupa dropdown; pilihan disimpan di alamat halaman.
export default function DaftarPesanan() {
  const router = useRouter();
  const q = useSearchParams();
  const status = q.get("status") || "";
  const cari = q.get("q") || "";
  const page = Number(q.get("page") || 1);
  const { data, galat, awal } = useMuat(
    async () => await api.get("/admin/pemesanan", { query: { status, q: cari, page, per_page: 15 } }),
    [status, cari, page],
    { tiap: SEGARKAN_TIAP },
  );
  const alamat = (ubah) => {
    const x = new URLSearchParams(q);
    for (const [k, v] of Object.entries(ubah)) v ? x.set(k, v) : x.delete(k);
    if (!("page" in ubah)) x.delete("page");
    const s = x.toString();
    return "/admin/pesanan" + (s ? "?" + s : "");
  };

  return (
    <>
      <form
        className="kartu filter-pesanan"
        action="/admin/pesanan"
        method="get"
        key={`${status}|${cari}`}
        aria-label="Cari dan saring pesanan"
      >
        <select
          name="status"
          aria-label="Saring status"
          defaultValue={status}
          onChange={(e) => router.push(alamat({ status: e.target.value }))}
        >
          <option value="">Semua status</option>
          {Object.entries(STATUS).map(([k, v]) => (
            <option key={k} value={k}>
              {v.label}
            </option>
          ))}
        </select>
        <input
          name="q"
          type="search"
          maxLength={100}
          defaultValue={cari}
          placeholder="Nomor pesanan atau pelanggan"
          aria-label="Cari pesanan"
        />
        <button className="btn sm" type="submit">
          Cari
        </button>
      </form>
      {awal ? (
        <Rangka label="Memuat pesanan" baris={6} />
      ) : galat ? (
        <div className="alert galat">{galat.message}</div>
      ) : !data.data.length ? (
        <section className="kartu">
          <Kosong
            Ikon={ClipboardText}
            teks={status || cari ? "Tidak ada pesanan yang cocok dengan filter ini." : "Belum ada pesanan yang masuk."}
            href={status || cari ? "/admin/pesanan" : undefined}
            aksi="Tampilkan semua"
          />
        </section>
      ) : (
        <Tabel res={data} status={status} alamat={alamat} />
      )}
    </>
  );
}

function Tabel({ res, status, alamat }) {
  const m = res.meta || {};
  const jmlHal = Math.ceil((m.total || 0) / (m.per_page || 15));
  return (
    <section className="kartu">
      <p className="filter-info">
        Menampilkan {res.data.length} dari {m.total} pesanan
        {status ? ` berstatus ${st(status).label.toLowerCase()}` : ""}.
      </p>
      <div className="tabel-bungkus">
        <table className="tabel">
          <thead>
            <tr>
              <th>Tanggal mulai</th>
              <th>Pesanan</th>
              <th>Pelanggan</th>
              <th>Unit</th>
              <th>Dipesan</th>
              <th>Status</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            {res.data.map((p) => (
              <tr key={p.id}>
                <td>{tanggal(p.tgl_mulai, true)}</td>
                <td className="tebal">
                  <Link className="tautan" href={`/admin/pesanan/${p.id}`}>
                    {p.nomor}
                  </Link>
                </td>
                <td>
                  <Link className="tautan" href={`/admin/pesanan/${p.id}`}>
                    {p.pelanggan.nama}
                  </Link>
                </td>
                <td>
                  {namaTipe(p.tipe)}
                  {p.plat_nomor && (
                    <>
                      {" · "}
                      <Plat>{p.plat_nomor}</Plat>
                    </>
                  )}
                </td>
                <td>{tanggal(p.tgl_pesan, true)}</td>
                <td>
                  <Badge
                    status={p.status}
                    label={p.label_status_tampilan}
                    peringatan={p.tagihan_tambahan_belum_lunas}
                  />
                </td>
                <td>
                  <Link
                    className="tautan"
                    href={`/admin/pesanan/${p.id}${belumWaktunya(p) ? "" : TOMBOL[p.status]?.ke || ""}`}
                  >
                    {belumWaktunya(p) ? "Lihat detail" : TOMBOL[p.status]?.label || "Lihat detail"}
                  </Link>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {jmlHal > 1 && (
        <div className="baris" style={{ justifyContent: "space-between", alignItems: "center", marginTop: "12px" }}>
          {m.page > 1 ? (
            <Link className="btn garis sm" href={alamat({ page: m.page - 1 })}>
              ← Sebelumnya
            </Link>
          ) : (
            <span />
          )}
          <span className="abu kecil">
            Halaman {m.page} dari {jmlHal}
          </span>
          {m.page < jmlHal ? (
            <Link className="btn garis sm" href={alamat({ page: m.page + 1 })}>
              Berikutnya →
            </Link>
          ) : (
            <span />
          )}
        </div>
      )}
      <p className="kecil abu" style={{ margin: "12px 0 0" }}>
        Tombol di kolom terakhir menyesuaikan status pesanan. Klik nomor pesanan atau nama pelanggan untuk membuka detail.
      </p>
    </section>
  );
}
