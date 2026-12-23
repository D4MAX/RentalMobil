import PreloadHero from "@/components/PreloadHero";
// Isi halaman yang sama untuk pengunjung (base "") dan pelanggan (base "/user").
export default function KontenSyarat({ base = "" }) {
  return (
    <>
      <PreloadHero />
      <section className="hero banner">
        <h1>
          {"SYARAT DAN "}
          <span>KETENTUAN</span>
        </h1>
      </section>
      <main className="publik wrap wrap-sempit teks-panjang">
        <div className="kotak">
          <h1>Syarat dan Ketentuan</h1>
          <p className="abu">Kerangka isi. Teks hukum final menunggu dari perusahaan.</p>
          <nav className="toc" aria-label="Daftar isi">
            <b>Daftar isi</b>
            <ol>
              <li>
                <a href="#s1">Definisi dan pihak</a>
              </li>
              <li>
                <a href="#s2">Jenis sewa</a>
              </li>
              <li>
                <a href="#s3">Pembayaran</a>
              </li>
              <li>
                <a href="#s4">Pembatalan dan refund</a>
              </li>
              <li>
                <a href="#s5">Jaminan</a>
              </li>
              <li>
                <a href="#s6">Denda keterlambatan</a>
              </li>
              <li>
                <a href="#s7">Kondisi unit dan kerusakan</a>
              </li>
              <li>
                <a href="#s8">Tanggung jawab</a>
              </li>
              <li>
                <a href="#s9">Antar-jemput dan wilayah</a>
              </li>
              <li>
                <a href="#s10">Perubahan ketentuan</a>
              </li>
            </ol>
          </nav>
          <h2 id="s1">1. Definisi dan pihak</h2>
          <p>
            Penyedia adalah PT GantengnyaJatim Group. Penyewa adalah pelanggan yang membuat pesanan melalui situs ini.
          </p>
          <h2 id="s2">2. Jenis sewa</h2>
          <p>
            Tersedia sewa dengan sopir dan sewa lepas kunci (tanpa batas kilometer). Untuk sewa dengan sopir, tujuan di
            luar Malang dan Batu dapat dikenakan biaya tambahan yang dikonfirmasi admin.
          </p>
          <h2 id="s3">3. Pembayaran</h2>
          <p>
            Pembayaran lewat Midtrans (QRIS dan virtual account) dengan batas waktu 1 jam. Pesanan yang tidak dibayar
            dalam 1 jam dibatalkan otomatis.
          </p>
          <h2 id="s4">4. Pembatalan dan refund</h2>
          <p>
            Pesanan yang belum dibayar dapat dibatalkan langsung. Pesanan yang sudah dibayar dapat diajukan pembatalan
            sampai H-1 dengan refund penuh.
          </p>
          <h2 id="s5">5. Jaminan</h2>
          <p>
            Sewa lepas kunci memerlukan jaminan point a sampai e sesuai domisili. Jaminan ditahan sampai tagihan lunas.
          </p>
          <h2 id="s6">6. Denda keterlambatan</h2>
          <p>Denda dihitung per hari sebesar harga sewa.</p>
          <h2 id="s7">7. Kondisi unit dan kerusakan</h2>
          <p>Unit diperiksa saat serah terima dan saat pengembalian.</p>
          <h2 id="s8">8. Tanggung jawab</h2>
          <p>Tilang dan kerusakan menjadi tanggung jawab penyewa.</p>
          <h2 id="s9">9. Antar-jemput dan wilayah</h2>
          <p>
            Jam operasional 07.00 sampai 21.00 setiap hari. Antar gratis sampai batas Tlogomas; di luar itu dikenakan
            biaya yang disepakati lewat WhatsApp.
          </p>
          <h2 id="s10">10. Perubahan ketentuan</h2>
          <p>Ketentuan dapat berubah. Versi terbaru selalu ada di halaman ini.</p>
        </div>
      </main>
    </>
  );
}
