<?php

namespace Tests\Unit;

use App\Models\LaporanHarian;
use PHPUnit\Framework\TestCase;

class LaporanHarianFormulaTest extends TestCase
{
    public function test_hitung_ringkasan_dari_komponen_saat_laba(): void
    {
        $hasil = LaporanHarian::hitungRingkasanDariKomponen(
            saldoAwal: 1_000_000,
            pinjamModalKasir: 200_000,
            tambahanModal: 300_000,
            totalPembelian: 450_000,
            totalPenjualan: 600_000,
            setorLabaMkl: 100_000,
            setorModalMkl: 50_000,
            pembulatan: 5_000
        );

        $this->assertSame(450_000.0, $hasil['total_pembelian']);
        $this->assertSame(600_000.0, $hasil['total_penjualan']);
        $this->assertSame(150_000.0, $hasil['laba_rugi']);
        $this->assertSame(150_000.0, $hasil['laba']);
        $this->assertSame(0.0, $hasil['rugi']);
        // 1.000.000 + 300.000 + 200.000 + 150.000 - 0 - 100.000 - 50.000 + 5.000 = 1.505.000
        $this->assertSame(1_505_000.0, $hasil['saldo_akhir']);
    }

    public function test_hitung_ringkasan_dari_komponen_saat_rugi_dan_pembulatan_negatif(): void
    {
        $hasil = LaporanHarian::hitungRingkasanDariKomponen(
            saldoAwal: 500_000,
            pinjamModalKasir: 0,
            tambahanModal: 100_000,
            totalPembelian: 400_000,
            totalPenjualan: 325_000,
            setorLabaMkl: 0,
            setorModalMkl: 25_000,
            pembulatan: -2_500
        );

        $this->assertSame(-75_000.0, $hasil['laba_rugi']);
        $this->assertSame(0.0, $hasil['laba']);
        $this->assertSame(75_000.0, $hasil['rugi']);
        // 500.000 + 100.000 + 0 + 0 - 75.000 - 0 - 25.000 - 2.500 = 497.500
        $this->assertSame(497_500.0, $hasil['saldo_akhir']);
    }

    public function test_hitung_ringkasan_dengan_total_pada_model_identik_dengan_method_statis(): void
    {
        $laporan = new LaporanHarian([
            'saldo_awal' => 750_000,
            'pinjam_modal_kasir' => 150_000,
            'tambahan_modal' => 50_000,
            'setor_laba_mkl' => 40_000,
            'setor_modal_mkl' => 10_000,
            'pembulatan' => 1_000,
        ]);

        $ringkasan = $laporan->hitungRingkasanDenganTotal(200_000, 350_000);

        $this->assertSame(150_000.0, $ringkasan['laba_rugi']);
        $this->assertSame(1_051_000.0, $ringkasan['saldo_akhir']);
        $this->assertSame(
            $ringkasan['saldo_akhir'],
            $laporan->hitungSaldoAkhirDenganTotal(200_000, 350_000)
        );
    }
}
