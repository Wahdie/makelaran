<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Tab Detail Item Penjualan pada halaman kasir/toko (A11).
 * Kolom identik dengan sheet "Detail Item Penjualan" (DetailItemPenjualanSheet),
 * dengan filter harian (default hari ini), rentang waktu, bulanan, pencarian,
 * pagination server-side, dan isolasi ketat per kode_toko.
 */
class DetailItemController extends Controller
{
    public const MODE_HARIAN = 'harian';

    public const MODE_RENTANG = 'rentang';

    public const MODE_BULANAN = 'bulanan';

    public function index(Request $request): View
    {
        $user = Auth::guard('makelaran')->user();
        $kodeToko = session('kode_toko') ?? $user?->kode_toko;

        if (! $kodeToko) {
            abort(403, 'Akses ditolak: Kode toko tidak ditemukan.');
        }

        $today = Carbon::today();
        $todayStr = $today->format('Y-m-d');

        $mode = $this->resolveFilterMode($request);

        $tanggal = $this->parseDateOrDefault($request->query('tanggal'), $todayStr);
        $tanggalMulai = $this->parseDateOrDefault($request->query('tanggal_mulai'), $today->copy()->startOfMonth()->format('Y-m-d'));
        $tanggalSelesai = $this->parseDateOrDefault($request->query('tanggal_selesai'), $todayStr);

        if ($tanggalMulai > $tanggalSelesai) {
            [$tanggalMulai, $tanggalSelesai] = [$tanggalSelesai, $tanggalMulai];
        }

        $bulan = (int) $request->query('bulan', (int) $today->format('m'));
        $tahun = (int) $request->query('tahun', (int) $today->format('Y'));
        if ($bulan < 1 || $bulan > 12) {
            $bulan = (int) $today->format('m');
        }
        if ($tahun < 2020 || $tahun > 2100) {
            $tahun = (int) $today->format('Y');
        }

        $search = trim((string) $request->query('q', ''));
        $perPage = (int) $request->query('per_page', 25);
        if (! in_array($perPage, [15, 25, 50, 100], true)) {
            $perPage = 25;
        }

        $namaBulanList = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        if ($mode === self::MODE_RENTANG) {
            $startDate = $tanggalMulai;
            $endDate = $tanggalSelesai;
            $exportBulan = (int) Carbon::parse($endDate)->format('m');
            $exportTahun = (int) Carbon::parse($endDate)->format('Y');
            $periodeLabel = $startDate === $endDate
                ? 'Tanggal '.$this->formatTanggalIndonesia($startDate, $namaBulanList)
                : 'Rentang '.$this->formatTanggalIndonesia($startDate, $namaBulanList).' s/d '.$this->formatTanggalIndonesia($endDate, $namaBulanList);
        } elseif ($mode === self::MODE_BULANAN) {
            $startDate = Carbon::createFromDate($tahun, $bulan, 1)->startOfMonth()->format('Y-m-d');
            $endDate = Carbon::createFromDate($tahun, $bulan, 1)->endOfMonth()->format('Y-m-d');
            $exportBulan = $bulan;
            $exportTahun = $tahun;
            $periodeLabel = 'Periode '.($namaBulanList[$bulan] ?? $bulan).' '.$tahun;
        } else {
            $startDate = $tanggal;
            $endDate = $tanggal;
            $exportBulan = (int) Carbon::parse($tanggal)->format('m');
            $exportTahun = (int) Carbon::parse($tanggal)->format('Y');
            $formattedDate = $this->formatTanggalIndonesia($tanggal, $namaBulanList);
            $periodeLabel = $tanggal === $todayStr
                ? 'Hari ini, '.$formattedDate
                : 'Tanggal '.$formattedDate;
        }

        // Single joined query pada db_makelaran tanpa N+1, terisolasi ketat oleh kode_toko login
        $baseQuery = DB::connection('db_makelaran')
            ->table('nota_item as ni')
            ->join('nota_penjualan as np', 'ni.nota_penjualan_id', '=', 'np.id')
            ->join('laporan_harian as lh', 'np.laporan_harian_id', '=', 'lh.id')
            ->where('lh.kode_toko', $kodeToko)
            ->whereBetween('lh.tanggal', [$startDate, $endDate]);

        if ($search !== '') {
            $like = '%'.$search.'%';
            $baseQuery->where(function ($q) use ($like) {
                $q->where('np.kode_nota', 'like', $like)
                    ->orWhere('ni.kode_barang', 'like', $like)
                    ->orWhere('ni.nama_barang', 'like', $like);
            });
        }

        // 1 query agregasi total keseluruhan untuk filter aktif (tanpa memuat seluruh baris)
        $totalsRow = (clone $baseQuery)->selectRaw('
            COUNT(ni.id) as total_rows,
            COALESCE(SUM(ni.qty), 0) as sum_qty,
            COALESCE(SUM(ni.total), 0) as sum_total
        ')->first();

        $totals = [
            'rows' => (int) ($totalsRow->total_rows ?? 0),
            'qty' => (float) ($totalsRow->sum_qty ?? 0),
            'total' => (float) ($totalsRow->sum_total ?? 0),
        ];

        $items = (clone $baseQuery)
            ->select([
                'ni.id',
                'lh.tanggal',
                'np.kode_nota',
                'ni.kode_barang',
                'ni.nama_barang',
                'ni.qty',
                'ni.harga_satuan',
                'ni.total',
            ])
            ->orderBy('lh.tanggal', 'asc')
            ->orderBy('ni.id', 'asc')
            ->paginate($perPage)
            ->withQueryString();

        $availableYears = range(max(2024, (int) $today->format('Y') - 2), (int) $today->format('Y') + 1);

        $isDefaultFilter = $mode === self::MODE_HARIAN
            && $tanggal === $todayStr
            && $search === ''
            && $perPage === 25;

        return view('detail-item.index', [
            'title' => 'Detail Item Penjualan',
            'items' => $items,
            'totals' => $totals,
            'mode' => $mode,
            'tanggal' => $tanggal,
            'tanggalMulai' => $tanggalMulai,
            'tanggalSelesai' => $tanggalSelesai,
            'today' => $todayStr,
            'bulan' => $bulan,
            'tahun' => $tahun,
            'exportBulan' => $exportBulan,
            'exportTahun' => $exportTahun,
            'periodeLabel' => $periodeLabel,
            'isDefaultFilter' => $isDefaultFilter,
            'search' => $search,
            'perPage' => $perPage,
            'namaBulanList' => $namaBulanList,
            'availableYears' => $availableYears,
        ]);
    }

    protected function resolveFilterMode(Request $request): string
    {
        $requestedMode = strtolower(trim((string) $request->query('mode', '')));
        if (in_array($requestedMode, [self::MODE_HARIAN, self::MODE_RENTANG, self::MODE_BULANAN], true)) {
            return $requestedMode;
        }

        if ($request->filled('tanggal_mulai') || $request->filled('tanggal_selesai')) {
            return self::MODE_RENTANG;
        }

        if ($request->filled('tanggal')) {
            return self::MODE_HARIAN;
        }

        if ($request->filled('bulan') || $request->filled('tahun')) {
            return self::MODE_BULANAN;
        }

        return self::MODE_HARIAN;
    }

    protected function parseDateOrDefault(mixed $raw, string $default): string
    {
        $value = trim((string) ($raw ?? ''));
        if ($value === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return $default;
        }

        try {
            $parsed = Carbon::createFromFormat('Y-m-d', $value);

            return ($parsed && $parsed->format('Y-m-d') === $value) ? $value : $default;
        } catch (\Throwable) {
            return $default;
        }
    }

    /**
     * @param  array<int, string>  $namaBulanList
     */
    protected function formatTanggalIndonesia(string $ymd, array $namaBulanList): string
    {
        $date = Carbon::parse($ymd);
        $bulanNama = $namaBulanList[(int) $date->format('n')] ?? $date->format('m');

        return $date->format('d').' '.$bulanNama.' '.$date->format('Y');
    }
}
