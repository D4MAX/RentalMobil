"use client";

import Link from "next/link";
import { useState } from "react";
import { api } from "@/lib/api";
import { namaTipe, rupiah } from "@/lib/format";
import { fotoKartu } from "@/lib/fotoMobil";
import { rentang, tglKembali } from "@/lib/status";
import { useMuat } from "@/lib/useMuat";
import Badge from "@/components/Badge";
import { ClipboardText } from "@/components/ui/ikon";
import Kosong from "@/components/ui/Kosong";
import Rangka from "@/components/ui/Rangka";
import Tahapan from "@/components/Tahapan";
import FormNilai from "@/components/riwayat/FormNilai";

// Data pesanan tidak memuat thumbnail tipe, jadi diambil dari GET /katalog/tipe/{id} sekali per tipe.
// Galat (mis. tipe sudah dihapus) disimpan sebagai null supaya kartu memakai gambar cadangan.
const thumbTipe = new Map();
function ambilThumb(id) {
  if (!thumbTipe.has(id))
    thumbTipe.set(
      id,
      api.get(`/katalog/tipe/${id}`).then(
        (r) => r.data?.thumbnail || null,
        () => null,
      ),
    );
  return thumbTipe.get(id);
}

// Riwayat pemesanan pelanggan dari GET /pemesanan?tab=berlangsung|riwayat (10 per halaman).
export default function Riwayat() {
  return (
    <>
      <input className="tab-radio" type="radio" name="tab-riwayat" id="tab-1" defaultChecked />
      <input className="tab-radio" type="radio" name="tab-riwayat" id="tab-2" />
      <div className="tab-bar">
        <label className="tab" htmlFor="tab-1">
          Berlangsung
        </label>
        <label className="tab" htmlFor="tab-2">
          Riwayat
        </label>
      </div>
      <div className="panel p-1">
        <DaftarTab tab="berlangsung" />
      </div>
      <div className="panel p-2">
        <DaftarTab tab="riwayat" />
      </div>
    </>
  );
}

function DaftarTab({ tab }) {
  const [halaman, setHalaman] = useState(1);
  const { data, galat, awal, memuat } = useMuat(async () => {
    // ambil semua halaman sampai yang diminta (tombol "Muat lebih banyak")
    const semua = [];
    let meta = {};
    for (let p = 1; p <= halaman; p++) {
      const res = await api.get("/pemesanan", { query: { tab, page: p, per_page: 10 } });
      semua.push(...res.data);
      meta = res.meta || {};
    }
    const id = [...new Set(semua.map((p) => p.tipe?.id).filter(Boolean))];
    const thumb = Object.fromEntries(await Promise.all(id.map(async (i) => [i, await ambilThumb(i)])));
    return { semua, thumb, ada_lagi: meta.page * meta.per_page < meta.total };
  }, [tab, halaman]);

  if (awal) return <Rangka label="Memuat pesanan" baris={3} polos kartu />;
  if (galat)
    return (
      <div className="alert galat" role="alert">
        {galat.message}
      </div>
    );
  if (!data.semua.length) {
    return (
      <div className="kotak">
        <Kosong
          Ikon={ClipboardText}
          judul="Belum ada pesanan"
          teks={
            tab === "berlangsung"
              ? "Pesanan yang sedang diproses akan tampil di sini."
              : "Pesanan yang selesai atau dibatalkan akan tampil di sini."
          }
          href="/katalog"
          aksi="Buka Katalog"
        />
      </div>
    );
  }
  return (
    <>
      {data.semua.map((p) => (
        <KartuPesanan key={p.id} p={p} thumbnail={data.thumb[p.tipe?.id]} />
      ))}
      {data.ada_lagi && (
        <button className="btn garis blok" type="button" disabled={memuat} onClick={() => setHalaman((h) => h + 1)}>
          {memuat ? "Memuat..." : "Muat lebih banyak"}
        </button>
      )}
    </>
  );
}

const AKSI = {
  bayar: (p) => ({ href: `/user/pesanan/${p.id}/bayar`, label: "Bayar sekarang", kelas: "btn sm" }),
  ajukan_pembatalan: (p) => ({
    href: `/user/pesanan/${p.id}#ajukan-batal`,
    label: "Ajukan pembatalan",
    kelas: "btn sm garis",
  }),
  pesan_lagi: () => ({ href: "/katalog", label: "Pesan lagi", kelas: "btn sm garis" }),
};

function KartuPesanan({ p, thumbnail }) {
  const aksi = AKSI[p.aksi_utama]?.(p);
  return (
    <div className="kartu">
      <img src={fotoKartu({ nama: p.tipe.nama, thumbnail, foto: p.tipe.foto || [] }, p.jenis_sewa)} alt={namaTipe(p.tipe)} />
      <div className="detail">
        <b>{namaTipe(p.tipe)}</b> · {p.nomor}{" "}
        <Badge status={p.status} label={p.label_status_tampilan} peringatan={p.tagihan_tambahan_belum_lunas} />
        {p.tagihan_tambahan_belum_lunas && <span className="tanda-tagihan">Ada tagihan tambahan</span>}
        <br />
        {rentang(p.tgl_mulai, tglKembali(p.tgl_mulai, p.durasi))} · {p.durasi} hari · {rupiah(p.total_biaya)}
        <Tahapan status={p.status} />
        <div className="aksi-kartu">
          {aksi && (
            <Link className={aksi.kelas} href={aksi.href}>
              {aksi.label}
            </Link>
          )}
          <Link className="tautan" href={`/user/pesanan/${p.id}`}>
            Lihat detail
          </Link>
        </div>
        {p.aksi_utama === "beri_review" && <FormNilai idPesanan={p.id} />}
      </div>
    </div>
  );
}
