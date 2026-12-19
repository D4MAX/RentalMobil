import PreloadHero from "@/components/PreloadHero";
// Isi halaman yang sama untuk pengunjung (base "") dan pelanggan (base "/user").
export default function KontenAbout({ base = "" }) {
  return (
    <>
      <PreloadHero />
      <section className="hero banner">
        <h1>
          {"ABOUT "}
          <span>GANTENGNYAJATIMGROUP</span>
        </h1>
      </section>
      <main className="publik wrap">
        <section className="ab-intro" aria-labelledby="ab-tentang">
          <div>
            <span className="ab-label">Tentang kami</span>
            <h2 id="ab-tentang">Menemani perjalanan dari Kota Malang sejak 2015</h2>
            <p>
              PT GantengnyaJatim Group bergerak di bidang jasa transportasi, travel pariwisata, serta event organizer.
              Kami berkomitmen memberikan pelayanan perjalanan yang berkualitas dengan harga terjangkau, baik untuk
              wisata domestik maupun internasional.
            </p>
            <ul className="ab-angka">
              <li>
                <b>2015</b>
                <span>Berdiri</span>
              </li>
              <li>
                <b>6</b>
                <span>Lini layanan</span>
              </li>
              <li>
                <b>14</b>
                <span>Mitra usaha</span>
              </li>
            </ul>
          </div>
          <div className="ab-kolase">
            <img src="/img/galeri-1.webp" alt="Rombongan pelanggan dalam perjalanan wisata" />
            <img src="/img/galeri-2.webp" alt="" loading="lazy" />
            <img src="/img/galeri-3.webp" alt="" loading="lazy" />
          </div>
        </section>
        <div className="kotak jarak">
          <p>
            Layanan kami meliputi transport service, paket wisata domestik dan internasional, pemesanan tiket dan hotel,
            event organizer, pencucian dan salon mobil dan motor, serta catering dan kafe.
          </p>
          <div className="galeri">
            <img src="/img/galeri-1.webp" alt="Dokumentasi perjalanan 1" loading="lazy" fetchPriority="low" />
            <img src="/img/galeri-2.webp" alt="Dokumentasi perjalanan 2" loading="lazy" fetchPriority="low" />
            <img src="/img/galeri-3.webp" alt="Dokumentasi perjalanan 3" loading="lazy" fetchPriority="low" />
            <img src="/img/galeri-4.webp" alt="Dokumentasi perjalanan 4" loading="lazy" fetchPriority="low" />
            <img src="/img/galeri-5.webp" alt="Dokumentasi perjalanan 5" loading="lazy" fetchPriority="low" />
            <img src="/img/galeri-6.webp" alt="Dokumentasi perjalanan 6" loading="lazy" fetchPriority="low" />
          </div>
        </div>
        <div className="grid grid-2 jarak">
          <div className="kotak visimisi visi-gelap">
            <img src="/img/visi.jpg" alt="Visi" loading="lazy" />
            <div>
              <h3 className="oranye">Visi</h3>
              <p>
                Menjadi perusahaan tour and travel yang unggul dan maju dengan selalu memberikan kepuasan kepada
                pelanggan melalui produk dan layanan yang berkualitas dan berstandar tinggi.
              </p>
            </div>
          </div>
          <div className="kotak visimisi">
            <img src="/img/misi.jpg" alt="Misi" loading="lazy" />
            <div>
              <h3 className="oranye">Misi</h3>
              <ul className="daftar">
                <li>Membangun hubungan jangka panjang dengan pelanggan.</li>
                <li>Menjalin kerja sama di bidang pariwisata dengan pihak terkait.</li>
                <li>Membangun jaringan di komunitas, perusahaan, dan lembaga pemerintah.</li>
                <li>Mengenalkan dunia pariwisata Indonesia kepada masyarakat dalam negeri.</li>
              </ul>
            </div>
          </div>
        </div>
        <h2 className="jarak">Our Partner</h2>
        <div className="partner">
          <div className="partner-jalur">
            <img
              src="/img/partner/5758.webp"
              alt="Logo mitra"
              width="192"
              height="160"
              loading="lazy"
              fetchPriority="low"
            />
            <img
              src="/img/partner/aftur.webp"
              alt="Logo mitra"
              width="160"
              height="160"
              loading="lazy"
              fetchPriority="low"
            />
            <img
              src="/img/partner/atria-malang.webp"
              alt="Logo mitra"
              width="357"
              height="160"
              loading="lazy"
              fetchPriority="low"
            />
            <img
              src="/img/partner/images.webp"
              alt="Logo mitra"
              width="395"
              height="160"
              loading="lazy"
              fetchPriority="low"
            />
            <img
              src="/img/partner/jambuluwak.webp"
              alt="Logo mitra"
              width="240"
              height="160"
              loading="lazy"
              fetchPriority="low"
            />
            <img
              src="/img/partner/logo-jtp-grup.webp"
              alt="Logo mitra"
              width="239"
              height="160"
              loading="lazy"
              fetchPriority="low"
            />
            <img
              src="/img/partner/logo-juragan-99-01.webp"
              alt="Logo mitra"
              width="282"
              height="160"
              loading="lazy"
              fetchPriority="low"
            />
            <img
              src="/img/partner/logo-krisna-oleh-oleh-khas-bali.webp"
              alt="Logo mitra"
              width="417"
              height="160"
              loading="lazy"
              fetchPriority="low"
            />
            <img
              src="/img/partner/mhs-trans.webp"
              alt="Logo mitra"
              width="245"
              height="160"
              loading="lazy"
              fetchPriority="low"
            />
            <img
              src="/img/partner/mobil-dolan.webp"
              alt="Logo mitra"
              width="317"
              height="160"
              loading="lazy"
              fetchPriority="low"
            />
            <img
              src="/img/partner/nelongso2.webp"
              alt="Logo mitra"
              width="449"
              height="160"
              loading="lazy"
              fetchPriority="low"
            />
            <img
              src="/img/partner/qof.webp"
              alt="Logo mitra"
              width="203"
              height="160"
              loading="lazy"
              fetchPriority="low"
            />
            <img
              src="/img/partner/savana.webp"
              alt="Logo mitra"
              width="285"
              height="160"
              loading="lazy"
              fetchPriority="low"
            />
            <img
              src="/img/partner/toko.webp"
              alt="Logo mitra"
              width="400"
              height="140"
              loading="lazy"
              fetchPriority="low"
            />
            <img src="/img/partner/5758.webp" alt="" width="192" height="160" loading="lazy" fetchPriority="low" />
            <img src="/img/partner/aftur.webp" alt="" width="160" height="160" loading="lazy" fetchPriority="low" />
            <img
              src="/img/partner/atria-malang.webp"
              alt=""
              width="357"
              height="160"
              loading="lazy"
              fetchPriority="low"
            />
            <img src="/img/partner/images.webp" alt="" width="395" height="160" loading="lazy" fetchPriority="low" />
            <img
              src="/img/partner/jambuluwak.webp"
              alt=""
              width="240"
              height="160"
              loading="lazy"
              fetchPriority="low"
            />
            <img
              src="/img/partner/logo-jtp-grup.webp"
              alt=""
              width="239"
              height="160"
              loading="lazy"
              fetchPriority="low"
            />
            <img
              src="/img/partner/logo-juragan-99-01.webp"
              alt=""
              width="282"
              height="160"
              loading="lazy"
              fetchPriority="low"
            />
            <img
              src="/img/partner/logo-krisna-oleh-oleh-khas-bali.webp"
              alt=""
              width="417"
              height="160"
              loading="lazy"
              fetchPriority="low"
            />
            <img src="/img/partner/mhs-trans.webp" alt="" width="245" height="160" loading="lazy" fetchPriority="low" />
            <img
              src="/img/partner/mobil-dolan.webp"
              alt=""
              width="317"
              height="160"
              loading="lazy"
              fetchPriority="low"
            />
            <img src="/img/partner/nelongso2.webp" alt="" width="449" height="160" loading="lazy" fetchPriority="low" />
            <img src="/img/partner/qof.webp" alt="" width="203" height="160" loading="lazy" fetchPriority="low" />
            <img src="/img/partner/savana.webp" alt="" width="285" height="160" loading="lazy" fetchPriority="low" />
            <img src="/img/partner/toko.webp" alt="" width="400" height="140" loading="lazy" fetchPriority="low" />
          </div>
        </div>
        <h2 className="jarak">Management</h2>
        <div className="grid grid-orang">
          <div className="kotak orang">
            <img src="/img/pengurus/m-amin-direktur.webp" alt="Foto M Amin" loading="lazy" fetchPriority="low" />
            <b>M Amin</b>
            <span className="jabatan">Direktur</span>
          </div>
          <div className="kotak orang">
            <img
              src="/img/pengurus/indra-cahya-w-manajer-executive.webp"
              alt="Foto Indra Cahya W"
              loading="lazy"
              fetchPriority="low"
            />
            <b>Indra Cahya W</b>
            <span className="jabatan">Manajer Executive</span>
          </div>
          <div className="kotak orang">
            <img
              src="/img/pengurus/m.-dzulfiqar-sekertaris.webp"
              alt="Foto M. Dzulfiqar"
              loading="lazy"
              fetchPriority="low"
            />
            <b>M. Dzulfiqar</b>
            <span className="jabatan">Sekretaris</span>
          </div>
          <div className="kotak orang">
            <img
              src="/img/pengurus/s.prasetiyo-bendahara.webp"
              alt="Foto S. Prasetiyo"
              loading="lazy"
              fetchPriority="low"
            />
            <b>S. Prasetiyo</b>
            <span className="jabatan">Bendahara</span>
          </div>
          <div className="kotak orang">
            <img
              src="/img/pengurus/r-agus-bakhtiar-kordinator-pemasaran.webp"
              alt="Foto R Agus Bakhtiar"
              loading="lazy"
            />
            <b>R Agus Bakhtiar</b>
            <span className="jabatan">Koordinator Pemasaran</span>
          </div>
          <div className="kotak orang">
            <img
              src="/img/pengurus/m-rizki-m-kordinator-produksi.webp"
              alt="Foto M Rizki M"
              loading="lazy"
              fetchPriority="low"
            />
            <b>M Rizki M</b>
            <span className="jabatan">Koordinator Produksi</span>
          </div>
          <div className="kotak orang">
            <img
              src="/img/pengurus/setiawan-eko-kordinator-admintrasi.webp"
              alt="Foto Setiawan Eko"
              loading="lazy"
              fetchPriority="low"
            />
            <b>Setiawan Eko</b>
            <span className="jabatan">Koordinator Administrasi</span>
          </div>
          <div className="kotak orang">
            <img
              src="/img/pengurus/a.r.-habibi-operasional.webp"
              alt="Foto A.R. Habibi"
              loading="lazy"
              fetchPriority="low"
            />
            <b>A.R. Habibi</b>
            <span className="jabatan">Operasional</span>
          </div>
        </div>
      </main>
    </>
  );
}
