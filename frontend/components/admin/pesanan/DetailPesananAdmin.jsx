"use client";

import Link from "next/link";
import { useState } from "react";
import { useParams, useSearchParams } from "next/navigation";
import { api } from "@/lib/api";
import { barisSewa, namaTipe, rupiah, tanggal, tanggalJam } from "@/lib/format";
import { BAGIAN, BBM, DOMISILI, JAMINAN, METODE_ADMIN, SEGARKAN_TIAP, TAMBAHAN, waLink } from "@/lib/labelAdmin";
import { tutupModal } from "@/lib/modal";
import { STATUS_BAYAR } from "@/lib/status";
import { useKirim } from "@/lib/useKirim";
import { useMuat } from "@/lib/useMuat";
import Badge from "@/components/Badge";
import Modal from "@/components/Modal";
import Plat from "@/components/Plat";
import Tahapan from "@/components/Tahapan";
import Rangka from "@/components/ui/Rangka";
import { AlertGalat, GalatKolom, tandai } from "@/components/ui/Galat";

const JENIS_BAYAR = { sewa: "Sewa", tambahan: "Tagihan tambahan", perpanjangan: "Perpanjangan" };
const WARNA_BAYAR = { menunggu: "menunggu", lunas: "selesai", gagal: "dibatalkan", kedaluwarsa: "dibatalkan" };
const STATUS_PERPANJANGAN = { menunggu: "menunggu pembayaran", lunas: "lunas", gagal: "gagal" };

const PESAN_OK = {
  serah: "Unit sudah diserahkan. Pesanan sekarang Berjalan.",
  selesai: "Pengembalian tersimpan. Pesanan sudah Selesai.",
  setujui: "Pengajuan pembatalan disetujui.",
  tolak: "Pengajuan pembatalan ditolak, pesanan kembali dikonfirmasi.",
  refund: "Refund ditandai selesai.",
  lunas: "Tagihan tambahan ditandai lunas.",
  jaminan: "Jaminan sudah dikembalikan.",
  catatan: "Catatan tersimpan.",
};

