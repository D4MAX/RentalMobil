<?php

namespace Tests\Feature;

use App\Exceptions\ApiException;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** ApiException 4xx dicatat warning tanpa stacktrace; 5xx tetap ERROR dengan exception (stacktrace). */
class LogApiExceptionTest extends TestCase
{
    public function test_4xx_warning_tanpa_stacktrace(): void
    {
        Log::spy();
        report(new ApiException('Total biaya melebihi batas', 'TOTAL_MELEBIHI_BATAS', 422));

        Log::shouldHaveReceived('warning')->once()->with('Total biaya melebihi batas', ['code' => 'TOTAL_MELEBIHI_BATAS', 'status' => 422]);
        Log::shouldNotHaveReceived('error');
    }

    public function test_5xx_tetap_error_dengan_exception(): void
    {
        Log::spy();
        $e = new ApiException('Tagihan pembayaran gagal dibuat, coba lagi', 'PEMBAYARAN_GAGAL', 502);
        report($e);

        Log::shouldHaveReceived('error')->once()->withArgs(fn ($pesan, $konteks) => ($konteks['exception'] ?? null) === $e);
        Log::shouldNotHaveReceived('warning');
    }
}
