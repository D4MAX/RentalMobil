"use client";

import Link from "next/link";
import { useEffect, useEffectEvent, useRef, useState } from "react";
import { useParams, useSearchParams } from "next/navigation";
import { api } from "@/lib/api";
import { barisSewa, namaTipe, rupiah, tanggal } from "@/lib/format";
import { idTransaksi } from "@/lib/midtrans";
import { tutupModal } from "@/lib/modal";
import { METODE, rentang, STATUS_BAYAR, WAJIB_REKENING } from "@/lib/status";
import { useKirim } from "@/lib/useKirim";
import { useMuat } from "@/lib/useMuat";
import Badge from "@/components/Badge";
import Bintang from "@/components/ui/Bintang";
import Rangka from "@/components/ui/Rangka";
import Modal from "@/components/Modal";
import Plat from "@/components/Plat";
import Tahapan from "@/components/Tahapan";
import { bisaPerpanjang, ModalPerpanjang, PerpanjanganMenunggu } from "@/components/pesanan/Perpanjang";
import FormNilai from "@/components/riwayat/FormNilai";
import { AlertGalat, GalatKolom } from "@/components/ui/Galat";

const WA = "https://wa.me/6281234567890";

// Detail pesanan pelanggan: GET /pemesanan/{id}, batalkan, ajukan pembatalan, beri penilaian.
export default function DetailPesanan() {
  const { id } = useParams();
  const q = useSearchParams();
  const {
    data: d,
    galat,
    awal,
    muatUlang,
    ganti,
  } = useMuat(async () => (await api.get(`/pemesanan/${encodeURIComponent(id)}`)).data, [id]);
  const [pesanOk, setPesanOk] = useState("");

  // Cadangan webhook: POST /pemesanan/{id}/sinkron-pembayaran menanyakan Midtrans lewat BE dan menjawab bentuk detail.
  // Hanya untuk pesanan menunggu pembayaran dengan pembayaran sewa yang belum final.
  // ?bayar=proses|tutup dari callback Snap, atau query pengalihan Midtrans (order_id, status_code, transaction_status,
  // transaction_id). Dibaca sekali lalu dihapus dari URL, supaya refresh/kembali tidak memicu sinkron berulang.
  const [dariUrl] = useState(() => ({
    dariBayar: q.get("bayar") === "proses" || q.has("transaction_status"),
    kembaliSnap: q.has("bayar") || q.has("transaction_status"),
    gagal: ["deny", "cancel", "expire", "failure"].includes(q.get("transaction_status")),
    // transaction_id (wajib untuk DANA) dikirim sekali pada sinkron pertama; BE menyimpannya untuk sinkron berikutnya
    tid: idTransaksi(q.get("tid") || q.get("transaction_id")),
  }));
  const { dariBayar, kembaliSnap, tid } = dariUrl;
  useEffect(() => {
    if (window.location.search) window.history.replaceState(null, "", window.location.pathname);
  }, []);
  const tidTerkirim = useRef(null);
  const [cek, setCek] = useState({ sibuk: false, pesan: null, habis: false });
  const belumFinal = (x) => x?.status === "menunggu_pembayaran" && x.pembayaran?.status === "menunggu";
  // Pembayaran perpanjangan yang belum final juga disinkronkan (pengalihan Midtrans sesudah bayar perpanjangan)
  const perluSinkron = (x) => belumFinal(x) || !!x?.perpanjangan?.menunggu;

  /** Satu kali sinkron; true bila status masih menunggu (boleh dicoba lagi). */
  async function sinkron() {
    if (!perluSinkron(d)) return false;
    setCek((c) => ({ ...c, sibuk: true, pesan: null }));
    try {
      const kirimTid = tid && tidTerkirim.current !== tid;
      const r = await api.post(
        `/pemesanan/${encodeURIComponent(id)}/sinkron-pembayaran`,
        kirimTid ? { json: { transaction_id: tid } } : undefined,
      );
      if (kirimTid) tidTerkirim.current = tid;
      ganti(r.data);
      if (belumFinal(d) && r.data.status === "dikonfirmasi")
        setPesanOk("Pembayaran diterima. Pesanan Anda sudah dikonfirmasi.");
      else if (d.perpanjangan?.menunggu && !r.data.perpanjangan?.menunggu)
        setPesanOk("Pembayaran perpanjangan diterima. Tanggal kembali sudah diperbarui.");
      const pesan =
        r.meta?.midtrans_terjangkau === false
          ? { jenis: "info", teks: "Belum bisa memeriksa ke Midtrans, coba lagi sebentar." }
          : null;
      setCek((c) => ({ ...c, sibuk: false, pesan }));
      return perluSinkron(r.data);
    } catch (err) {
      const pesan =
        err.status === 429
          ? {
              jenis: "peringatan",
              teks: "Status sudah terlalu sering diperiksa. Tunggu sekitar satu menit lalu coba lagi.",
            }
          : { jenis: "galat", teks: err.message };
      setCek((c) => ({ ...c, sibuk: false, pesan }));
      return false; // galat (termasuk 429) menghentikan pengulangan otomatis
    }
  }

  // Saat halaman dibuka: periksa sekali. Kembali dari Snap (?bayar=proses|tutup): sampai 5 kali, jeda 3 detik,
  // berhenti bila status berubah atau galat. Cleanup (halaman dilepas atau disembunyikan Next.js) menghentikan timer.
  const cekOtomatis = useEffectEvent(sinkron);
  const adaData = !!d;
  useEffect(() => {
    if (!adaData) return;
    let batal = false;
    let t;
    let sisa = kembaliSnap ? 5 : 1;
    const putar = async () => {
      sisa -= 1;
      const lanjut = await cekOtomatis();
      if (batal) return;
      if (lanjut && sisa > 0) t = setTimeout(putar, 3000);
      else setCek((c) => ({ ...c, habis: lanjut }));
    };
    putar();
    return () => {
      batal = true;
      clearTimeout(t);
    };
  }, [adaData, kembaliSnap, id]);

  if (awal) return <Rangka label="Memuat pesanan" baris={5} polos />;
  if (galat) {
    return (
      <div className="kotak kosong">
        <div className="alert galat" role="alert">
          {galat.status === 404 ? "Pesanan tidak ditemukan." : galat.message}
        </div>
        <Link className="btn" href="/user/riwayat">
          Ke Riwayat Pemesanan
        </Link>
      </div>
    );
  }

  const ds = d.jenis_sewa === "dengan_sopir";
  const p = d.pembayaran;
  const selesaiMuat = (teks) => {
    tutupModal();
    setPesanOk(teks);
    muatUlang();
  };
  // Dari popup Snap atau galat perpanjangan: pesan hanya diganti bila ada teks baru.
  const selesaiPerpanjang = (teks) => {
    tutupModal();
    if (teks) setPesanOk(teks);
    muatUlang();
  };

  return (
    <>
      {dariBayar && perluSinkron(d) && (
        <div className={`alert ${dariUrl.gagal ? "galat" : "info"}`} role="status">
          {dariUrl.gagal
            ? "Pembayaran gagal atau dibatalkan di Midtrans. Silakan bayar ulang sebelum batas waktu."
            : cek.habis
              ? "Pembayaran belum selesai. Bila memilih virtual account, QRIS, atau gerai, selesaikan sesuai petunjuk " +
                "Midtrans sebelum batas waktu, lalu tekan Cek status pembayaran."
              : "Menunggu konfirmasi pembayaran dari Midtrans. Status diperiksa otomatis."}
        </div>
      )}
      {dariBayar &&
        !perluSinkron(d) &&
        !pesanOk &&
        (d.status === "dibatalkan" || ["gagal", "kedaluwarsa"].includes(p?.status) ? (
          <div className="alert galat" role="alert">
            Pembayaran tidak berhasil.{d.status === "dibatalkan" ? " Pesanan dibatalkan." : ""}
          </div>
        ) : (
          <div className="alert sukses" role="status">
            Pembayaran diterima.
          </div>
        ))}
      {pesanOk && (
        <div className="alert sukses" role="status">
          {pesanOk}
        </div>
      )}
      <div className="kepala-detail">
        <div>
          <h1>Pesanan {d.nomor}</h1>
          <span className="abu">
            {namaTipe(d.tipe)} · {ds ? "Dengan sopir" : "Lepas kunci"}
          </span>
        </div>
        <Badge status={d.status} label={d.label_status_tampilan} peringatan={d.tagihan_tambahan_belum_lunas} />
      </div>
      <div className="kotak">
        <Tindakan d={d} onSelesai={selesaiPerpanjang} />
      </div>
      {d.review && (
        <div className="kotak nilai-sudah" style={{ marginTop: "20px" }}>
          <h3>Ulasan Anda</h3>
          <Bintang n={d.review.rating} />
          {d.review.komentar && <p className="ulasan-teks">{d.review.komentar}</p>}
          <p className="kecil abu">{tanggal(d.review.tgl_review, true)}</p>
        </div>
      )}
      <div className="grid grid-2" style={{ marginTop: "20px" }}>
        <div className="grid" style={{ alignContent: "start" }}>
          <div className="kotak">
            <h3>Tahapan</h3>
            <Tahapan status={d.status} />
          </div>
          <div className="kotak">
            <h3>Data Pesanan</h3>
            <dl className="data-baris">
              <dt>Tipe</dt>
              <dd>
                {namaTipe(d.tipe)}
                {d.transmisi ? ` (${d.transmisi})` : ""}
              </dd>
              <dt>Jenis sewa</dt>
              <dd>{ds ? "Dengan sopir" : "Lepas kunci"}</dd>
              <dt>Tanggal</dt>
              <dd>{rentang(d.tgl_mulai, d.tgl_kembali)}</dd>
              <dt>{ds ? "Jam jemput" : "Jam serah terima"}</dt>
              <dd>
                {String(d.jam_serah || "")
                  .slice(0, 5)
                  .replace(":", ".")}
              </dd>
              <dt>Durasi</dt>
              <dd>{d.durasi} hari</dd>
              {d.perpanjangan?.jumlah_hari > 0 && (
                <>
                  <dt>Perpanjangan</dt>
                  <dd>
                    +{d.perpanjangan.jumlah_hari} hari ({rupiah(d.perpanjangan.biaya)})
                  </dd>
                </>
              )}
              <dt>Kembali paling lambat</dt>
              <dd>{tanggal(d.tgl_kembali, true)}, 23.59</dd>
              {!ds && (
                <>
                  <dt>Cara terima unit</dt>
                  <dd>{d.metode_ambil === "diantar" ? "Diantar" : "Ambil di kantor"}</dd>
                </>
              )}
              {d.lokasi_jemput && (
                <>
                  <dt>{ds ? "Lokasi jemput" : "Alamat pengantaran"}</dt>
                  <dd>{d.lokasi_jemput}</dd>
                </>
              )}
              {d.tujuan && (
                <>
                  <dt>Tujuan perjalanan</dt>
                  <dd className="teks-tujuan">{d.tujuan}</dd>
                </>
              )}
              {d.plat_nomor && (
                <>
                  <dt>Plat nomor</dt>
                  <dd>
                    <Plat>{d.plat_nomor}</Plat>
                  </dd>
                </>
              )}
            </dl>
          </div>
          <div className="kotak">
            <h3>Pembayaran</h3>
            <dl className="data-baris">
              <dt>Metode</dt>
              <dd>{p?.metode ? METODE[p.metode] || p.metode : "Belum dipilih"}</dd>
              <dt>Status</dt>
              <dd>{p ? STATUS_BAYAR[p.status] || p.status : "Belum ada"}</dd>
              {p?.kode_pembayaran && (
                <>
                  <dt>Nomor order</dt>
                  <dd>{p.kode_pembayaran}</dd>
                </>
              )}
            </dl>
            {belumFinal(d) && (
              <>
                <p className="kecil abu">
                  Memilih virtual account, QRIS, atau gerai? Selesaikan pembayaran sesuai petunjuk dari Midtrans sebelum
                  batas waktu 1 jam. Status berubah setelah pembayaran diterima.
                </p>
                {cek.pesan && (
                  <div className={`alert ${cek.pesan.jenis}`} role="status">
                    {cek.pesan.teks}
                  </div>
                )}
                <button className="btn garis sm" type="button" onClick={sinkron} disabled={cek.sibuk}>
                  {cek.sibuk ? "Memeriksa pembayaran..." : "Cek status pembayaran"}
                </button>
              </>
            )}
          </div>
        </div>
        <div className="grid" style={{ alignContent: "start" }}>
          <div className="kotak">
            <h3>Rincian Biaya</h3>
            <table className="tabel">
              <thead>
                <tr>
                  <th>Uraian</th>
                  <th className="angka">Jumlah</th>
                </tr>
              </thead>
              <tbody>
                {barisSewa(d).map(([u, n]) => (
                  <tr key={u}>
                    <td>{u}</td>
                    <td className="angka">{rupiah(n)}</td>
                  </tr>
                ))}
                <tr className="total">
                  <td>Total sewa</td>
                  <td className="angka">{rupiah(d.total_biaya)}</td>
                </tr>
              </tbody>
            </table>
            {d.tagihan_tambahan && (
              <p className="tebal" style={{ marginTop: "12px" }}>
                Tagihan tambahan: {rupiah(d.tagihan_tambahan.jumlah)} (
                {d.tagihan_tambahan.status === "lunas" ? "lunas" : "belum lunas"})
              </p>
            )}
          </div>
        </div>
      </div>

      {bisaPerpanjang(d) && <ModalPerpanjang d={d} onSelesai={selesaiPerpanjang} />}
      <ModalBatal id={id} onSelesai={() => selesaiMuat("Pesanan dibatalkan.")} />
      <ModalAjukan
        id={id}
        wajibRekening={!!p && WAJIB_REKENING.includes(p.metode)}
        onSelesai={() => selesaiMuat("Pengajuan pembatalan terkirim.")}
      />
      <Modal id="beri-nilai" label="Beri penilaian">
        <h3>Beri penilaian</h3>
        <p className="abu kecil">Penilaian hanya dapat diberikan sekali.</p>
        <FormNilai
          idPesanan={id}
          judul=""
          onTerkirim={() => selesaiMuat("Terima kasih, penilaian Anda sudah dikirim.")}
          onTagihan={muatUlang}
        >
          <div className="baris">
            <a className="btn garis sm" href="#">
              Batal
            </a>
            <button className="btn sm" type="submit">
              Kirim
            </button>
          </div>
        </FormNilai>
      </Modal>
    </>
  );
}