// Detail pesanan di panel admin: GET /admin/pemesanan/{id} beserta semua tindakan admin.
// Admin tidak bisa membatalkan pesanan; hanya menyetujui atau menolak pengajuan pelanggan.
export default function DetailPesananAdmin() {
  const { id } = useParams();
  const q = useSearchParams();
  const {
    data: d,
    galat,
    awal,
    muatUlang,
    ganti,
  } = useMuat(async () => (await api.get(`/admin/pemesanan/${encodeURIComponent(id)}`)).data, [id], {
    tiap: SEGARKAN_TIAP,
  });
  // Next.js menyimpan halaman yang pernah dibuka (state ikut tersimpan), jadi pesan dicatat bersama alamatnya.
  const alamat = q.toString();
  const [pesanAksi, setPesanAksi] = useState(null);
  const pesan =
    pesanAksi?.alamat === alamat
      ? pesanAksi
      : PESAN_OK[q.get("ok")]
        ? { teks: PESAN_OK[q.get("ok")], jenis: "sukses" }
        : null;
  const setPesan = (x) => setPesanAksi(x && { ...x, alamat });
  const aksi = useKirim();

  async function jalankan(path, body, ok) {
    await aksi.kirim(async () => {
      try {
        await api.post(`/admin/pemesanan/${id}/${path}`, { json: body || {} });
        setPesan({ teks: PESAN_OK[ok], jenis: "sukses" });
        muatUlang();
      } finally {
        tutupModal();
      }
    });
  }

  // PATCH /admin/review/{id}: tampilkan atau sembunyikan ulasan dari katalog.
  async function aturUlasan(tampil) {
    await aksi.kirim(async () => {
      await api.patch(`/admin/review/${d.review.id}`, { json: { tampil_di_katalog: tampil } });
      setPesan({
        teks: tampil ? "Ulasan ditampilkan lagi di katalog." : "Ulasan disembunyikan dari katalog.",
        jenis: "sukses",
      });
      muatUlang();
    });
  }

  if (awal) return <Rangka label="Memuat pesanan" baris={5} />;
  if (galat)
    return (
      <section className="kartu">
        <div className="alert galat" role="alert">
          {galat.status === 404 ? "Pesanan tidak ditemukan." : galat.message}
        </div>
      </section>
    );

  const ds = d.jenis_sewa === "dengan_sopir";
  const pg = d.pengembalian;
  const stt = d.serah_terima;
  return (
    <>
      {pesan?.teks && (
        <div className={`alert ${pesan.jenis}`} role="status">
          {pesan.teks}
        </div>
      )}
      <AlertGalat galat={aksi.galat} />
      <div className="kepala-halaman">
        <div>
          <h1>{d.nomor}</h1>
          <span className="abu">
            Dipesan {tanggal(d.tgl_pesan, true)} · {namaTipe(d.tipe)} · {ds ? "Dengan sopir" : "Lepas kunci"}
          </span>
        </div>
        <Badge status={d.status} label={d.label_status_tampilan} peringatan={d.tagihan_tambahan_belum_lunas} />
      </div>
      <section className="kartu">
        <Tindakan d={d} sibuk={aksi.sibuk} jalankan={jalankan} />
      </section>
      <section className="kartu">
        <h2>Tahapan</h2>
        <Tahapan status={d.status} />
      </section>
      <div className="grid grid-2 mulai">
        <div>
          <section className="kartu">
            <h2>Data Pesanan</h2>
            <Dl
              baris={[
                ["Tipe", namaTipe(d.tipe)],
                ["Transmisi", d.transmisi ? d.transmisi.replace(/^./, (c) => c.toUpperCase()) : "-"],
                ["Jenis sewa", ds ? "Dengan sopir" : "Lepas kunci"],
                ds && [
                  "Tujuan perjalanan",
                  <b key="t" className="teks-tujuan">
                    {d.tujuan || "-"}
                  </b>,
                ],
                [
                  "Plat nomor",
                  d.plat_nomor ? <Plat>{d.plat_nomor}</Plat> : "Belum ditetapkan (diisi saat Serahkan unit)",
                ],
                ["Tanggal", `${tanggal(d.tgl_mulai, true)} sampai ${tanggal(d.tgl_kembali, true)}`],
                [
                  ds ? "Jam jemput" : "Jam serah terima",
                  String(d.jam_serah || "")
                    .slice(0, 5)
                    .replace(":", "."),
                ],
                ["Durasi", `${d.durasi} hari`],
                d.perpanjangan && [
                  "Perpanjangan",
                  d.perpanjangan.jumlah_hari > 0
                    ? `+${d.perpanjangan.jumlah_hari} hari (${rupiah(d.perpanjangan.biaya)}), ${STATUS_PERPANJANGAN[d.perpanjangan.status] || d.perpanjangan.status}`
                    : STATUS_PERPANJANGAN[d.perpanjangan.status] || d.perpanjangan.status,
                ],
                ["Kembali paling lambat", `${tanggal(d.tgl_kembali, true)}, 23.59`],
                !ds && ["Cara terima unit", d.metode_ambil === "diantar" ? "Diantar" : "Ambil di kantor"],
                d.lokasi_jemput && [ds ? "Lokasi jemput" : "Alamat antar", d.lokasi_jemput],
                d.catatan && ["Catatan pelanggan", d.catatan],
              ]}
            />
          </section>
          <section className="kartu">
            <h2>Pembayaran</h2>
            {d.riwayat_pembayaran?.length ? (
              <ul className="daftar-bayar">
                {d.riwayat_pembayaran.map((b, i) => (
                  <Transaksi key={i} b={b} pg={d.pengembalian} />
                ))}
              </ul>
            ) : (
              <p className="abu">Belum ada pembayaran.</p>
            )}
          </section>
          {stt && (
            <section className="kartu">
              <h2>Serah Terima</h2>
              <Dl
                baris={[
                  ["Waktu", tanggalJam(stt.tgl_serah)],
                  ["Plat", <Plat key="p">{stt.plat_nomor}</Plat>],
                  stt.odometer_awal != null && [
                    "Odometer awal",
                    `${Number(stt.odometer_awal).toLocaleString("id-ID")} km`,
                  ],
                  stt.bbm_awal && ["BBM awal", BBM[stt.bbm_awal] || stt.bbm_awal],
                  stt.catatan_kondisi && ["Kondisi awal", stt.catatan_kondisi],
                  ["Diserahkan oleh", stt.admin || "-"],
                ]}
              />
            </section>
          )}
          {d.jaminan && (
            <section className="kartu">
              <h2>Jaminan</h2>
              <p className="kecil abu">
                Status: {d.jaminan.status === "dikembalikan" ? "sudah dikembalikan" : "ditahan"}
              </p>
              <ul className="daftar-tanda">
                {d.jaminan.daftar.map((j, i) => (
                  <li key={i}>
                    {JAMINAN[j.jenis] || j.jenis}
                    {j.dikembalikan ? " (dikembalikan)" : ""}
                  </li>
                ))}
              </ul>
            </section>
          )}
          {pg && (
            <section className="kartu">
              <h2>Hasil Pemeriksaan</h2>
              <Dl
                baris={[
                  [
                    "Dikembalikan",
                    `${tanggal(pg.tgl_kembali, true)}, ${String(pg.jam_kembali || "")
                      .slice(0, 5)
                      .replace(":", ".")}`,
                  ],
                  pg.odometer_akhir != null && [
                    "Odometer akhir",
                    `${Number(pg.odometer_akhir).toLocaleString("id-ID")} km`,
                  ],
                  pg.bbm_akhir && ["BBM akhir", BBM[pg.bbm_akhir] || pg.bbm_akhir],
                  pg.kebersihan && ["Kebersihan", String(pg.kebersihan).replace(/_/g, " ")],
                  pg.catatan_admin && ["Catatan", pg.catatan_admin],
                ]}
              />
            </section>
          )}
          {d.review && (
            <section className="kartu">
              <h2>Ulasan Pelanggan</h2>
              <p>
                <b>{"★".repeat(d.review.rating)}</b> {d.review.komentar}
              </p>
              <p className="kecil abu">
                {tanggal(d.review.tgl_review, true)} ·{" "}
                {d.review.tampil_di_katalog === false ? "disembunyikan dari katalog" : "tampil di katalog"}
              </p>
              <button
                type="button"
                className="btn garis sm"
                disabled={aksi.sibuk}
                onClick={() => aturUlasan(d.review.tampil_di_katalog === false)}
              >
                {d.review.tampil_di_katalog === false ? "Tampilkan di katalog" : "Sembunyikan dari katalog"}
              </button>
            </section>
          )}
          <section className="kartu">
            <h2>Riwayat Aktivitas</h2>
            {d.log_aktivitas?.length ? (
              <ol className="timeline">
                {d.log_aktivitas.map((l, i) => (
                  <li key={i}>
                    {l.aksi} <span className="abu">oleh {l.oleh}</span>
                    <time>{tanggalJam(l.waktu)}</time>
                  </li>
                ))}
              </ol>
            ) : (
              <p className="abu">Belum ada aktivitas.</p>
            )}
          </section>
        </div>
        <div>
          <section className="kartu">
            <h2>Data Pelanggan</h2>
            <Dl
              baris={[
                ["Nama", d.pelanggan.nama],
                ["WhatsApp", d.pelanggan.no_hp || "-"],
                ["Email", d.pelanggan.email],
                ["Kota", [d.pelanggan.kota, d.pelanggan.provinsi].filter(Boolean).join(", ") || "-"],
                ["Domisili pesanan", DOMISILI[d.domisili] || d.domisili || "-"],
                // pesanan sopir tidak meminta identitas: nomor ini dari data pelanggan (sewa lepas kunci sebelumnya)
                d.pelanggan.no_identitas && [ds ? "Identitas pelanggan" : "No. identitas", d.pelanggan.no_identitas],
              ]}
            />
          </section>
          <section className="kartu">
            <h2>Rincian Biaya</h2>
            <Rincian d={d} />
          </section>
          <Catatan
            id={id}
            awal={d.catatan_admin || ""}
            onOk={(catatan) => {
              ganti({ ...d, catatan_admin: catatan });
              muatUlang(); // riwayat aktivitas baru
            }}
          />
        </div>
      </div>

      <Modal id="setujui" label="Setujui pembatalan?">
        <h3>Setujui pembatalan?</h3>
        <p>
          Pesanan dibatalkan dan dana dikembalikan sesuai metode pembayaran. Untuk virtual account atau gerai, refund
          ditransfer manual ke rekening yang diisi pelanggan.
        </p>
        <div className="baris">
          <a className="btn garis sm" href="#">
            Kembali
          </a>
          <button
            className="btn bahaya sm"
            type="button"
            disabled={aksi.sibuk}
            onClick={() => jalankan("setujui-pembatalan", {}, "setujui")}
          >
            {aksi.sibuk ? "Memproses..." : "Ya, setujui"}
          </button>
        </div>
      </Modal>
      <Modal id="tolak" label="Tolak pengajuan?">
        <h3>Tolak pengajuan pembatalan?</h3>
        <p>Pesanan kembali ke status sebelumnya. Kabari pelanggan lewat WhatsApp.</p>
        <div className="baris">
          <a className="btn garis sm" href="#">
            Kembali
          </a>
          <button
            className="btn sm"
            type="button"
            disabled={aksi.sibuk}
            onClick={() => jalankan("tolak-pembatalan", {}, "tolak")}
          >
            {aksi.sibuk ? "Memproses..." : "Ya, tolak"}
          </button>
        </div>
      </Modal>
      <Modal id="lunas" label="Tandai tagihan lunas">
        <h3>Tandai tagihan lunas</h3>
        <form
          onSubmit={(e) => {
            e.preventDefault();
            jalankan("tagihan/lunas", { metode: new FormData(e.currentTarget).get("metode") }, "lunas");
          }}
        >
          <label htmlFor="metode-lunas">Dibayar dengan</label>
          <select id="metode-lunas" name="metode">
            <option value="tunai">Tunai</option>
            <option value="transfer">Transfer</option>
          </select>
          <div className="baris" style={{ marginTop: "12px" }}>
            <a className="btn garis sm" href="#">
              Kembali
            </a>
            <button className="btn sm" type="submit" disabled={aksi.sibuk}>
              {aksi.sibuk ? "Memproses..." : "Tandai lunas"}
            </button>
          </div>
        </form>
      </Modal>
    </>
  );
}

