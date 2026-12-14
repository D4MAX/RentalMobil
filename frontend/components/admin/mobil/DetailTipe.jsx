"use client";

import Link from "next/link";
import { useParams } from "next/navigation";
import { api } from "@/lib/api";
import { namaTipe } from "@/lib/format";
import { useMuat } from "@/lib/useMuat";
import FormTipe from "./FormTipe";
import UnitTipe from "./UnitTipe";

// Halaman detail tipe: info tipe + daftar unit. Form ubah tipe dan tambah unit ada di halaman terpisah.
export default function DetailTipe() {
  const { id } = useParams();
  const {
    data: t,
    galat,
    awal,
  } = useMuat(async () => (await api.get(`/admin/tipe/${encodeURIComponent(id)}`)).data, [id]);
  if (awal) return <p className="memuat">Memuat...</p>;
  if (galat) return <div className="alert galat">{galat.status === 404 ? "Tipe tidak ditemukan." : galat.message}</div>;
  const baris = [
    ["Merk", t.merk],
    ["Tahun", t.tahun],
    ["Kursi", t.kursi],
    ["Bahan bakar", t.bahan_bakar],
  ];
  return (
    <>
      <div className="baris" style={{ justifyContent: "space-between", alignItems: "center" }}>
        <h1>{namaTipe(t)}</h1>
        <Link className="btn garis" href={`/admin/kelola-mobil/tipe/${id}/ubah`}>
          Ubah tipe
        </Link>
      </div>
      <section className="kartu">
        <h2>Info tipe</h2>
        <dl className="kolom-2">
          {baris.map(([k, v]) => (
            <div key={k}>
              <dt className="kecil abu">{k}</dt>
              <dd style={{ margin: "0 0 10px", textTransform: "capitalize" }}>{v ?? "-"}</dd>
            </div>
          ))}
        </dl>
      </section>
      <UnitTipe idTipe={id} />
    </>
  );
}

// /tipe/baru = form tambah tipe; /tipe/{id} = halaman detail.
export function DetailAtauForm() {
  return useParams().id === "baru" ? <FormTipe /> : <DetailTipe />;
}

export function KembaliKeDetail() {
  const { id } = useParams();
  return (
    <Link className="kembali" href={`/admin/kelola-mobil/tipe/${id}`}>
      ← Kembali ke detail tipe
    </Link>
  );
}
