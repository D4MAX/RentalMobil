"use client";

import Link from "next/link";
import { useCallback, useEffect, useRef, useState } from "react";
import { ArrowCounterClockwise, Camera, LockKey, Trash } from "@/components/ui/ikon";
import { api, ApiError, sesi } from "@/lib/api";
import { inisial } from "@/lib/format";
import { tutupModal } from "@/lib/modal";
import { useKirim } from "@/lib/useKirim";
import { useMuat } from "@/lib/useMuat";
import Modal from "@/components/Modal";
import FieldDomisili from "@/components/akun/FieldDomisili";
import PotongFoto from "@/components/profil/PotongFoto";
import Rangka from "@/components/ui/Rangka";
import { AlertGalat, GalatKolom, tandai } from "@/components/ui/Galat";

const MALANG_RAYA = ["kota malang", "kabupaten malang", "kota batu"];

// Profil pelanggan: GET/POST /profil (multipart, foto opsional) dan PUT /profil/password.
export default function Profil() {
  const { data, galat, awal } = useMuat(async () => (await api.get("/profil")).data, []);
  if (awal) return <Rangka label="Memuat profil" baris={5} polos />;
  if (galat) return <div className="alert galat">{galat.message}</div>;
  return (
    <div className="profil-tumpuk">
      <FormProfil awal={data} />
      <KartuSandi />
    </div>
  );
}

