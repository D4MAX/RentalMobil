<?php

namespace App\Services\Pembayaran;

/** Penerbit tagihan dan refund online. Implementasi: Midtrans asli atau gateway palsu (lokal dan testing). */
interface PembayaranGateway
{
    /**
     * @param  array{nama: string, email: string, no_hp: ?string}  $pembeli
     * @param  int  $kedaluwarsaMenit  masa berlaku token; harus berakhir sekitar batas_pembayaran pesanan
     * @param  string  $urlSelesai  halaman FE tujuan pengalihan setelah bayar (callbacks.finish; Midtrans menambah order_id, status_code, transaction_status)
     *
     * @throws \Throwable bila tagihan gagal diterbitkan
     */
    public function buatTransaksi(string $orderId, int $jumlah, array $pembeli, int $kedaluwarsaMenit, string $urlSelesai): TransaksiPembayaran;

    /**
     * Refund penuh pembayaran yang sudah lunas. Hanya channel di Pembayaran::CHANNEL_REFUND_MIDTRANS.
     *
     * @throws \Throwable bila refund ditolak atau gateway tidak terjangkau
     */
    public function refund(string $orderId, int $jumlah, string $alasan): void;

    /**
     * Batalkan transaksi yang belum dibayar agar tidak bisa dibayar lagi (best effort: pemanggil mengabaikan galatnya).
     *
     * @throws \Throwable
     */
    public function batalkanTransaksi(string $orderId): void;

    /**
     * Status transaksi terkini dalam bentuk yang sama dengan notifikasi webhook (order_id, transaction_status, gross_amount,
     * payment_type, fraud_status). null = belum ada transaksi (pelanggan belum memilih metode bayar).
     *
     * @throws \Throwable bila gateway tidak terjangkau atau menjawab galat
     */
    public function statusTransaksi(string $orderId): ?array;
}
