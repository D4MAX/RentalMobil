import {
  CalendarCheck,
  CheckCircle,
  Clock,
  Hourglass,
  Key,
  Minus,
  Prohibit,
  WarningCircle,
  Wrench,
} from "@/components/ui/ikon";
import { st } from "@/lib/status";

// Ikon per jenis lencana (admin menampilkan ikon + teks supaya status tidak hanya dibedakan warna).
const IKON = {
  menunggu: Clock,
  pengajuan: Hourglass,
  segera: Clock,
  dikonfirmasi: CalendarCheck,
  tersedia: CheckCircle,
  aman: CheckCircle,
  berjalan: Key,
  disewa: Key,
  selesai: CheckCircle,
  netral: Minus,
  dibatalkan: Prohibit,
  perlu: WarningCircle,
  tagihan: WarningCircle,
  servis: Wrench,
};

function Ikon({ kelas }) {
  const I = IKON[String(kelas).split(" ")[0]];
  return I ? <I className="badge-ikon" size={14} weight="bold" aria-hidden="true" /> : null;
}

// Label status berwarna. Pakai status (kunci dari API) atau jenis + children untuk label bebas.
// label: teks dari API (label_status_tampilan); peringatan: tagihan tambahan belum lunas.
export default function Badge({ status, jenis, children, label, peringatan }) {
  if (status) {
    const kelas = peringatan ? "tagihan" : st(status).badge;
    return (
      <span className={`badge ${kelas}`}>
        <Ikon kelas={kelas} />
        {label || st(status).label}
      </span>
    );
  }
  return (
    <span className={`badge ${jenis}`}>
      <Ikon kelas={jenis} />
      {children}
    </span>
  );
}
