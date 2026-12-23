// Isian nomor WhatsApp: hanya angka, aturan sama dengan no_hp di RegisterRequest dan ProfilRequest BE.
const MAKS_ANGKA = 15; // 62 + 8 + 12 angka
const bersihkan = (s) =>
  String(s || "")
    .replace(/\D/g, "")
    .slice(0, MAKS_ANGKA);

export default function InputWa({ defaultValue, ...props }) {
  // Tanpa atribut maxLength: browser memotong tempelan "+62 812-..." sebelum tanda bacanya sempat dibuang.
  function saring(e) {
    const bersih = bersihkan(e.currentTarget.value);
    if (bersih !== e.currentTarget.value) e.currentTarget.value = bersih;
  }
  return (
    <input
      name="no_hp"
      type="tel"
      inputMode="numeric"
      required
      pattern="(62|0)8[1-9][0-9]{6,11}"
      title="Nomor Indonesia, hanya angka, diawali 08 atau 62"
      defaultValue={bersihkan(defaultValue)}
      onInput={saring}
      {...props}
    />
  );
}
