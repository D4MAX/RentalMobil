import { Star } from "@/components/ui/ikon";

// Bintang rating: terisi = fill, kosong = regular (sama dengan kartu katalog).
export default function Bintang({ n }) {
  return (
    <div className="bintang" role="img" aria-label={`${n} dari 5`}>
      {[1, 2, 3, 4, 5].map((i) => (
        <Star key={i} size={24} weight={i <= n ? "fill" : "regular"} aria-hidden="true" />
      ))}
    </div>
  );
}
