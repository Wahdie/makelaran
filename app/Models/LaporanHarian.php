<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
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
        'hq_approved_at',
        'hq_approved_by',
        'hq_approved_name',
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
        'hq_approved_at' => 'datetime',
        'hq_approved_by' => 'integer',
    ];

    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }

    public function isOpen(): bool
    {
        return $this->status !== 'closed';
    }

    public function isHqApproved(): bool
    {
        return ! empty($this->hq_approved_at);
    }

    public function statusLabel(): string
    {
        if ($this->isHqApproved()) {
            return 'Laporan Selesai';
        }

        if ($this->isClosed() && $this->hasSetorLaba() && ! $this->isSetorLabaApproved()) {
            return 'Menunggu Area Manager';
        }

        return $this->isClosed() ? 'Tutup Laporan' : 'Open';
    }

    /**
     * Cek apakah laporan harian ini memiliki transaksi finansial apa pun
     * (pembelian aktif, nota penjualan, pinjam/tambah modal, setor laba/modal, atau pembulatan).
     * Digunakan untuk menentukan aturan persetujuan Tutup Laporan:
     * - Ada transaksi: WAJIB Kepala Toko.
     * - Nihil transaksi: Kepala Toko ATAU Deputy berizin (`approve_lap = 1`).
     */
    public function hasAnyTransaction(): bool
    {
        $hasPembelian = $this->relationLoaded('pembelian')
            ? $this->pembelian->isNotEmpty()
            : $this->pembelian()->exists();

        if ($hasPembelian) {
            return true;
        }

        $hasNota = $this->relationLoaded('notaPenjualan')
            ? $this->notaPenjualan->isNotEmpty()
            : $this->notaPenjualan()->exists();

        if ($hasNota) {
            return true;
        }

        return abs((float) $this->pinjam_modal_kasir) > 0.0001
            || abs((float) $this->tambahan_modal) > 0.0001
            || abs((float) $this->setor_laba_mkl) > 0.0001
            || abs((float) $this->setor_modal_mkl) > 0.0001
            || abs((float) $this->pembulatan) > 0.0001;
    }

    public function hasSetorLaba(): bool
    {
        return abs((float) $this->setor_laba_mkl) > 0.0001;
    }

    public function isSetorLabaApproved(): bool
    {
        $approval = $this->relationLoaded('setoranLabaApproval')
            ? $this->getRelation('setoranLabaApproval')
            : $this->setoranLabaApproval()->first();

        return $approval instanceof SetoranLabaApproval && $approval->isApproved();
    }

    public function isSetorLabaRejected(): bool
    {
        $approval = $this->relationLoaded('setoranLabaApproval')
            ? $this->getRelation('setoranLabaApproval')
            : $this->setoranLabaApproval()->first();

        return $approval instanceof SetoranLabaApproval && $approval->isRejected();
    }

    public function isSetorLabaPending(): bool
    {
        if (! $this->hasSetorLaba()) {
            return false;
        }

        $approval = $this->relationLoaded('setoranLabaApproval')
            ? $this->getRelation('setoranLabaApproval')
            : $this->setoranLabaApproval()->first();

        return ! ($approval instanceof SetoranLabaApproval);
    }

    /**
     * Status approval Setor Laba: 'none' | 'pending' | 'approved' | 'rejected'.
     */
    public function setorLabaApprovalStatus(): string
    {
        $approval = $this->relationLoaded('setoranLabaApproval')
            ? $this->getRelation('setoranLabaApproval')
            : $this->setoranLabaApproval()->first();

        if ($approval instanceof SetoranLabaApproval) {
            return (string) $approval->status;
        }

        return $this->hasSetorLaba() ? 'pending' : 'none';
    }

    public function setoranLabaApproval(): HasOne
    {
        return $this->hasOne(SetoranLabaApproval::class, 'laporan_harian_id');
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
     * Rumus murni tunggal (single source of truth) untuk menghitung Laba/Rugi dan Saldo Akhir
     * dari komponen keuangan laporan harian.
     *
     * Saldo Akhir = Saldo Awal + Tambahan Modal + Pinjam Modal Kasir + Laba - Rugi
     *               - Setor Laba - Setor Modal + Pembulatan
     *
     * @return array{
     *     total_pembelian: float,
     *     total_penjualan: float,
     *     laba_rugi: float,
     *     laba: float,
     *     rugi: float,
     *     saldo_akhir: float
     * }
     */
    public static function hitungRingkasanDariKomponen(
        float $saldoAwal,
        float $pinjamModalKasir,
        float $tambahanModal,
        float $totalPembelian,
        float $totalPenjualan,
        float $setorLabaMkl,
        float $setorModalMkl,
        float $pembulatan
    ): array {
        $labaRugi = $totalPenjualan - $totalPembelian;
        $laba = max(0.0, $labaRugi);
        $rugi = max(0.0, -$labaRugi);

        $saldoAkhir = $saldoAwal
            + $tambahanModal
            + $pinjamModalKasir
            + $laba
            - $rugi
            - $setorLabaMkl
            - $setorModalMkl
            + $pembulatan;

        return [
            'total_pembelian' => $totalPembelian,
            'total_penjualan' => $totalPenjualan,
            'laba_rugi' => $labaRugi,
            'laba' => $laba,
            'rugi' => $rugi,
            'saldo_akhir' => $saldoAkhir,
        ];
    }

    /**
     * Hitung ringkasan keuangan model ini memakai total pembelian & penjualan yang sudah diagregasi
     * (menghindari query tambahan / N+1 pada rekap dan dashboard).
     *
     * @return array{
     *     total_pembelian: float,
     *     total_penjualan: float,
     *     laba_rugi: float,
     *     laba: float,
     *     rugi: float,
     *     saldo_akhir: float
     * }
     */
    public function hitungRingkasanDenganTotal(float $totalPembelian, float $totalPenjualan): array
    {
        return self::hitungRingkasanDariKomponen(
            (float) $this->saldo_awal,
            (float) $this->pinjam_modal_kasir,
            (float) $this->tambahan_modal,
            $totalPembelian,
            $totalPenjualan,
            (float) $this->setor_laba_mkl,
            (float) $this->setor_modal_mkl,
            (float) $this->pembulatan
        );
    }

    /**
     * Hitung saldo akhir memakai total pembelian & penjualan yang sudah diagregasi.
     */
    public function hitungSaldoAkhirDenganTotal(float $totalPembelian, float $totalPenjualan): float
    {
        return $this->hitungRingkasanDenganTotal($totalPembelian, $totalPenjualan)['saldo_akhir'];
    }

    /**
     * Hitung saldo akhir sebuah record laporan harian.
     * Rumus mengacu pada single source of truth hitungRingkasanDariKomponen().
     */
    public function hitungSaldoAkhir(): float
    {
        return $this->hitungSaldoAkhirDenganTotal(
            $this->hitungTotalPembelian(),
            $this->hitungTotalPenjualan()
        );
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