function Dl({ baris }) {
  return (
    <dl className="data-baris">
      {baris.filter(Boolean).map(([k, v]) => (
        <div key={k} style={{ display: "contents" }}>
          <dt>{k}</dt>
          <dd>{v}</dd>
        </div>
      ))}
    </dl>
  );
}

function Tindakan({ d, sibuk, jalankan }) {
  const a = d.aksi || {};
  const tombol = [];
  const isi = [];
  if (a.bisa_serahkan) {
    if (d.metode_ambil === "diantar" || d.jenis_sewa === "dengan_sopir") {
      isi.push(
        <p key="lokasi">
          Sebelum menyerahkan unit, periksa lokasi {d.jenis_sewa === "dengan_sopir" ? "jemput" : "antar"}:{" "}
          <b>{d.lokasi_jemput || "-"}</b>. Jika di luar batas antar gratis, hubungi pelanggan lewat WhatsApp untuk biaya
          antar.
        </p>,
      );
    }
    tombol.push(
      <Link key="serah" className="btn" href={`/admin/pesanan/${d.id}/serah-terima`}>
        Serahkan unit
      </Link>,
    );
  }
  // Tanggal paling cepat dikirim back-end (aksi.*_paling_cepat); tombol nonaktif bila belum tiba.
  if (d.status === "dikonfirmasi" && !a.bisa_serahkan && a.serah_paling_cepat)
    tombol.push(<TombolMenunggu key="serah" label="Serahkan unit" mulai={a.serah_paling_cepat} />);
  if (a.bisa_selesaikan)
    tombol.push(
      <Link key="selesai" className="btn" href={`/admin/pesanan/${d.id}/pengembalian`}>
        Selesaikan pesanan
      </Link>,
    );
  if (d.status === "berjalan" && !a.bisa_selesaikan && a.selesai_paling_cepat)
    tombol.push(<TombolMenunggu key="selesai" label="Selesaikan pesanan" mulai={a.selesai_paling_cepat} />);
  if (a.bisa_setujui) {
    isi.push(
      <div key="ajuan" className="alert peringatan">
        Pelanggan mengajukan pembatalan. Alasan: <b>{d.alasan_pengajuan || "-"}</b>
      </div>,
    );
    tombol.push(
      <a key="setujui" className="btn" href="#setujui">
        Setujui pembatalan
      </a>,
    );
    tombol.push(
      <a key="tolak" className="btn garis" href="#tolak">
        Tolak pengajuan
      </a>,
    );
  }
  (d.refund_menunggu || []).forEach((r) => {
    const rk = d.refund?.id_pembayaran === r.id_pembayaran ? d.refund : {};
    isi.push(
      <div key={`r${r.id_pembayaran}`} className="alert info">
        Refund {rupiah(r.jumlah)} harus ditransfer manual
        {rk.bank && (
          <>
            {" ke "}
            <b>
              {rk.bank} {rk.no_rekening} a.n. {rk.nama_rekening}
            </b>
          </>
        )}
        <span style={{ display: "block" }}>Pesanan {kodeDari(d, r.order_id) || r.order_id}</span>
        {r.order_id && (
          <small className="abu" style={{ display: "block" }}>
            ID Midtrans: {r.order_id}
          </small>
        )}
      </div>,
    );
    tombol.push(
      <button
        key={`b${r.id_pembayaran}`}
        className="btn garis"
        type="button"
        disabled={sibuk}
        onClick={() => jalankan("refund-selesai", { id_pembayaran: r.id_pembayaran }, "refund")}
      >
        Tandai refund {rupiah(r.jumlah)} selesai
      </button>,
    );
  });
  if (a.bisa_tandai_lunas) {
    isi.push(
      <div key="tagih" className="alert peringatan">
        Tagihan tambahan {rupiah(d.tagihan_tambahan?.jumlah)} belum dibayar.
      </div>,
    );
    tombol.push(
      <a key="lunas" className="btn" href="#lunas">
        Tandai tagihan lunas
      </a>,
    );
  }
  if (a.bisa_kembalikan_jaminan)
    tombol.push(
      <button
        key="jaminan"
        className="btn garis"
        type="button"
        disabled={sibuk}
        onClick={() => jalankan("jaminan/kembalikan", {}, "jaminan")}
      >
        Kembalikan jaminan
      </button>,
    );
  if (!tombol.length && !isi.length)
    isi.push(
      <p key="kosong" className="abu">
        Tidak ada tindakan untuk status ini.
      </p>,
    );
  return (
    <>
      <h2>Tindakan</h2>
      {isi}
      {tombol.length > 0 && <div className="aksi">{tombol}</div>}
      <p className="kecil" style={{ margin: "12px 0 0" }}>
        <a className="tautan" href={waLink(d.pelanggan.no_hp)} target="_blank" rel="noopener">
          Hubungi pelanggan lewat WhatsApp
        </a>
      </p>
    </>
  );
}