function Tindakan({ d, onSelesai }) {
  const a = d.aksi || {};
  const tombol = [];
  const info = [];
  if (d.status === "menunggu_pembayaran") {
    if (a.bisa_bayar)
      tombol.push(
        <Link key="bayar" className="btn" href={`/user/pesanan/${d.id}/bayar`}>
          Bayar sekarang
        </Link>,
      );
    else
      info.push(
        <div key="lewat" className="alert peringatan">
          Batas pembayaran 1 jam sudah lewat. Pesanan akan dibatalkan otomatis.
        </div>,
      );
    if (a.bisa_batalkan)
      tombol.push(
        <a key="batal" className="btn bahaya" href="#batal-langsung">
          Batalkan pesanan
        </a>,
      );
  }
  if (a.bisa_ajukan_pembatalan) {
    info.push(
      <p key="h1" className="abu">
        Pembatalan hanya dapat diajukan sampai H-1. Plat nomor tampil setelah status Berjalan.
      </p>,
    );
    tombol.push(
      <a key="ajukan" className="btn garis" href="#ajukan-batal">
        Ajukan pembatalan
      </a>,
    );
  }
  if (d.status === "pengajuan_pembatalan")
    info.push(
      <div key="periksa" className="alert info">
        Pengajuan pembatalan sedang diperiksa admin. Kabar selanjutnya dikirim lewat email atau WhatsApp.
      </div>,
    );
  if (d.status === "dibatalkan" && d.pembayaran?.status === "dikembalikan")
    info.push(
      <div key="refund" className="alert info">
        Dana pembayaran sudah dikembalikan.
      </div>,
    );
  if (d.tagihan_tambahan_belum_lunas && d.tagihan_tambahan)
    info.push(
      <div key="tagihan" className="blok-tagihan" role="alert">
        <b>Tagihan tambahan belum lunas: {rupiah(d.tagihan_tambahan.jumlah)}</b>
        {d.tagihan_tambahan.catatan && <span>{d.tagihan_tambahan.catatan}</span>}
        <span>Hubungi admin untuk pembayaran.</span>
      </div>,
    );
  if (a.bisa_review)
    tombol.push(
      <a key="nilai" className="btn" href="#beri-nilai">
        Beri penilaian
      </a>,
    );
  else if (a.alasan_review)
    tombol.push(
      <span key="nilai" className="nilai-terkunci">
        <button type="button" className="btn" disabled aria-describedby="alasan-review">
          Beri penilaian
        </button>
        <small id="alasan-review" className="abu">
          {a.alasan_review}
        </small>
      </span>,
    );
  if (a.bisa_unduh_nota)
    tombol.push(
      <Link key="nota" className={tombol.length ? "btn garis" : "btn"} href={`/user/pesanan/${d.id}/nota`}>
        Lihat nota
      </Link>,
    );
  if (bisaPerpanjang(d))
    tombol.push(
      <a key="panjang" className="btn garis" href="#perpanjang">
        Perpanjang sewa
      </a>,
    );
  if (d.status === "berjalan" && d.perpanjangan?.menunggu)
    info.push(<PerpanjanganMenunggu key="menunggu" d={d} onSelesai={onSelesai} />);
  if (a.bisa_pesan_lagi)
    tombol.push(
      <Link key="lagi" className="btn garis" href="/katalog">
        Pesan lagi
      </Link>,
    );
  tombol.push(
    <a key="wa" className="btn garis" href={WA} target="_blank" rel="noopener">
      Hubungi admin
    </a>,
  );
  return (
    <>
      <h3>Tindakan</h3>
      {info}
      <div className="aksi-detail">{tombol}</div>
    </>
  );
}

