/**
 * Transmisi yang bisa dipesan. jenis = dengan_sopir | lepas_kunci, sama dengan awalan field tarif di katalog.
 * BE mengirim null bila tarifnya kosong atau unitnya habis pada tanggal terpilih (tanpa tanggal: tidak punya unit aktif).
 */
export function transmisiBisaDipesan(tipe, jenis) {
  return ["manual", "matic"].filter((t) => tarifTransmisi(tipe, jenis, t) != null);
}

/** Tarif per hari jenis sewa dan transmisi itu; null atau undefined = tidak bisa dipesan. */
export function tarifTransmisi(tipe, jenis, transmisi) {
  return tipe?.tarif[`${jenis}_${transmisi}`];
}