function TombolMenunggu({ label, mulai }) {
  return (
    <span style={{ display: "inline-grid", gap: "4px", justifyItems: "start" }}>
      <button className="btn menunggu" type="button" disabled>
        {label}
      </button>
      <span className="kecil tebal" role="note">
        Bisa dilakukan mulai {tanggal(mulai, true)}
      </span>
    </span>
  );
}

/** Komponen tagihan dari pengembalian: [uraian, nominal, keterangan kerusakan]. */
function biayaPengembalian(pg) {
  const baris = [];
  if (pg.denda_keterlambatan) baris.push([`Denda keterlambatan (${pg.hari_terlambat} hari)`, pg.denda_keterlambatan]);
  if (pg.biaya_kekurangan_bbm) baris.push(["Kekurangan BBM", pg.biaya_kekurangan_bbm]);
  (pg.kondisi || [])
    .filter((k) => k.kondisi !== "baik")
    .forEach((k) =>
      baris.push([`Kerusakan ${(BAGIAN[k.bagian] || k.bagian).toLowerCase()} (${k.kondisi})`, k.biaya, k.keterangan]),
    );
  (pg.biaya_tambahan || []).forEach((b) =>
    baris.push([`${TAMBAHAN[b.jenis] || b.jenis}${b.keterangan ? ` (${b.keterangan})` : ""}`, b.nominal]),
  );
  return baris;
}

