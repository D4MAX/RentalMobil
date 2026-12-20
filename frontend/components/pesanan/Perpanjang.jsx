"use client";

import { useState } from "react";
import { api } from "@/lib/api";
import { namaTipe, rupiah, tambahHari, tanggal } from "@/lib/format";
import { idTransaksi, muatSnap } from "@/lib/midtrans";
import { tutupModal } from "@/lib/modal";
import { useKirim } from "@/lib/useKirim";
import Modal from "@/components/Modal";
import { AlertGalat } from "@/components/ui/Galat";

// Tarif dan batas hari datang dari aksi.tarif_per_hari dan aksi.maks_perpanjang_hari; tanpa keduanya form disembunyikan.
export const bisaPerpanjang = (d) =>
  !!d.aksi?.bisa_perpanjang && d.aksi.tarif_per_hari != null && d.aksi.maks_perpanjang_hari != null;

const PESAN = {
  SOPIR_TIDAK_TERSEDIA: "Sopir tidak tersedia pada tanggal itu. Coba kurangi jumlah hari atau hubungi admin.",
  PEMBAYARAN_GAGAL: "Tagihan pembayaran gagal dibuat. Silakan coba lagi.",
  PERPANJANGAN_MENUNGGU: "Masih ada perpanjangan yang menunggu pembayaran. Selesaikan pembayarannya dulu.",
  STATUS_TIDAK_VALID: "Perpanjangan tidak bisa dilakukan untuk pesanan ini saat ini.",
};

// Membuat tagihan perpanjangan (tambah > 0) atau meminta token baru (tambah kosong), lalu membuka Snap.
// onSelesai(teks) dipanggil setelah popup Snap selesai atau ditutup, dan harus memuat ulang detail pesanan.
function useBayarPerpanjangan(id, onSelesai) {
  const { sibuk, galat, kirim } = useKirim();
  const bayar = (tambah) =>
    kirim(async () => {
      let res;
      try {
        res = tambah
          ? await api.post(`/pemesanan/${id}/perpanjang`, { json: { tambah_hari: tambah } })
          : await api.post(`/pemesanan/${id}/perpanjang/pembayaran`);
      } catch (err) {
        if (PESAN[err.code]) err.message = PESAN[err.code];
        if (err.status === 409) onSelesai(); // status pesanan berubah, muat ulang
        throw err;
      }
      const token = res.data.midtrans.snap_token;
      tutupModal();
      if (String(token).startsWith("snap-palsu-")) {
        onSelesai("Tagihan perpanjangan dibuat. Gateway pembayaran sedang mode uji, jendela Midtrans tidak dibuka.");
        return;
      }
      const snap = await muatSnap();
      // Sinkron sekali dengan transaction_id dari Snap (wajib untuk DANA), lalu muat ulang detail.
      // Galat sinkron (mis. 429) diabaikan: webhook dan muat ulang berikutnya tetap berjalan.
      const selesai = (teks, hasil) => {
        const tid = idTransaksi(hasil?.transaction_id);
        api
          .post(`/pemesanan/${id}/sinkron-pembayaran`, tid ? { json: { transaction_id: tid } } : undefined)
          .catch(() => {})
          .finally(() => {
            onSelesai(teks);
            setTimeout(() => onSelesai(), 3000); // webhook Midtrans bisa tiba sedikit terlambat
          });
      };
      snap.pay(token, {
        onSuccess: (r) =>
          selesai("Pembayaran perpanjangan diterima. Tanggal kembali diperbarui setelah dikonfirmasi.", r),
        onPending: (r) => selesai("Menunggu konfirmasi pembayaran perpanjangan dari Midtrans.", r),
        onError: () => onSelesai("Pembayaran perpanjangan gagal diproses. Silakan coba lagi."),
        onClose: () => onSelesai("Jendela pembayaran ditutup. Perpanjangan masih menunggu pembayaran."),
      });
    });
  return { sibuk, galat, bayar };
}

