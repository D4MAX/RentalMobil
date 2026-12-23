"use client";

import Link from "next/link";
import { useEffect, useRef, useState } from "react";
import { useParams, useRouter, useSearchParams } from "next/navigation";
import { ArrowLeft, CalendarBlank, MapPin, SteeringWheel, Star } from "@/components/ui/ikon";
import { api } from "@/lib/api";
import { inisial, jamWib, rupiah, tambahHari, tanggal } from "@/lib/format";
import { fotoGaleri } from "@/lib/fotoMobil";
import { tarifTransmisi, transmisiBisaDipesan } from "@/lib/transmisi";
import { useKirim } from "@/lib/useKirim";
import { useKlien } from "@/lib/useKlien";
import { useSesi } from "@/components/sesi/SesiProvider";
import { AlertGalat, GalatKolom, tandai } from "@/components/ui/Galat";
import Rangka from "@/components/ui/Rangka";
import Bintang from "@/components/ui/Bintang";
import Galeri from "./Galeri";

const MALANG_RAYA = ["kota malang", "kabupaten malang", "kota batu"];
const MAKS_TUJUAN = 1000; // sama dengan aturan tujuan di PemesananRequest BE
const PESAN_409 = {
  TAGIHAN_BELUM_LUNAS: "Anda masih punya tagihan tambahan yang belum lunas. Lunasi dulu sebelum memesan lagi.",
  PESANAN_MENUNGGU_ADA:
    "Anda masih punya satu pesanan yang menunggu pembayaran. Selesaikan atau batalkan dulu di Riwayat Pemesanan.",
  SOPIR_TIDAK_TERSEDIA: "Sopir tidak tersedia pada tanggal tersebut. Pilih tanggal lain atau sewa lepas kunci.",
};
const hurufAwal = (s) => String(s || "").replace(/^./, (c) => c.toUpperCase());

function tglKembali(mulai, durasi) {
  const d = parseInt(durasi, 10);
  return /^\d{4}-\d{2}-\d{2}$/.test(mulai) && d >= 1 ? tambahHari(d - 1, mulai) : null;
}

// Isian form disimpan sementara saat dialihkan ke login (per tab). Tanggal dan durasi ikut di alamat halaman.
const kunciDraft = (id, jenis) => `draft_pesan_${id}_${jenis}`;
function hapusDraft(kunci) {
  try {
    sessionStorage.removeItem(kunci);
  } catch {}
}
function ambilDraft(kunci) {
  try {
    return JSON.parse(sessionStorage.getItem(kunci) || "null");
  } catch {
    return null;
  } finally {
    hapusDraft(kunci);
  }
}

// Halaman pesan satu tipe mobil: detail dari GET /katalog/tipe/{id}, kirim ke POST /pemesanan.
// Next.js menyimpan halaman yang pernah dibuka beserta state-nya; key dari alamat membuat form
// mulai dari isi tautan katalog yang baru diklik.
export default function FormPesan() {
  const q = useSearchParams();
  const { id } = useParams();
  return <IsiFormPesan key={`${id}?${q.toString()}`} />;
}

