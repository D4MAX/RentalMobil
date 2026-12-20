<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// DANA: Get Status Midtrans hanya menerima transaction_id (bukan order_id). Disimpan setelah diverifikasi Midtrans
// agar sinkron pembayaran berikutnya tetap bisa menanyakan statusnya tanpa webhook.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pembayaran', function (Blueprint $t) {
            $t->string('transaction_id_midtrans', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pembayaran', function (Blueprint $t) {
            $t->dropColumn('transaction_id_midtrans');
        });
    }
};