function FormProfil({ awal }) {
  const formRef = useRef(null);
  const fileRef = useRef(null);
  const [profil, setProfil] = useState(awal);
  // sesi lama (login sebelum foto ada di respons login) ikut diperbarui saat profil dibuka
  useEffect(() => sesi.ubahAkun({ nama: awal.nama, foto: awal.foto }), [awal]);
  const [pratinjau, setPratinjau] = useState(null);
  const [hapusFoto, setHapusFoto] = useState(false);
  const [berkas, setBerkas] = useState(null); // hasil potong yang dikirim sebagai foto
  const [asli, setAsli] = useState(null); // URL foto pilihan yang sedang dipotong
  const [kota, setKota] = useState(awal.kota || "");
  const [ok, setOk] = useState(false);
  const [versi, setVersi] = useState(0); // memaksa isian kembali ke data terbaru setelah disimpan
  const { sibuk, galat, setGalat, kirim } = useKirim();
  const malang = MALANG_RAYA.includes(kota.trim().toLowerCase());
  const foto = hapusFoto ? null : pratinjau || profil.foto;

  function pilihFoto(e) {
    const f = e.target.files[0];
    if (!f) return;
    if (f.size > 15 * 1024 * 1024) {
      // hanya melindungi memori browser; BE menerima hasil potongan 512x512
      setGalat(
        new ApiError(422, {
          errors: { foto: ["Foto terlalu besar (lebih dari 15 MB). Pilih foto yang lebih kecil."] },
        }),
      );
      e.target.value = "";
      return;
    }
    e.target.value = ""; // memilih berkas yang sama lagi tetap memicu onChange
    setAsli(URL.createObjectURL(f));
  }

  const batalPotong = useCallback(() => {
    URL.revokeObjectURL(asli);
    setAsli(null);
  }, [asli]);

  function pakaiPotongan(f) {
    batalPotong();
    setBerkas(f);
    setPratinjau(URL.createObjectURL(f));
    setHapusFoto(false);
  }

  // Hapus/ganti foto baru berlaku saat disimpan; urungkan mengembalikan foto tersimpan.
  function hapus() {
    setBerkas(null);
    setPratinjau(null);
    setHapusFoto(!!profil.foto);
  }
  function urungkan() {
    setBerkas(null);
    setPratinjau(null);
    setHapusFoto(false);
  }

  async function simpan(e) {
    e.preventDefault();
    tutupModal();
    setOk(false);
    const form = formRef.current;
    const fd = new FormData();
    for (const k of ["nama", "no_hp", "provinsi", "kota"]) fd.append(k, String(form.elements[k].value).trim());
    if (berkas && !hapusFoto) fd.append("foto", berkas);
    if (hapusFoto) fd.append("hapus_foto", "1");
    await kirim(async () => {
      const r = await api.post("/profil", { form: fd });
      setProfil(r.data);
      setPratinjau(null);
      setBerkas(null);
      setHapusFoto(false);
      setVersi((v) => v + 1);
      sesi.ubahAkun({ nama: r.data.nama, foto: r.data.foto }); // nama dan avatar navbar ikut berubah
      setOk(true);
    });
  }

  return (
    <div className="kotak muncul">
      {ok && (
        <div className="alert sukses" role="status">
          Profil berhasil disimpan.
        </div>
      )}
      <form id="form-profil" className="form-umum" ref={formRef} onSubmit={simpan} key={versi}>
        <AlertGalat galat={galat} />
        <div className="profil-kepala">
          {foto ? (
            <img src={foto} alt="Foto profil" className="foto-profil besar" />
          ) : (
            <span className="foto-profil besar inisial" aria-label="Belum ada foto">
              {inisial(profil.nama)}
            </span>
          )}
          <div className="profil-identitas">
            <strong>{profil.nama}</strong>
            <span className="abu">{profil.email}</span>
            <div className="baris profil-aksi">
              <button type="button" className="btn garis sm" onClick={() => fileRef.current.click()}>
                <Camera size={16} aria-hidden="true" /> {foto ? "Ganti foto" : "Tambah foto"}
              </button>
              {foto && (
                <button type="button" className="btn bahaya sm" onClick={hapus}>
                  <Trash size={16} aria-hidden="true" /> Hapus foto
                </button>
              )}
            </div>
            <input
              ref={fileRef}
              id="foto"
              type="file"
              accept="image/jpeg,image/png,image/webp"
              onChange={pilihFoto}
              hidden
            />
            {hapusFoto && (
              <p className="profil-tunda" role="status">
                Foto akan dihapus saat kamu menyimpan.
                <button type="button" className="tautan" onClick={urungkan}>
                  <ArrowCounterClockwise size={14} aria-hidden="true" /> Urungkan
                </button>
              </p>
            )}
            <GalatKolom galat={galat} nama="foto" />
          </div>
        </div>
        <h3 className="profil-judul">Data diri</h3>
        <div className="profil-kolom">
          <div className="field">
            <label htmlFor="nama">Nama lengkap</label>
            <input
              id="nama"
              name="nama"
              type="text"
              maxLength={100}
              required
              defaultValue={profil.nama}
              {...tandai(galat, "nama")}
            />
            <GalatKolom galat={galat} nama="nama" />
          </div>
          <div className="field">
            <label htmlFor="wa">Nomor WhatsApp</label>
            <input
              id="wa"
              name="no_hp"
              type="tel"
              required
              pattern="(08|\+62)[0-9]{8,13}"
              title="Nomor Indonesia, diawali 08 atau +62"
              defaultValue={profil.no_hp || ""}
              {...tandai(galat, "no_hp")}
            />
            <GalatKolom galat={galat} nama="no_hp" />
          </div>
        </div>
        <div className="field">
          <label htmlFor="email">Email</label>
          <input id="email" type="email" value={profil.email} disabled aria-describedby="email-hint" />
          <p className="hint" id="email-hint">
            Email tidak bisa diubah.
          </p>
        </div>
        <h3 className="profil-judul">Domisili</h3>
        <div className="profil-kolom">
          <FieldDomisili galat={galat} provinsi={profil.provinsi || ""} kota={profil.kota || ""} onKota={setKota} />
        </div>
        <p className="kecil abu" style={{ marginTop: "-6px" }}>
          {kota
            ? `Domisili terhitung ${malang ? "Malang Raya: jaminan lepas kunci memakai sepeda motor dan STNK." : "luar Malang Raya: jaminan lepas kunci memakai bukti booking transportasi dan hotel."}`
            : "Menentukan syarat jaminan untuk sewa lepas kunci."}
        </p>
        <div className="baris profil-simpan">
          <button
            type="button"
            className="btn"
            disabled={sibuk}
            onClick={() => formRef.current.reportValidity() && (window.location.hash = "konfirmasi-simpan")}
          >
            {sibuk ? "Menyimpan..." : "Simpan Perubahan"}
          </button>
          <Link href="/user/riwayat" className="btn garis">
            Batal
          </Link>
        </div>
      </form>
      {asli && <PotongFoto src={asli} onPakai={pakaiPotongan} onBatal={batalPotong} />}
      <Modal id="konfirmasi-simpan" label="Konfirmasi simpan">
        <h3>Simpan perubahan?</h3>
        <p>Yakin simpan perubahan?</p>
        <div className="baris">
          <a href="#" className="btn garis sm">
            Kembali
          </a>
          <button className="btn sm" type="submit" form="form-profil">
            Ya, simpan
          </button>
        </div>
      </Modal>
    </div>
  );
}

// Kartu ringkas: ganti kata sandi ada di halaman sendiri.
function KartuSandi() {
  return (
    <div className="kotak">
      <div className="baris sebar">
        <div className="profil-keamanan">
          <LockKey size={24} aria-hidden="true" />
          <div>
            <h3>Kata sandi</h3>
            <p className="kecil abu">Setelah diganti, akun otomatis keluar dari perangkat lain.</p>
          </div>
        </div>
        <Link href="/user/profil/kata-sandi" className="btn garis sm">
          Ganti kata sandi
        </Link>
      </div>
    </div>
  );
}