const jenisSewa = (d) =>
  d.jenis_sewa === "dengan_sopir" ? "Dengan sopir" : `Lepas kunci${d.transmisi ? ` (${d.transmisi})` : ""}`;

// Blok "menunggu pembayaran" dengan tombol lanjutkan.
export function PerpanjanganMenunggu({ d, onSelesai }) {
  const m = d.perpanjangan.menunggu;
  const tarif = d.aksi?.tarif_per_hari;
  const { sibuk, galat, bayar } = useBayarPerpanjangan(d.id, onSelesai);
  return (
    <div className="blok-tagihan" role="status">
      <b>
        Perpanjangan menunggu pembayaran ({m.tambah_hari} hari, {rupiah(m.jumlah)})
      </b>
      <dl className="data-baris">
        <dt>Tambah</dt>
        <dd>{m.tambah_hari} hari</dd>
        {tarif != null && (
          <>
            <dt>Tarif per hari</dt>
            <dd>{rupiah(tarif)}</dd>
          </>
        )}
        <dt>
          <b>Harus dibayar</b>
        </dt>
        <dd>
          <b>{rupiah(m.jumlah)}</b>
        </dd>
      </dl>
      <AlertGalat galat={galat} />
      <div className="baris">
        <button className="btn sm" type="button" disabled={sibuk} onClick={() => bayar()}>
          {sibuk ? "Membuka pembayaran..." : "Lanjutkan pembayaran"}
        </button>
      </div>
    </div>
  );
}

// Pop-up form perpanjang: hanya jumlah hari tambahan (alamat #perpanjang). Rincian dihitung dari tarif back-end.
export function ModalPerpanjang({ d, onSelesai }) {
  const [hari, setHari] = useState(1);
  const { sibuk, galat, bayar } = useBayarPerpanjangan(d.id, onSelesai);
  const { tarif_per_hari: tarif, maks_perpanjang_hari: maks } = d.aksi;
  const n = Math.min(hari, maks);
  const biaya = tarif * n;
  return (
    <Modal id="perpanjang" label="Perpanjang sewa">
      <h3>Perpanjang sewa</h3>
      <AlertGalat galat={galat} />
      <div className="field">
        <label htmlFor="tambah-hari">Tambah hari</label>
        <select id="tambah-hari" value={n} onChange={(e) => setHari(Number(e.target.value))}>
          {Array.from({ length: maks }, (_, i) => (
            <option key={i + 1} value={i + 1}>
              {i + 1} hari
            </option>
          ))}
        </select>
      </div>
      <dl className="data-baris">
        <dt>Mobil</dt>
        <dd>
          {namaTipe(d.tipe)} · {jenisSewa(d)}
        </dd>
        <dt>Tanggal kembali</dt>
        <dd>
          {tanggal(d.tgl_kembali, true)} menjadi {tanggal(tambahHari(n, d.tgl_kembali), true)}
        </dd>
        <dt>Tambah</dt>
        <dd>{n} hari</dd>
        <dt>Tarif per hari</dt>
        <dd>{rupiah(tarif)}</dd>
        <dt>Biaya perpanjangan</dt>
        <dd>
          {rupiah(tarif)} × {n} hari = {rupiah(biaya)}
        </dd>
        <dt>Durasi sewa</dt>
        <dd>
          {d.durasi} hari menjadi {d.durasi + n} hari
        </dd>
        <dt>Total pesanan</dt>
        <dd>
          {rupiah(d.total_biaya)} + {rupiah(biaya)} = {rupiah(d.total_biaya + biaya)}
        </dd>
        <dt>
          <b>Dibayar sekarang</b>
        </dt>
        <dd>
          <b>{rupiah(biaya)}</b>
        </dd>
      </dl>
      <div className="baris">
        <a className="btn garis sm" href="#">
          Kembali
        </a>
        <button className="btn sm" type="button" disabled={sibuk} onClick={() => bayar(n)}>
          {sibuk ? "Membuka pembayaran..." : "Bayar perpanjangan"}
        </button>
      </div>
    </Modal>
  );
}