function IsiFormPesan() {
  const { id } = useParams();
  const router = useRouter();
  const q = useSearchParams();
  const { akun, siap } = useSesi();
  const pelanggan = akun?.role === "user";

  const [jenis] = useState(q.get("jenis") === "lepas_kunci" ? "lepas_kunci" : "dengan_sopir");
  const [tgl, setTgl] = useState(q.get("tgl_mulai") || "");
  const [durasi, setDurasi] = useState(q.get("durasi") || "1");
  const [transmisi, setTransmisi] = useState(q.get("transmisi") || ""); // pilihan pelanggan; kosong = belum memilih
  const [metode, setMetode] = useState("ambil_di_kantor");
  const [tujuan, setTujuan] = useState("");
  const [draft, setDraft] = useState(null); // isian sebelum login; jadi nilai awal kolom form
  const [tipe, setTipe] = useState(null);
  const [galatMuat, setGalatMuat] = useState(null);
  const [kota, setKota] = useState(null);
  const [segar, setSegar] = useState(0); // dinaikkan setelah galat ketersediaan supaya pilihan transmisi diperbarui
  const { sibuk, galat, kirim } = useKirim();

  const klien = useKlien();
  const batas = klien ? { min: tambahHari(0), max: tambahHari(30) } : {};
  // BE menolak jam serah hari ini yang tidak lebih lambat dari jam sekarang (WIB)
  const hariIni = klien && tgl === batas.min;
  const jamAwal = jenis === "lepas_kunci" ? "07:00" : undefined;
  const jamMin = hariIni && jamWib(1) > (jamAwal || "") ? jamWib(1) : jamAwal;
  const jamMax = jenis === "lepas_kunci" ? "21:00" : undefined;
  const jamHabis = hariIni && jamMax && jamMin > jamMax;

  // detail tipe; diambil ulang (dengan jeda) saat tanggal atau durasi berubah supaya sisa unit akurat
  useEffect(() => {
    let batal = false;
    const t = setTimeout(
      () => {
        api
          .get(`/katalog/tipe/${encodeURIComponent(id)}`, {
            auth: false,
            query: tgl && durasi ? { tgl_mulai: tgl, durasi } : null,
          })
          .then((res) => !batal && (setTipe(res.data), setGalatMuat(null)))
          .catch((err) => !batal && setGalatMuat(err));
      },
      tipe ? 500 : 0,
    );
    return () => {
      batal = true;
      clearTimeout(t);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [id, tgl, durasi, segar]);

  // syarat jaminan lepas kunci bergantung domisili di profil
  useEffect(() => {
    if (pelanggan)
      api.get("/me").then(
        (r) => setKota(r.data.kota || ""),
        () => {},
      );
  }, [pelanggan]);

  // kembali dari login: pulihkan isian sekali. Tamu dilewati supaya draft tidak terhapus sebelum login.
  useEffect(() => {
    const d = pelanggan && ambilDraft(kunciDraft(id, jenis));
    if (!d) return;
    // eslint-disable-next-line react-hooks/set-state-in-effect -- sessionStorage dibaca sekali lalu dihapus
    setDraft(d);
    setMetode(d.metode);
    setTujuan(d.tujuan);
    if (d.transmisi) setTransmisi(d.transmisi); // yang sudah habis tidak terpakai, lihat trans di bawah
  }, [pelanggan, id, jenis]);

  // galat tampil di atas form, sedangkan tombol kirim di bawah: gulir supaya pesannya terlihat
  const kotakGalat = useRef(null);
  useEffect(() => {
    if (galat) kotakGalat.current?.scrollIntoView({ block: "center" });
  }, [galat]);

  // hanya transmisi yang masih punya unit pada tanggal terpilih yang bisa dipilih; pilihan yang habis setelah tanggal
  // diganti pindah ke transmisi yang masih ada dan diberi catatan
  const pilihanTrans = transmisiBisaDipesan(tipe, jenis);
  const trans = pilihanTrans.includes(transmisi) ? transmisi : pilihanTrans[0] || "";
  const transHilang = tipe && transmisi && !pilihanTrans.includes(transmisi) ? transmisi : null;
  const tarif = tarifTransmisi(tipe, jenis, trans) || 0;
  const labelTrans = (t) => `${hurufAwal(t)} · ${rupiah(tarifTransmisi(tipe, jenis, t))}/hari`;
  const dur = parseInt(durasi, 10) || 0;
  const kembali = tglKembali(tgl, durasi);

  if (galatMuat && !tipe) {
    return (
      <div className="alert galat" role="alert">
        {galatMuat.status === 404 ? "Mobil tidak ditemukan. Silakan pilih lagi dari katalog." : galatMuat.message}{" "}
        <Link className="tautan" href="/katalog">
          Kembali ke katalog
        </Link>
      </div>
    );
  }
  if (!tipe) return <Rangka label="Memuat data mobil" baris={5} polos />;

  const namaJenis = jenis === "dengan_sopir" ? "Dengan sopir" : "Lepas kunci";
  const habis = tipe.sisa_unit === 0;
  const malang = kota !== null && MALANG_RAYA.includes(kota.trim().toLowerCase());
  const kembaliKeHasil =
    tgl && durasi ? `/katalog-hasil?${new URLSearchParams({ tgl_mulai: tgl, durasi })}` : "/katalog";

  // ke login, lalu kembali ke halaman ini; pilihan disimpan di alamat dan draft supaya form terisi lagi
  function keLogin(fd, awalan = "") {
    try {
      sessionStorage.setItem(
        kunciDraft(id, jenis),
        JSON.stringify({
          metode,
          tujuan,
          transmisi: trans,
          jam_serah: fd.get("jam_serah"),
          lokasi_jemput: fd.get("lokasi_jemput"),
          catatan: fd.get("catatan"),
          setuju_syarat: fd.has("setuju_syarat"),
          setuju_syarat_jaminan: fd.has("setuju_syarat_jaminan"),
        }),
      );
    } catch {}
    const p = new URLSearchParams({ jenis, tgl_mulai: tgl, durasi });
    if (trans) p.set("transmisi", trans);
    router.push(`/masuk?${awalan}next=` + encodeURIComponent(`/pesan/${id}?${p}`));
  }

  async function onSubmit(e) {
    e.preventDefault();
    const fd = new FormData(e.currentTarget);
    if (!pelanggan) return keLogin(fd);
    const data = {
      id_tipe: Number(id),
      jenis_sewa: jenis,
      transmisi: trans,
      tgl_mulai: tgl,
      durasi: dur,
      jam_serah: fd.get("jam_serah"),
      catatan: String(fd.get("catatan") || "").trim() || null,
      setuju_syarat: fd.get("setuju_syarat") === "on",
    };
    if (jenis === "dengan_sopir") {
      data.tujuan = tujuan.trim();
      data.lokasi_jemput = String(fd.get("lokasi_jemput")).trim();
    } else {
      data.metode_ambil = metode;
      data.lokasi_jemput = metode === "diantar" ? String(fd.get("lokasi_jemput")).trim() : null;
      data.setuju_syarat_jaminan = fd.get("setuju_syarat_jaminan") === "on";
    }
    await kirim(async () => {
      try {
        const res = await api.post("/pemesanan", { json: data });
        const d = res.data;
        hapusDraft(kunciDraft(id, jenis));
        try {
          sessionStorage.setItem(
            `snap_${d.id}`,
            JSON.stringify({ token: d.midtrans?.snap_token, batas: d.batas_pembayaran }),
          );
        } catch {}
        router.push(`/user/pesanan/${d.id}/bayar`);
      } catch (err) {
        // sesi ternyata habis tepat saat memesan
        if (err.status === 401 && err.code === "BELUM_LOGIN") return keLogin(fd, "sesi=habis&");
        if (err.status === 409 && PESAN_409[err.code]) err.message = PESAN_409[err.code];
        if (err.code === "TRANSMISI_TIDAK_TERSEDIA") setTransmisi(trans); // dicatat supaya keterangan habis tampil
        // pesan dari BE dipakai apa adanya; muat ulang detail agar sisa unit dan transmisi terbaru tampil
        if (["TRANSMISI_TIDAK_TERSEDIA", "UNIT_TIDAK_TERSEDIA"].includes(err.code)) setSegar((n) => n + 1);
        throw err;
      }
    });
  }

  return (
    <>
      <Link className="kembali" href={kembaliKeHasil}>
        <ArrowLeft size={16} aria-hidden="true" /> Kembali ke katalog
      </Link>
      <div className="dua-kolom">
        <section aria-label="Detail mobil">
          <div className="kotak">
            <Galeri nama={tipe.nama} foto={fotoGaleri(tipe, jenis, trans)} />
            <h2 style={{ marginBottom: "4px" }}>{tipe.tahun ? `${tipe.nama} ${tipe.tahun}` : tipe.nama}</h2>
            <p>
              {jenis === "dengan_sopir" && <SteeringWheel size={18} aria-hidden="true" className="ikon-teks" />}{" "}
              {pilihanTrans.length ? (
                <>
                  <b>{namaJenis}:</b>{" "}
                  {pilihanTrans.map((x) => `${x} ${rupiah(tarifTransmisi(tipe, jenis, x))}`).join(", ")} per hari.
                </>
              ) : (
                <b>{namaJenis} belum tersedia: tidak ada unit manual atau matic yang bisa disewa pada tanggal ini.</b>
              )}
              {tipe.sisa_unit != null && ` Sisa ${tipe.sisa_unit} unit pada tanggal ini.`}
            </p>
            <table className="spek-tabel">
              <tbody>
                <tr>
                  <td>Merk</td>
                  <td>{tipe.merk}</td>
                </tr>
                <tr>
                  <td>Kursi</td>
                  <td>{tipe.kursi} kursi</td>
                </tr>
                <tr>
                  <td>Bahan bakar</td>
                  <td>{hurufAwal(tipe.bahan_bakar)}</td>
                </tr>
                <tr>
                  <td>Rating</td>
                  <td>
                    {tipe.rating_rata == null ? (
                      "Belum ada ulasan"
                    ) : (
                      <span className="rating-ada">
                        <Star size={16} weight="fill" aria-hidden="true" className="ikon-teks" />{" "}
                        {String(tipe.rating_rata).replace(".", ",")}
                      </span>
                    )}
                  </td>
                </tr>
              </tbody>
            </table>
            {jenis === "dengan_sopir" ? (
              <>
                <div className="grid grid-2">
                  <div>
                    <p className="tebal">Termasuk:</p>
                    <ul className="daftar-tanda">
                      <li>Mobil</li>
                      <li>Sopir</li>
                      <li>BBM</li>
                    </ul>
                  </div>
                  <div>
                    <p className="tebal">Ditanggung penyewa:</p>
                    <ul className="daftar-tanda tidak">
                      <li>Makan sopir</li>
                      <li>Tol</li>
                      <li>Parkir</li>
                      <li>Penginapan sopir</li>
                    </ul>
                  </div>
                </div>
              </>
            ) : (
              <p className="kecil abu">
                Tanpa batas kilometer. Mobil dikembalikan paling lambat tanggal kembali pukul 23.59.
              </p>
            )}
          </div>
          <h3 className="jarak-kecil">Ulasan</h3>
          {tipe.review?.length ? (
            tipe.review.map((r, i) => (
              <div className="kotak ulasan" key={i}>
                <div className="penulis">
                  <span className="avatar">{inisial(r.nama)}</span>
                  <div>
                    <b>{r.nama}</b>
                    <span className="kecil abu">{tanggal(r.tgl_review, true)}</span>
                  </div>
                </div>
                <Bintang n={r.rating} />
                {r.komentar && <p>{r.komentar}</p>}
              </div>
            ))
          ) : (
            <p className="abu">Belum ada ulasan untuk mobil ini.</p>
          )}
        </section>

        {/* key: form dipasang ulang saat draft dipulihkan supaya defaultValue dan defaultChecked berlaku */}
        <form
          key={draft ? "draft" : "baru"}
          className="kotak form-umum muncul"
          onSubmit={onSubmit}
          aria-label="Form pesan"
        >
          <h2 style={{ fontSize: "22px" }}>Form Pesan</h2>
          {siap && !pelanggan && (
            <div className="alert info">
              Anda perlu login sebagai pelanggan untuk memesan. Pilihan Anda tetap tersimpan setelah login.
            </div>
          )}
          <div ref={kotakGalat}>
            <AlertGalat galat={galat} />
          </div>
          <div className="field baris-2">
            <div>
              <label htmlFor="tgl">
                <CalendarBlank size={16} aria-hidden="true" /> Tanggal mulai
              </label>
              <input
                id="tgl"
                name="tgl_mulai"
                type="date"
                min={batas.min}
                max={batas.max}
                required
                value={tgl}
                onChange={(e) => setTgl(e.target.value)}
                {...tandai(galat, "tgl_mulai")}
              />
              <GalatKolom galat={galat} nama="tgl_mulai" />
            </div>
            <div>
              <label htmlFor="dur">Durasi (hari)</label>
              <input
                id="dur"
                name="durasi"
                type="number"
                min="1"
                max="30"
                step="1"
                required
                value={durasi}
                onChange={(e) => setDurasi(e.target.value)}
                {...tandai(galat, "durasi")}
              />
              <GalatKolom galat={galat} nama="durasi" />
            </div>
          </div>

          <div className="field">
            {pilihanTrans.length > 1 ? (
              <>
                <label htmlFor="trans">Transmisi</label>
                <select
                  id="trans"
                  name="transmisi"
                  required
                  value={trans}
                  onChange={(e) => setTransmisi(e.target.value)}
                  {...tandai(galat, "transmisi")}
                >
                  {pilihanTrans.map((x) => (
                    <option key={x} value={x}>
                      {labelTrans(x)}
                    </option>
                  ))}
                </select>
              </>
            ) : (
              <>
                <span className="label-grup">Transmisi</span>
                {trans && <p>{labelTrans(trans)}</p>}
              </>
            )}
            {transHilang && (
              <p className="hint" role="status">
                Transmisi {transHilang} habis untuk tanggal ini.
              </p>
            )}
            {!trans && (
              <p className="hint">
                Tidak ada unit manual atau matic yang tersedia pada tanggal ini. Ubah tanggal atau pilih mobil lain.
              </p>
            )}
            <GalatKolom galat={galat} nama="transmisi" />
          </div>

          {jenis === "lepas_kunci" && (
            <>
              <div className="field">
                <span className="label-grup">Cara terima unit</span>
                <div className="cek">
                  <input
                    type="radio"
                    id="ambil-kantor"
                    name="metode_ambil"
                    value="ambil_di_kantor"
                    checked={metode === "ambil_di_kantor"}
                    onChange={() => setMetode("ambil_di_kantor")}
                  />
                  <label htmlFor="ambil-kantor">Ambil sendiri di kantor</label>
                </div>
                <div className="cek">
                  <input
                    type="radio"
                    id="diantar"
                    name="metode_ambil"
                    value="diantar"
                    checked={metode === "diantar"}
                    onChange={() => setMetode("diantar")}
                  />
                  <label htmlFor="diantar">Diantar ke alamat saya</label>
                </div>
                {metode === "ambil_di_kantor" && (
                  <p className="hint">
                    Kantor GantengnyaJatim Group, Kota Malang. Alamat lengkap dikirim admin setelah pesanan
                    dikonfirmasi.
                  </p>
                )}
              </div>
            </>
          )}

          <div className="field">
            <label htmlFor="jam">{jenis === "dengan_sopir" ? "Jam jemput" : "Jam serah terima"}</label>
            <input
              id="jam"
              name="jam_serah"
              defaultValue={draft?.jam_serah}
              type="time"
              required
              min={jamMin}
              max={jamMax}
              {...tandai(galat, "jam_serah")}
            />
            {jenis === "lepas_kunci" && <p className="hint">Antara 07.00 dan 21.00.</p>}
            {hariIni && (
              <p className="hint">
                {jamHabis
                  ? "Jam serah terima hari ini sudah lewat. Pilih tanggal mulai lain."
                  : `Untuk hari ini, jam paling cepat ${jamMin.replace(":", ".")} WIB.`}
              </p>
            )}
            <GalatKolom galat={galat} nama="jam_serah" />
          </div>

          {jenis === "dengan_sopir" && (
            <div className="field">
              <label htmlFor="tujuan">
                <MapPin size={16} aria-hidden="true" /> Tujuan perjalanan
              </label>
              <textarea
                id="tujuan"
                name="tujuan"
                maxLength={MAKS_TUJUAN}
                required
                value={tujuan}
                onChange={(e) => setTujuan(e.target.value)}
                placeholder="Batu, Malang kota"
                {...tandai(galat, "tujuan")}
              />
              <p className="hint hint-hitung">
                <span>Boleh lebih dari satu, pisahkan dengan koma.</span>
                <span>
                  {tujuan.length}/{MAKS_TUJUAN}
                </span>
              </p>
              <p className="hint">
                Tujuan di luar Malang dan Batu dapat dikenakan biaya tambahan yang dikonfirmasi admin.
              </p>
              <GalatKolom galat={galat} nama="tujuan" />
            </div>
          )}

          {(jenis === "dengan_sopir" || metode === "diantar") && (
            <div className="field">
              <label htmlFor="lokasi">
                <MapPin size={16} aria-hidden="true" />{" "}
                {jenis === "dengan_sopir" ? "Lokasi jemput" : "Alamat pengantaran"}
              </label>
              <input
                id="lokasi"
                name="lokasi_jemput"
                defaultValue={draft?.lokasi_jemput}
                type="text"
                maxLength={255}
                required
                placeholder="Alamat lengkap"
                {...tandai(galat, "lokasi_jemput")}
              />
              <p className="hint">Tulis alamat lengkap: nama jalan, nomor, RT/RW, kelurahan, dan kecamatan.</p>
              <GalatKolom galat={galat} nama="lokasi_jemput" />
            </div>
          )}

          {jenis === "lepas_kunci" && (
            <>
              <div className="syarat">
                <p className="tebal">Syarat jaminan lepas kunci</p>
                <ol className="daftar huruf">
                  <li>Menyertakan jaminan KTP asli.</li>
                  <li>Menyertakan jaminan SIM C asli.</li>
                  <li>Menyertakan jaminan KTM, KK, NPWP, BPJS, atau paspor.</li>
                  <li>Menyertakan sepeda motor dan STNK (khusus penyewa domisili Malang Raya).</li>
                  <li>
                    Menyertakan bukti booking transportasi umum (pesawat, kereta, atau bus) dan bukti booking hotel
                    (khusus penyewa domisili luar kota).
                  </li>
                </ol>
                {pelanggan && kota !== null ? (
                  <p className="kecil abu">
                    Point {malang ? "d" : "e"} berlaku karena domisili profil Anda: <b>{kota || "-"}</b>.{" "}
                    <Link className="tautan" href="/user/profil">
                      Ubah di Profil
                    </Link>
                    . Admin memeriksa dokumen fisik saat serah terima.
                  </p>
                ) : (
                  <p className="kecil abu">
                    Point d untuk domisili Malang Raya, point e untuk domisili luar kota (diambil dari profil). Admin
                    memeriksa dokumen fisik saat serah terima.
                  </p>
                )}
              </div>
              <div className="cek">
                <input
                  type="checkbox"
                  id="setuju-jaminan"
                  name="setuju_syarat_jaminan"
                  defaultChecked={draft?.setuju_syarat_jaminan}
                  required
                />
                <label htmlFor="setuju-jaminan">Saya sanggup memenuhi syarat jaminan di atas.</label>
              </div>
            </>
          )}

          <div className="field">
            <label htmlFor="catatan">Catatan (opsional)</label>
            <textarea id="catatan" name="catatan" maxLength={300} defaultValue={draft?.catatan} />
          </div>
          <div className="cek">
            <input type="checkbox" id="setuju-sk" name="setuju_syarat" defaultChecked={draft?.setuju_syarat} required />
            <label htmlFor="setuju-sk">
              Saya menyetujui{" "}
              <Link className="tautan" href="/syarat" target="_blank" rel="noopener">
                Syarat dan Ketentuan
              </Link>
              .
            </label>
          </div>
          <div className="ringkasan" aria-label="Ringkasan biaya">
            <div className="baris">
              <span>Transmisi</span>
              <span>{hurufAwal(trans) || "-"}</span>
            </div>
            <div className="baris">
              <span>Tarif × durasi</span>
              <span>
                {rupiah(tarif)} × {dur || "-"} hari
              </span>
            </div>
            <div className="baris">
              <span>Tanggal kembali</span>
              <span>{kembali ? `${tanggal(kembali, true)}, 23.59` : "-"}</span>
            </div>
            <div className="baris total">
              <span>Total</span>
              <span>{dur ? rupiah(tarif * dur) : "-"}</span>
            </div>
          </div>
          {habis && <div className="alert galat">Semua unit sudah dipesan pada tanggal ini. Pilih tanggal lain.</div>}
          {!habis && !tarif && <div className="alert info">Mobil ini tidak tersedia untuk jenis sewa ini.</div>}
          <div className="bilah-pesan">
            <button className="btn blok" type="submit" disabled={sibuk || habis || !tarif}>
              {sibuk ? "Membuat pesanan..." : "Buat Pesanan"}
            </button>
            {siap && !akun && (
              <p className="hint" style={{ marginTop: "8px" }}>
                Masuk dulu untuk membuat pesanan.
              </p>
            )}
            <p className="hint kecil abu" style={{ marginTop: "8px" }}>
              Metode pembayaran dipilih di jendela pembayaran Midtrans.
            </p>
          </div>
        </form>
      </div>
    </>
  );
}