function ModalBatal({ id, onSelesai }) {
  const { sibuk, galat, kirim } = useKirim();
  return (
    <Modal id="batal-langsung" label="Batalkan pesanan?">
      <h3>Batalkan pesanan?</h3>
      <p>Pesanan yang belum dibayar akan dibatalkan dan unit dilepas.</p>
      <AlertGalat galat={galat} />
      <div className="baris">
        <a className="btn garis sm" href="#">
          Kembali
        </a>
        <button
          className="btn bahaya sm"
          type="button"
          disabled={sibuk}
          onClick={() =>
            kirim(async () => {
              await api.post(`/pemesanan/${id}/batalkan`);
              onSelesai();
            })
          }
        >
          {sibuk ? "Membatalkan..." : "Ya, batalkan"}
        </button>
      </div>
    </Modal>
  );
}

function ModalAjukan({ id, wajibRekening, onSelesai }) {
  const { sibuk, galat, kirim } = useKirim();
  async function onSubmit(e) {
    e.preventDefault();
    const form = e.currentTarget;
    const body = {};
    for (const [k, v] of new FormData(form)) if (String(v).trim()) body[k] = String(v).trim();
    await kirim(async () => {
      try {
        await api.post(`/pemesanan/${id}/ajukan-pembatalan`, { json: body });
      } catch (err) {
        if (err.code === "LEWAT_BATAS_H1")
          err.message = "Pembatalan hanya bisa diajukan paling lambat H-1 sebelum tanggal mulai.";
        throw err;
      }
      form.reset();
      onSelesai();
    });
  }
  return (
    <Modal id="ajukan-batal" label="Ajukan pembatalan">
      <h3>Ajukan pembatalan</h3>
      <p className="abu kecil">
        Admin akan memeriksa pengajuan Anda. Tanggal sewa tetap tertahan sampai pengajuan diputuskan.
      </p>
      <form onSubmit={onSubmit}>
        <AlertGalat galat={galat} />
        <div className="field">
          <label htmlFor="alasan">Alasan pembatalan</label>
          <textarea id="alasan" name="alasan" maxLength={255} required />
          <GalatKolom galat={galat} nama="alasan" />
        </div>
        {wajibRekening && (
          <>
            <p className="kecil abu">
              Pembayaran lewat virtual account atau gerai dikembalikan dengan transfer. Isi rekening tujuan refund:
            </p>
            <div className="field">
              <label htmlFor="bank">Nama bank</label>
              <input id="bank" name="bank" type="text" maxLength={50} required />
              <GalatKolom galat={galat} nama="bank" />
            </div>
            <div className="field">
              <label htmlFor="no-rek">Nomor rekening</label>
              <input id="no-rek" name="no_rekening" type="text" inputMode="numeric" maxLength={50} required />
              <GalatKolom galat={galat} nama="no_rekening" />
            </div>
            <div className="field">
              <label htmlFor="nama-rek">Nama pemilik rekening</label>
              <input id="nama-rek" name="nama_rekening" type="text" maxLength={100} required />
              <GalatKolom galat={galat} nama="nama_rekening" />
            </div>
          </>
        )}
        <div className="baris">
          <a className="btn garis sm" href="#">
            Kembali
          </a>
          <button className="btn bahaya sm" type="submit" disabled={sibuk}>
            {sibuk ? "Mengirim..." : "Ajukan"}
          </button>
        </div>
      </form>
    </Modal>
  );
}
