// Kerangka (skeleton) saat data dimuat: tinggi tetap, hanya berdenyut (opacity) supaya tidak ada layout shift.
export default function Rangka({ label = "Memuat", kotak = 0, baris = 4, polos = false, kartu = false }) {
  return (
    <div className={kartu ? "rangka rangka-kartu" : "rangka"} role="status" aria-label={label}>
      {kotak > 0 && (
        <div className="rangka-kotak">
          {Array.from({ length: kotak }, (_, i) => (
            <i key={i} />
          ))}
        </div>
      )}
      <div className={polos ? "rangka-baris" : "kartu rangka-baris"}>
        {Array.from({ length: baris }, (_, i) => (
          <i key={i} />
        ))}
      </div>
    </div>
  );
}
