<?php

namespace App\Http\Controllers\Admin;

use App\Exports\LaporanMakelaranExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminReportFilterRequest;
use App\Models\Pembelian;
use App\Services\Admin\AdminAuditLogger;
use App\Services\Admin\AdminReportQueryService;
use App\Services\Admin\StoreAreaService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

class LaporanController extends Controller
{
    public function __construct(
        protected StoreAreaService $storeAreaService,
        protected AdminReportQueryService $queryService,
        protected AdminAuditLogger $auditLogger
    ) {}

    /**
     * Daftar laporan harian lintas toko (/admin/laporan).
     */
    public function index(AdminReportFilterRequest $request): View
    {
        $filters = $request->resolvedFilters();
        $result = $this->queryService->getPaginatedLaporan($filters);

        return view('admin.laporan.index', [
            'title' => 'Laporan Harian Lintas Toko',
            'filters' => $filters,
            'areas' => $this->storeAreaService->getActiveAreas(),
            'allStores' => $this->storeAreaService->getActiveRetailStores(),
            'paginator' => $result['paginator'],
            'pageTotals' => $result['page_totals'],
            'overallTotals' => $result['overall_totals'],
        ]);
    }

    /**
     * Endpoint JSON DataTables server-side untuk tabel Laporan Harian (/admin/laporan/data).
     */
    public function data(AdminReportFilterRequest $request): JsonResponse
    {
        $filters = $request->resolvedFilters();

        $draw = max(1, (int) $request->query('draw', 1));
        $start = max(0, (int) $request->query('start', 0));
        $length = (int) $request->query('length', $filters['per_page']);
        $length = $length <= 0 ? 25 : min(100, $length);

        $search = trim((string) data_get($request->query('search'), 'value', ''));
        $orderColIdx = (int) data_get($request->query('order'), '0.column', 0);
        $orderDir = strtolower((string) data_get($request->query('order'), '0.dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $columnSortMap = [
            0 => 'tanggal',
            1 => 'kode_toko',
            2 => 'kode_toko',
            3 => 'saldo_awal',
            4 => 'pinjam_modal_kasir',
            5 => 'tambahan_modal',
            6 => 'total_pembelian',
            7 => 'total_penjualan',
            8 => 'laba_rugi',
            9 => 'setor_laba_mkl',
            10 => 'setor_modal_mkl',
            11 => 'pembulatan',
            12 => 'saldo_akhir',
            13 => 'status',
            14 => 'tanggal',
        ];

        $filters['sort'] = $columnSortMap[$orderColIdx] ?? 'tanggal';
        $filters['dir'] = $orderDir;

        $payload = $this->queryService->getLaporanDataTable($filters, $start, $length, $search, $draw);

        return response()->json($payload);
    }

    /**
     * Detail baca-saja satu laporan harian (/admin/laporan/{id}).
     */
    public function show(int|string $id): View
    {
        $detail = $this->queryService->getLaporanDetail($id);

        if (! $detail) {
            abort(404, 'Laporan harian tidak ditemukan.');
        }

        return view('admin.laporan.show', [
            'title' => 'Detail Laporan '.$detail['store']['store_call'].' — '.$detail['tanggal_carbon']->format('d/m/Y'),
            'detail' => $detail,
        ]);
    }

    /**
     * Cetak struk harian memakai ulang view harian.print yang sudah ada (/admin/laporan/{id}/print).
     */
    public function print(int|string $id): View
    {
        $detail = $this->queryService->getLaporanDetail($id);

        if (! $detail) {
            abort(404, 'Laporan harian tidak ditemukan.');
        }

        $laporan = $detail['laporan'];
        $store = $detail['store'];

        return view('harian.print', [
            'laporan' => $laporan,
            'tanggal' => $detail['tanggal'],
            'tanggalObj' => $detail['tanggal_carbon'],
            'kodeToko' => $laporan->kode_toko,
            'kodeTokoStr' => $store['kode_toko_str'] !== '' ? $store['kode_toko_str'] : $laporan->kode_toko,
            'namaToko' => $store['store_call'],
            'pembelianList' => $laporan->pembelian,
            'totalPembelian' => $detail['total_pembelian'],
            'notaList' => $laporan->notaPenjualan,
            'totalPenjualan' => $detail['total_penjualan'],
            'labaPenjualan' => $detail['laba_penjualan'],
            'rugiPenjualan' => $detail['rugi_penjualan'],
            'totalLabaRugiBulanIni' => $detail['total_laba_rugi_bulan'],
            'saldoAkhir' => $detail['saldo_akhir'],
        ]);
    }

    /**
     * Ekspor Excel harian untuk satu laporan toko memakai ulang LaporanMakelaranExport (/admin/laporan/{id}/export-harian).
     */
    public function exportHarian(Request $request, int|string $id): Response
    {
        $detail = $this->queryService->getLaporanDetail($id);

        if (! $detail) {
            abort(404, 'Laporan harian tidak ditemukan.');
        }

        $laporan = $detail['laporan'];
        $store = $detail['store'];
        $safeKode = str_replace(['/', '\\', ' '], '-', (string) $laporan->kode_toko);
        $filename = "Laporan_Makelaran_Harian_{$safeKode}_{$detail['tanggal']}.xlsx";

        $this->auditLogger->log(
            action: 'export_harian',
            request: $request,
            targetType: 'laporan_harian',
            targetId: $laporan->id,
            metadata: [
                'kode_toko' => $laporan->kode_toko,
                'tanggal' => $detail['tanggal'],
                'filename' => $filename,
            ]
        );

        return Excel::download(
            new LaporanMakelaranExport(
                $detail['tanggal'],
                null,
                $laporan->kode_toko,
                $detail['tanggal'],
                $store['store_call'],
                $store['nama_toko']
            ),
            $filename
        );
    }

    /**
     * Tampilkan lampiran bukti pembelian untuk admin (/admin/pembelian/{id}/attachment).
     */
    public function attachment(Request $request, int|string $id): Response
    {
        $pembelian = Pembelian::findOrFail($id);

        if (! $pembelian->attachment_path) {
            abort(404, 'File lampiran tidak ditemukan.');
        }

        $disk = config('filesystems.attachment_disk', 'local');
        $resolvedDisk = null;

        if (Storage::disk($disk)->exists($pembelian->attachment_path)) {
            $resolvedDisk = $disk;
        } elseif (Storage::disk('local')->exists($pembelian->attachment_path)) {
            $resolvedDisk = 'local';
        } elseif (Storage::disk('public')->exists($pembelian->attachment_path)) {
            $resolvedDisk = 'public';
        }

        if ($resolvedDisk === null) {
            abort(404, 'File lampiran tidak ditemukan pada server.');
        }

        $this->auditLogger->log(
            action: 'view_attachment',
            request: $request,
            targetType: 'pembelian',
            targetId: $pembelian->id,
            metadata: [
                'laporan_harian_id' => $pembelian->laporan_harian_id,
                'nama_supplier' => $pembelian->nama_supplier,
                'attachment_path' => $pembelian->attachment_path,
            ]
        );

        return Storage::disk($resolvedDisk)->response($pembelian->attachment_path);
    }
}
