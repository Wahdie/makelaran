<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class LaporanHarian extends Model
{
    use HasFactory;

    protected $connection = 'db_makelaran';

    protected $table = 'laporan_harian';

    protected $fillable = [
        'tanggal',
        'saldo_awal',
        'pinjam_modal_kasir',
        'tambahan_modal',
        'setor_laba_mkl',
        'setor_modal_mkl',
        'pembulatan',
        'kode_toko',
        'created_by',
        'status',
        'kasir_verified_at',
        'kasir_verified_nip',
        'kasir_verified_name',
        'closed_at',
        'closed_by_nip',
        'closed_by_name',
        'closing_notes',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'saldo_awal' => 'decimal:2',
        'pinjam_modal_kasir' => 'decimal:2',
        'tambahan_modal' => 'decimal:2',
        'setor_laba_mkl' => 'decimal:2',
        'setor_modal_mkl' => 'decimal:2',
        'pembulatan' => 'decimal:2',
        'kasir_verified_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }

    public function isOpen(): bool
    {
        return $this->status !== 'closed';
    }

    public function isKasirVerified(): bool
    {
        return ! empty($this->kasir_verified_at);
    }

    public function pembelian(): HasMany
    {
        return $this->hasMany(Pembelian::class, 'laporan_harian_id');
    }

    public function notaPenjualan(): HasMany
    {
        return $this->hasMany(NotaPenjualan::class, 'laporan_harian_id');
    }

    /**
     * Hitung total harga pembelian untuk laporan harian ini.
     */
    public function hitungTotalPembelian(): float
    {
        return (float) $this->pembelian()->sum('harga_total');
    }

    /**
     * Hitung total penjualan dari seluruh nota untuk laporan harian ini.
     */
    public function hitungTotalPenjualan(): float
    {
        return (float) DB::connection('db_makelaran')
            ->table('nota_item')
            ->join('nota_penjualan', 'nota_item.nota_penjualan_id', '=', 'nota_penjualan.id')
            ->where('nota_penjualan.laporan_harian_id', $this->id)
            ->sum('nota_item.total');
    }

    /**
     * Hitung laba/rugi penjualan (total jual - total beli).
     */
    public function hitungLabaRugi(): float
    {
        return $this->hitungTotalPenjualan() - $this->hitungTotalPembelian();
    }

    /**
     * Hitung saldo akhir sebuah record laporan harian.
     * Rumus: Saldo Awal + Tambahan Modal + Pinjam Modal Kasir + Laba - Rugi - Setor Laba - Setor Modal + Pembulatan
     */
    public function hitungSaldoAkhir(): float
    {
        $labaRugi = $this->hitungLabaRugi();
        $laba = max(0, $labaRugi);
        $rugi = max(0, -$labaRugi);

        return (float) $this->saldo_awal
            + (float) $this->tambahan_modal
            + (float) $this->pinjam_modal_kasir
            + $laba
            - $rugi
            - (float) $this->setor_laba_mkl
            - (float) $this->setor_modal_mkl
            + (float) $this->pembulatan;
    }

    /**
     * Rekalkulasi saldo berjalan secara berantai (rolling balance) dalam batas bulan berjalan (Monthly Cut-Off).
     */
    public static function recalculateCascadeSaldo(string|Carbon $startDate, string $kodeToko): void
    {
        $startCarbon = is_string($startDate) ? Carbon::parse($startDate) : $startDate->copy();
        $startStr = $startCarbon->format('Y-m-d');
        $startOfMonthStr = $startCarbon->copy()->startOfMonth()->format('Y-m-d');
        $endOfMonthStr = $startCarbon->copy()->endOfMonth()->format('Y-m-d');

        // Cari record terakhir sebelum $startStr dalam bulan yang sama untuk menentukan titik saldo awal
        $prevLaporan = self::where('kode_toko', $kodeToko)
            ->where('tanggal', '<', $startStr)
            ->where('tanggal', '>=', $startOfMonthStr)
            ->orderByDesc('tanggal')
            ->first();

        $runningSaldo = $prevLaporan ? $prevLaporan->hitungSaldoAkhir() : null;

        // Skema Monthly Cut-Off: batas rekalkulasi cascade hanya sampai akhir bulan berjalan
        $laporans = self::where('kode_toko', $kodeToko)
            ->whereBetween('tanggal', [$startStr, $endOfMonthStr])
            ->orderBy('tanggal', 'asc')
            ->get();

        foreach ($laporans as $index => $lap) {
            if ($index === 0 && $runningSaldo === null) {
                $runningSaldo = (float) $lap->saldo_awal;
            } elseif ($runningSaldo !== null && (float) $lap->saldo_awal !== (float) $runningSaldo) {
                $lap->update(['saldo_awal' => $runningSaldo]);
            }

            $runningSaldo = $lap->hitungSaldoAkhir();
        }
    }
}