// Satu transaksi di kartu Pembayaran. Catatan tagihan dari BE hanya berisi keterangan tanpa nominal ("Kerusakan depan: 1"),
// jadi rinciannya diambil dari data pengembalian; catatan dipakai bila data itu tidak ada.
function Transaksi({ b, pg }) {
  const rincian = b.jenis === "tambahan" && pg ? biayaPengembalian(pg).filter(([, n]) => n > 0) : [];
  return (
    <li>
      <div className="bayar-atas">
        <span>
          {JENIS_BAYAR[b.jenis] || "Sewa"}
          {b.jenis === "perpanjangan" && b.tambah_hari > 0 && ` +${b.tambah_hari} hari`}
        </span>
        <b>{rupiah(b.jumlah)}</b>
      </div>
      <div className="bayar-info">
        <Badge jenis={WARNA_BAYAR[b.status] || "netral"}>{STATUS_BAYAR[b.status] || b.status}</Badge>
        {b.metode && <span>{METODE_ADMIN[b.metode] || b.metode}</span>}
      </div>
      {rincian.length ? (
        <ul className="bayar-rincian kecil">
          {rincian.map(([uraian, nominal, ket], i) => (
            <li key={i}>
              {uraian}: {rupiah(nominal)}
              {ket && <span className="abu"> · {ket}</span>}
            </li>
          ))}
        </ul>
      ) : (
        b.jenis === "tambahan" && b.catatan && <p className="bayar-rincian kecil">{b.catatan}</p>
      )}
      {(b.kode_pembayaran || b.order_id) && (
        <div className="bayar-kode kecil abu">
          {b.kode_pembayaran && <span>Kode: {b.kode_pembayaran}</span>}
          {b.order_id && <span>ID Midtrans: {b.order_id}</span>}
        </div>
      )}
    </li>
  );
}

