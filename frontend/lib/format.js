// Format tampilan yang dipakai banyak halaman.

/** 2400000 -> "Rp 2.400.000" */
export function rupiah(n) {
  return "Rp " + Number(n || 0).toLocaleString("id-ID");
}

const BULAN = [
  "Januari",
  "Februari",
  "Maret",
  "April",
  "Mei",
  "Juni",
  "Juli",
  "Agustus",
  "September",
  "Oktober",
  "November",
  "Desember",
];

/** "2026-11-10" -> "10 November 2026" (pendek: "10 Nov 2026") */
export function tanggal(iso, pendek = false) {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso || "");
  if (!m) return iso || "";
  const b = BULAN[+m[2] - 1];
  return `${+m[3]} ${pendek ? b.slice(0, 3) : b} ${m[1]}`;
}

/** "2026-11-10T14:30:00+07:00" -> "10 Nov 2026, 14.30" */
export function tanggalJam(iso) {
  if (!iso) return "";
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  const j = String(d.getHours()).padStart(2, "0") + "." + String(d.getMinutes()).padStart(2, "0");
  return `${tanggal(isoTanggal(d), true)}, ${j}`;
}

export function isoTanggal(d) {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
}

/** Tanggal hari ini (WIB) + n hari dalam format YYYY-MM-DD. */
export function tambahHari(n, dari) {
  // tanpa `dari`: "hari ini" menurut Asia/Jakarta, bukan zona perangkat atau UTC
  const d = new Date((dari || new Date().toLocaleDateString("en-CA", { timeZone: "Asia/Jakarta" })) + "T12:00:00");
  d.setDate(d.getDate() + n);
  return isoTanggal(d);
}

/** Jam WIB sekarang + n menit, "HH:MM" (dibatasi 23:59 agar tidak melompat ke hari berikutnya). */
export function jamWib(n = 0) {
  const [h, m] = new Date()
    .toLocaleTimeString("en-GB", { timeZone: "Asia/Jakarta", hour: "2-digit", minute: "2-digit", hourCycle: "h23" })
    .split(":");
  const t = Math.min(+h * 60 + +m + n, 23 * 60 + 59);
  return `${String(Math.floor(t / 60)).padStart(2, "0")}:${String(t % 60).padStart(2, "0")}`;
}

export function inisial(nama) {
  return String(nama || "?")
    .trim()
    .split(/\s+/)
    .slice(0, 2)
    .map((k) => k.charAt(0))
    .join("")
    .toUpperCase();
}

/**
 * Baris rincian sewa [uraian, nominal]. total_biaya dan durasi sudah termasuk perpanjangan yang lunas,
 * jadi tarif harian tetap total/durasi dan sewa awal dipisah dari baris perpanjangan.
 */
export function barisSewa(d) {
  const tarif = rupiah(Math.round(d.total_biaya / d.durasi));
  const hari = d.perpanjangan?.jumlah_hari || 0;
  const baris = [[`Sewa ${tarif} × ${d.durasi - hari} hari`, d.total_biaya - (hari ? d.perpanjangan.biaya : 0)]];
  if (hari) baris.push([`Perpanjangan ${tarif} × ${hari} hari`, d.perpanjangan.biaya]);
  return baris;
}

/** Nama mobil untuk tampilan: "Xpander 2022", atau nama saja bila tahun kosong. */
export function namaTipe(t) {
  return t.tahun ? `${t.nama} ${t.tahun}` : t.nama;
}
