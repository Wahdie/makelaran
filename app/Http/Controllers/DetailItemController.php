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
 * dengan filter bulan/tahun, pencarian, pagination server-side, dan isolasi ketat per kode_toko.
 */
class DetailItemController extends Controller
{
    public function index(Request $request): View
    {
        $user = Auth::guard('makelaran')->user();
        $kodeToko = session('kode_toko') ?? $user?->kode_toko;

        if (! $kodeToko) {
            abort(403, 'Akses ditolak: Kode toko tidak ditemukan.');
        }

        $bulan = (int) $request->query('bulan', (int) date('m'));
        $tahun = (int) $request->query('tahun', (int) date('Y'));
        if ($bulan < 1 || $bulan > 12) {
            $bulan = (int) date('m');
        }
        if ($tahun < 2020 || $tahun > 2100) {
            $tahun = (int) date('Y');
        }

        $search = trim((string) $request->query('q', ''));
        $perPage = (int) $request->query('per_page', 25);
        if (! in_array($perPage, [15, 25, 50, 100], true)) {
            $perPage = 25;
        }

        $startDate = Carbon::createFromDate($tahun, $bulan, 1)->startOfMonth()->format('Y-m-d');
        $endDate = Carbon::createFromDate($tahun, $bulan, 1)->endOfMonth()->format('Y-m-d');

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

        $namaBulanList = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        $availableYears = range(max(2024, (int) date('Y') - 2), (int) date('Y') + 1);

        return view('detail-item.index', [
            'title' => 'Detail Item Penjualan',
            'items' => $items,
            'totals' => $totals,
            'bulan' => $bulan,
            'tahun' => $tahun,
            'search' => $search,
            'perPage' => $perPage,
            'namaBulanList' => $namaBulanList,
            'availableYears' => $availableYears,
        ]);
    }
}
