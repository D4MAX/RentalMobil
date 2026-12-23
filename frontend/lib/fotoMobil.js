/** Batas foto galeri per tipe (sama dengan rental.maks_foto_tipe di BE); thumbnail terpisah dan tidak dihitung. */
export const MAKS_FOTO_GALERI = 5;

// Foto bawaan tampilan, dipakai bila tipe mobil belum punya foto di back-end.
const GAMBAR = {
  ds: [
    "alphard-2022",
    "avanza-2022",
    "avanza-2024",
    "brio",
    "fortuner-vrz",
    "grand-innova",
    "hiace-commuter",
    "hiace-premio-luxury",
    "hiace-premio",
    "innova-reborn",
    "innova-venturer",
    "rush-trd",
    "xl7",
    "zenix-g",
    "zenix-q",
    "zenix-v",
  ],
  ts: [
    "avanza-2022",
    "avanza-2024-manual",
    "avanza-2024-matic",
    "brio",
    "rush-trd",
    "xenia-2018",
    "xl7",
    "zenix-reborn-manual",
    "zenix-reborn-matic",
  ],
};

function slugLokal(nama, jenis, transmisi) {
  const s = String(nama || "")
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-|-$/g, "");
  const urut = jenis === "lepas_kunci" ? ["ts", "ds"] : ["ds", "ts"];
  for (const awalan of urut) {
    const cocok = GAMBAR[awalan].filter((x) => x === s || x.startsWith(s + "-"));
    if (!cocok.length) continue;
    const pas = transmisi && cocok.find((x) => x.includes(transmisi));
    return `${awalan}-${pas || cocok[0]}`;
  }
  return null;
}

/** Foto kartu katalog: thumbnail dari API (cadangan foto pertama), atau gambar bawaan. */
export function fotoKartu(tipe, jenis, transmisi) {
  if (tipe.thumbnail) return tipe.thumbnail;
  if (tipe.foto?.length) return fotoUrl(tipe.foto[0]);
  const s = slugLokal(tipe.nama, jenis, transmisi);
  return s ? `/img/mobil/${s}.png` : "/img/logo.png";
}

/** Galeri halaman pesan: galeri dari API (maks MAKS_FOTO_GALERI, tanpa thumbnail), bila kosong thumbnail saja, atau foto bawaan. */
export function fotoGaleri(tipe, jenis, transmisi) {
  const api = tipe.galeri?.length ? tipe.galeri : tipe.foto;
  if (api?.length) return api.slice(0, MAKS_FOTO_GALERI).map(fotoUrl);
  if (tipe.thumbnail) return [tipe.thumbnail];
  const s = slugLokal(tipe.nama, jenis, transmisi);
  if (!s) return ["/img/logo.png"];
  return [1, 2, 3, 4].map((n) => `/img/mobil/foto/${s}-${n}.jpg`);
}

// API bisa mengirim string URL atau objek { id, url }
export function fotoUrl(f) {
  return typeof f === "string" ? f : f?.url;
}
