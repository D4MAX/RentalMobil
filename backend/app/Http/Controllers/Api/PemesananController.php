<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\AjukanPembatalanRequest;
use App\Exceptions\ApiException;
use App\Http\Requests\Api\PemesananRequest;
use App\Http\Requests\Api\PerpanjangRequest;
use App\Http\Requests\Api\ReviewRequest;
use App\Http\Resources\PemesananUserResource;
use App\Models\Pemesanan;
use App\Services\DokumenPdfService;
use App\Services\MidtransWebhookService;
use App\Services\PemesananService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PemesananController extends Controller
{
    private const TAB = [
        'berlangsung' => ['menunggu_pembayaran', 'dikonfirmasi', 'berjalan', 'pengajuan_pembatalan'],
        'riwayat' => ['selesai', 'dibatalkan'],
    ];

    public function __construct(private PemesananService $pemesanan) {}

    public function store(PemesananRequest $request): JsonResponse
    {
        $akun = $request->user();

        return response()->json(['data' => $this->pemesanan->buat($akun, $akun->pelanggan, $request->validated())], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $d = $request->validate([
            'tab' => ['nullable', 'in:berlangsung,riwayat'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $hasil = Pemesanan::query()
            ->where('id_pelanggan', $request->user()->pelanggan->id_pelanggan)
            ->when($d['tab'] ?? null, fn ($q, $tab) => $q->whereIn('status', self::TAB[$tab]))
            ->with(['tipe:id_tipe,nama,tahun', 'review:id_review,id_pemesanan', 'pembayaran'])
            ->orderByDesc('id_pemesanan')
            ->paginate($d['per_page'] ?? 10, ['*'], 'page', $d['page'] ?? 1);

        return response()->json([
            'data' => PemesananUserResource::collection($hasil->getCollection())->resolve(),
            'meta' => ['page' => $hasil->currentPage(), 'per_page' => $hasil->perPage(), 'total' => $hasil->total()],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $pemesanan = Pemesanan::query()
            ->where('id_pelanggan', $request->user()->pelanggan->id_pelanggan) // milik sendiri; selain itu 404
            ->with(['tipe:id_tipe,nama,tahun', 'review:id_review,id_pemesanan,rating,komentar,tgl_review', 'kendaraan:id_kendaraan,plat_nomor', 'pembayaran'])
            ->findOrFail($id);

        return response()->json(['data' => PemesananUserResource::detail($pemesanan)->resolve()]);
    }

    /** Cadangan webhook Midtrans: tanya status pembayaran yang menunggu, terapkan, lalu kirim detail terbaru (bentuk GET detail). */
    public function sinkronPembayaran(Request $request, int $id, MidtransWebhookService $midtrans): JsonResponse
    {
        Pemesanan::query()->where('id_pelanggan', $request->user()->pelanggan->id_pelanggan)->findOrFail($id); // milik sendiri; selain itu 404
        // transaction_id dari callback Snap (wajib untuk DANA); kebenarannya diverifikasi ke Midtrans, bukan dipercaya
        $d = $request->validate(['transaction_id' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9-]+$/']], [
            'transaction_id.string' => 'transaction_id harus berupa teks',
            'transaction_id.max' => 'transaction_id maksimal 64 karakter',
            'transaction_id.regex' => 'transaction_id hanya boleh berisi huruf, angka, dan tanda hubung',
        ]);
        $terjawab = $midtrans->sinkronPesanan($id, $d['transaction_id'] ?? null);

        return response()->json($this->show($request, $id)->getData(true) + ['meta' => ['midtrans_terjangkau' => $terjawab]]);
    }

    public function bayar(Request $request, int $id): JsonResponse
    {
        $akun = $request->user();

        return response()->json(['data' => $this->pemesanan->bayarLagi($akun, $akun->pelanggan, $id)]);
    }

    public function perpanjang(PerpanjangRequest $request, int $id): JsonResponse
    {
        $akun = $request->user();

        return response()->json(['data' => $this->pemesanan->perpanjang($akun, $akun->pelanggan, $id, (int) $request->validated('tambah_hari'))], 201);
    }

    public function bayarPerpanjangan(Request $request, int $id): JsonResponse
    {
        $akun = $request->user();

        return response()->json(['data' => $this->pemesanan->bayarLagiPerpanjangan($akun, $akun->pelanggan, $id)]);
    }

    public function batalkan(Request $request, int $id): JsonResponse
    {
        $akun = $request->user();

        return response()->json(['data' => $this->pemesanan->batalkan($akun, $akun->pelanggan, $id)]);
    }

    public function ajukanPembatalan(AjukanPembatalanRequest $request, int $id): JsonResponse
    {
        $akun = $request->user();

        return response()->json(['data' => $this->pemesanan->ajukanPembatalan($akun, $akun->pelanggan, $id, $request->validated())]);
    }

    /** Nota PDF: dikonfirmasi ke atas (sama dengan tombol bisa_unduh_nota). */
    public function nota(Request $request, int $id, DokumenPdfService $dokumen)
    {
        $pemesanan = Pemesanan::query()->where('id_pelanggan', $request->user()->pelanggan->id_pelanggan)->findOrFail($id);
        if (! $pemesanan->aksiUser()['bisa_unduh_nota']) {
            throw new ApiException('Pesanan belum dibayar', 'STATUS_TIDAK_VALID');
        }

        return response($dokumen->nota($pemesanan), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="nota-'.$pemesanan->nomor.'.pdf"',
        ]);
    }

    public function review(ReviewRequest $request, int $id): JsonResponse
    {
        $akun = $request->user();

        return response()->json(['data' => $this->pemesanan->beriReview($akun, $akun->pelanggan, $id, $request->validated())], 201);
    }
}