function Rincian({ d }) {
  const pg = d.pengembalian;
  const baris = barisSewa(d);
  if (pg) baris.push(...biayaPengembalian(pg));
  // Baris label-nominal (bukan tabel) supaya nominal tetap terlihat di layar HP.
  return (
    <div className="ringkasan">
      {baris.map(([u, n], i) => (
        <div className="baris" key={i}>
          <span>{u}</span>
          <span>{rupiah(n)}</span>
        </div>
      ))}
      <div className="baris total">
        <span>Total sewa</span>
        <span>{rupiah(d.total_biaya)}</span>
      </div>
      {d.tagihan_tambahan && (
        <div className="baris total">
          <span>Tagihan tambahan ({d.tagihan_tambahan.status === "lunas" ? "lunas" : "belum dibayar"})</span>
          <span>{rupiah(d.tagihan_tambahan.jumlah)}</span>
        </div>
      )}
    </div>
  );
}

// Pesan sukses/galat tampil di kartu ini (bukan di atas halaman) supaya terlihat setelah klik simpan.
// onOk memuat ulang detail (Riwayat Aktivitas dan isi catatan dari BE); kartu tetap terpasang, jadi pesan sukses bertahan.
// ketik = isi yang sedang diubah (null: belum diubah, ikuti BE), sehingga penyegaran otomatis tidak menimpa ketikan.
function Catatan({ id, awal, onOk }) {
  const { sibuk, galat, kirim } = useKirim();
  const [tersimpan, setTersimpan] = useState(false);
  const [ketik, setKetik] = useState(null);
  return (
    <section className="kartu">
      <h2>Catatan Admin</h2>
      <p className="ket kecil abu">Hanya terlihat oleh admin.</p>
      <form
        onSubmit={(e) => {
          e.preventDefault();
          const isi = (ketik ?? awal).trim();
          setTersimpan(false);
          kirim(async () => {
            await api.put(`/admin/pemesanan/${id}/catatan`, { json: { catatan_admin: isi || null } });
            setTersimpan(true);
            setKetik((k) => (k === ketik ? null : k)); // ketikan baru selama menyimpan tidak dibuang
            onOk(isi || null);
          });
        }}
      >
        {tersimpan && (
          <div className="alert sukses" role="status">
            Catatan disimpan.
          </div>
        )}
        <AlertGalat galat={galat} />
        <label htmlFor="cat">Catatan</label>
        <textarea
          id="cat"
          name="catatan_admin"
          maxLength={2000}
          value={ketik ?? awal}
          placeholder="Misalnya: bukti booking sudah dicek"
          onChange={(e) => {
            setKetik(e.target.value);
            setTersimpan(false);
          }}
          {...tandai(galat, "catatan_admin")}
        />
        <GalatKolom galat={galat} nama="catatan_admin" />
        <button className="btn sm" type="submit" disabled={sibuk}>
          {sibuk ? "Menyimpan..." : "Simpan catatan"}
        </button>
      </form>
    </section>
  );
}

// refund_menunggu tidak membawa kode; cari lewat order_id di riwayat_pembayaran
function kodeDari(d, orderId) {
  return (d.riwayat_pembayaran || []).find((b) => b.order_id === orderId)?.kode_pembayaran;
}
