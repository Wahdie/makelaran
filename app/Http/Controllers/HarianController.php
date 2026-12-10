<?php

namespace App\Http\Controllers;

use App\Http\Requests\TutupBukuRequest;
use App\Http\Requests\UpdateLaporanFieldRequest;
use App\Http\Requests\VerifyKasirRequest;
use App\Models\LaporanHarian;
use App\Models\Pembelian;
use App\Models\SetoranLabaApproval;
use App\Services\Admin\AdminAuditLogger;
use App\Services\DocumentSecurityService;
use App\Services\GuardTransaksiHarian;
use App\Services\LaporanSyncService;
use App\Services\StoreStaffAreaService;
use App\Services\SupervisorAuthService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class HarianController extends Controller
{
    public function __construct(
        protected SupervisorAuthService $supervisorAuth,
        protected StoreStaffAreaService $staffAreaService,
        protected GuardTransaksiHarian $guardTransaksi,
        protected AdminAuditLogger $auditLogger
    ) {}

    /**
     * Hitung saldo akhir sebuah record laporan harian.
     */
    public static function calculateSaldoAkhir(LaporanHarian $laporan): float
    {
        return $laporan->hitungSaldoAkhir();
    }

    /**
     * Sinkronisasi otomatis record laporan harian dalam satu bulan hingga hari ini (rolling balance).
     */
    public static function syncMonthlyRecords(int $tahun, int $bulan, string $kodeToko, $userId = null): void
    {
        LaporanSyncService::syncMonthlyRecords($tahun, $bulan, $kodeToko, $userId);
    }

    /**
     * Display daily report.
     */
    public function index(Request $request): View|RedirectResponse
    {
        $user = Auth::guard('makelaran')->user();
        $kodeToko = session('kode_toko') ?? $user?->kode_toko;

        if (! $kodeToko) {
            abort(403, 'Akses ditolak: Kode toko tidak ditemukan.');
        }

        // Validasi dan ambil tanggal (default hari ini)
        $tanggalInput = $request->query('tanggal', date('Y-m-d'));
        try {
            $parsedCarbon = Carbon::parse($tanggalInput);
            $tanggal = $parsedCarbon->format('Y-m-d');
        } catch (\Exception $e) {
            $parsedCarbon = Carbon::today();
            $tanggal = $parsedCarbon->format('Y-m-d');
        }

        // Cegah tanggal masa depan
        $today = Carbon::today();
        $parsedDay = $parsedCarbon->copy()->startOfDay();
        if ($parsedDay->gt($today)) {
            return redirect()->route('harian.index', ['tanggal' => $today->format('Y-m-d')])
                ->with('warning', 'Tanggal tidak boleh melebihi hari ini.');
        }

        // Cek batas awal penggunaan sistem di toko ini (tanggal laporan paling awal di DB)
        $isToday = $parsedDay->isToday();
        $earliestRaw = LaporanHarian::where('kode_toko', $kodeToko)->min('tanggal');
        $earliestDate = $earliestRaw ? Carbon::parse((string) $earliestRaw)->startOfDay() : null;
        $firstReportDate = $earliestDate ? $earliestDate->format('d/m/Y') : null;
        $isBeforeSystemStart = ! $isToday && ($earliestDate === null || $parsedDay->lt($earliestDate));

        if ($isBeforeSystemStart) {
            // Tanggal berada sebelum sistem mulai digunakan di toko ini:
            // JANGAN membuat record baru di database, cukup tampilkan keterangan arsip kosong (read-only).
            $laporan = new LaporanHarian([
                'tanggal' => $tanggal,
                'saldo_awal' => 0,
                'pinjam_modal_kasir' => 0,
                'tambahan_modal' => 0,
                'setor_laba_mkl' => 0,
                'setor_modal_mkl' => 0,
                'pembulatan' => 0,
                'kode_toko' => $kodeToko,
                'status' => 'closed',
            ]);
        } else {
            // Auto-sync hari sejak awal penggunaan sistem hingga hari ini agar saldo berjalan runtut
            self::syncMonthlyRecords($parsedDay->year, $parsedDay->month, $kodeToko, $user?->id);

            $laporan = LaporanHarian::where('tanggal', $tanggal)
                ->where('kode_toko', $kodeToko)
                ->first();

            if (! $laporan) {
                $prevLaporan = LaporanHarian::where('tanggal', '<', $tanggal)
                    ->where('kode_toko', $kodeToko)
                    ->orderByDesc('tanggal')
                    ->first();

                $saldoAwal = $prevLaporan ? $prevLaporan->hitungSaldoAkhir() : 0;

                $laporan = LaporanHarian::firstOrCreate(
                    [
                        'tanggal' => $tanggal,
                        'kode_toko' => $kodeToko,
                    ],
                    [
                        'saldo_awal' => $saldoAwal,
                        'pinjam_modal_kasir' => 0,
                        'tambahan_modal' => 0,
                        'setor_laba_mkl' => 0,
                        'setor_modal_mkl' => 0,
                        'pembulatan' => 0,
                        'created_by' => $user?->id,
                        'status' => 'open',
                    ]
                );
            }
        }

        // Cek apakah ada laporan hari-hari sebelumnya yang belum ditutup buku (termasuk hari open nihil sesuai SOP)
        $unclosedPrevQuery = LaporanHarian::where('kode_toko', $kodeToko)
            ->where('tanggal', '<', $tanggal)
            ->where('status', '!=', 'closed');

        $unclosedPreviousCount = (clone $unclosedPrevQuery)->count();
        $firstUnclosedPrev = $unclosedPreviousCount > 0
            ? (clone $unclosedPrevQuery)->orderBy('tanggal', 'asc')->first()
            : null;

        $unclosedPreviousDate = $firstUnclosedPrev ? (
            $firstUnclosedPrev->tanggal instanceof Carbon
                ? $firstUnclosedPrev->tanggal->format('d/m/Y')
                : Carbon::parse($firstUnclosedPrev->tanggal)->format('d/m/Y')
        ) : null;

        $unclosedPreviousRawDate = $firstUnclosedPrev ? (
            $firstUnclosedPrev->tanggal instanceof Carbon
                ? $firstUnclosedPrev->tanggal->format('Y-m-d')
                : Carbon::parse($firstUnclosedPrev->tanggal)->format('Y-m-d')
        ) : null;

        // Eager load relasi jika model tersimpan di database
        if ($laporan->exists) {
            $laporan->load(['pembelian', 'notaPenjualan.items', 'setoranLabaApproval']);
        } else {
            $laporan->setRelation('pembelian', collect());
            $laporan->setRelation('notaPenjualan', collect());
            $laporan->setRelation('setoranLabaApproval', null);
        }

        // Kalkulasi in-memory dari relasi yang sudah dimuat (0 query tambahan)
        $totalPembelian = (float) $laporan->pembelian->sum('harga_total');
        $totalPenjualan = (float) $laporan->notaPenjualan->sum(fn ($nota) => (float) $nota->items->sum('total'));
        $ringkasan = $laporan->hitungRingkasanDenganTotal($totalPembelian, $totalPenjualan);

        $labaPenjualan = $ringkasan['laba'];
        $rugiPenjualan = $ringkasan['rugi'];
        $saldoAkhir = $ringkasan['saldo_akhir'];

        // Akumulasi total laba/rugi pada bulan yang sama secara efisien (hanya 2 query agregasi)
        $startOfMonth = $parsedCarbon->copy()->startOfMonth()->format('Y-m-d');
        $endOfMonth = $parsedCarbon->copy()->endOfMonth()->format('Y-m-d');

        $laporanBulan = LaporanHarian::whereBetween('tanggal', [$startOfMonth, $endOfMonth])
            ->where('kode_toko', $kodeToko)
            ->get();

        $bulanLapIds = $laporanBulan->pluck('id')->all();

        $beliBlnSums = ! empty($bulanLapIds) ? (float) Pembelian::whereIn('laporan_harian_id', $bulanLapIds)
            ->sum('harga_total') : 0;

        $jualBlnSums = ! empty($bulanLapIds) ? (float) DB::connection('db_makelaran')
            ->table('nota_item')
            ->join('nota_penjualan', 'nota_item.nota_penjualan_id', '=', 'nota_penjualan.id')
            ->whereIn('nota_penjualan.laporan_harian_id', $bulanLapIds)
            ->sum('nota_item.total') : 0;

        $totalLabaRugiBulan = $jualBlnSums - $beliBlnSums;
        $totalSetorLabaBulan = (float) $laporanBulan->sum('setor_laba_mkl');
        $labaBelumDisetorBulan = $totalLabaRugiBulan - $totalSetorLabaBulan;

        // Cek guard blokir transaksi (A12: 1 query EXISTS tanpa N+1)
        $blockingUnclosedDate = $isToday
            ? $this->guardTransaksi->findOldestUnclosedTransactionalDate($kodeToko, $tanggal)
            : null;
        $canTransact = $isToday && $laporan->exists && $laporan->isOpen() && $blockingUnclosedDate === null;

        // Status & izin edit khusus Setor Laba (Paket 3: approved terkunci, rejected bulan berjalan terbuka)
        $setoranLabaApproval = $laporan->exists ? $laporan->setoranLabaApproval : null;
        $existingMonthlySetorLaba = $laporan->exists
            ? $this->guardTransaksi->findExistingMonthlySetorLaba($laporan)
            : null;
        $setorLabaGuard = $laporan->exists
            ? $this->guardTransaksi->checkWriteAllowed($laporan, 'edit_field', 'setor_laba_mkl')
            : ['allowed' => false];
        $canEditSetorLaba = (bool) ($setorLabaGuard['allowed'] ?? false);
        $canAjukanUlangSetoran = $laporan->exists
            && $this->guardTransaksi->isAllowedSetorLabaCorrection($laporan)
            && $laporan->hasSetorLaba();

        // Jumlah nota yang masih pending (in-memory) & apakah hari ini memiliki transaksi
        $pendingNotaCount = $laporan->notaPenjualan->where('status', '!=', 'approved')->count();
        $hasAnyTransaction = $laporan->exists && $laporan->hasAnyTransaction();

        // Ambil daftar petugas Kasir & Sales berdasarkan area kecil toko login (A2, A3)
        // Toko sendiri selalu ditempatkan paling atas, diikuti toko lain dikelompokkan per toko
        $staffData = $this->staffAreaService->getStaffForStore($kodeToko, $user?->nip_kpltoko);
        $kasirGroups = $staffData['kasir_groups'];
        $salesGroups = $staffData['sales_groups'];
        $kepalaTokoUsers = collect($staffData['kepala_toko_users'])->map(fn (array $row) => (object) $row);
        $defaultKasir = $staffData['default_kasir'];
        $defaultKepalaToko = $staffData['default_kepala_toko'];

        return view('harian.index', compact(
            'laporan',
            'tanggal',
            'isToday',
            'isBeforeSystemStart',
            'firstReportDate',
            'blockingUnclosedDate',
            'canTransact',
            'setoranLabaApproval',
            'existingMonthlySetorLaba',
            'canEditSetorLaba',
            'canAjukanUlangSetoran',
            'totalPembelian',
            'totalPenjualan',
            'labaPenjualan',
            'rugiPenjualan',
            'saldoAkhir',
            'totalLabaRugiBulan',
            'totalSetorLabaBulan',
            'labaBelumDisetorBulan',
            'pendingNotaCount',
            'hasAnyTransaction',
            'kasirGroups',
            'salesGroups',
            'kepalaTokoUsers',
            'defaultKasir',
            'defaultKepalaToko',
            'unclosedPreviousCount',
            'unclosedPreviousDate',
            'unclosedPreviousRawDate'
        ));
    }

    /**
     * Display dedicated read-only daily report detail.
     */
    public function detail(Request $request, string $tanggal): View
    {
        $user = Auth::guard('makelaran')->user();
        $kodeToko = session('kode_toko') ?? $user?->kode_toko;

        if (! $kodeToko) {
            abort(403, 'Akses ditolak: Kode toko tidak ditemukan.');
        }

        try {
            $tanggalParsed = Carbon::parse($tanggal)->format('Y-m-d');
        } catch (\Exception $e) {
            $tanggalParsed = date('Y-m-d');
        }

        $laporan = LaporanHarian::where('tanggal', $tanggalParsed)
            ->where('kode_toko', $kodeToko)
            ->first();

        if (! $laporan) {
            $prevLaporan = LaporanHarian::where('tanggal', '<', $tanggalParsed)
                ->where('kode_toko', $kodeToko)
                ->orderByDesc('tanggal')
                ->first();

            $saldoAwal = $prevLaporan ? $prevLaporan->hitungSaldoAkhir() : 0;

            $laporan = new LaporanHarian([
                'tanggal' => $tanggalParsed,
                'saldo_awal' => $saldoAwal,
                'pinjam_modal_kasir' => 0,
                'tambahan_modal' => 0,
                'setor_laba_mkl' => 0,
                'setor_modal_mkl' => 0,
                'pembulatan' => 0,
                'kode_toko' => $kodeToko,
                'status' => 'closed',
            ]);
            $laporan->setRelation('pembelian', collect());
            $laporan->setRelation('notaPenjualan', collect());
        } else {
            $laporan->load(['pembelian', 'notaPenjualan.items']);
        }

        $totalPembelian = (float) $laporan->pembelian->sum('harga_total');
        $totalPenjualan = (float) $laporan->notaPenjualan->sum(fn ($nota) => (float) $nota->items->sum('total'));
        $ringkasan = $laporan->hitungRingkasanDenganTotal($totalPembelian, $totalPenjualan);
        $labaPenjualan = $ringkasan['laba'];
        $rugiPenjualan = $ringkasan['rugi'];
        $saldoAkhir = $ringkasan['saldo_akhir'];

        $startOfMonth = Carbon::parse($tanggalParsed)->startOfMonth()->format('Y-m-d');
        $endOfMonth = Carbon::parse($tanggalParsed)->endOfMonth()->format('Y-m-d');

        $laporanBulan = LaporanHarian::whereBetween('tanggal', [$startOfMonth, $endOfMonth])
            ->when($kodeToko, fn ($q) => $q->where('kode_toko', $kodeToko))
            ->get();

        $bulanLapIds = $laporanBulan->pluck('id')->all();
        $beliBlnSums = ! empty($bulanLapIds) ? (float) Pembelian::whereIn('laporan_harian_id', $bulanLapIds)->sum('harga_total') : 0;
        $jualBlnSums = ! empty($bulanLapIds) ? (float) DB::connection('db_makelaran')
            ->table('nota_item')
            ->join('nota_penjualan', 'nota_item.nota_penjualan_id', '=', 'nota_penjualan.id')
            ->whereIn('nota_penjualan.laporan_harian_id', $bulanLapIds)
            ->sum('nota_item.total') : 0;
        $totalLabaRugiBulan = $jualBlnSums - $beliBlnSums;
        $totalSetorLabaBulan = (float) $laporanBulan->sum('setor_laba_mkl');
        $labaBelumDisetorBulan = $totalLabaRugiBulan - $totalSetorLabaBulan;

        return view('harian.detail', compact(
            'laporan',
            'tanggalParsed',
            'totalPembelian',
            'totalPenjualan',
            'labaPenjualan',
            'rugiPenjualan',
            'saldoAkhir',
            'totalLabaRugiBulan'
        ));
    }

    /**
     * Tampilan cetak khusus bukti pengesahan ber-Barcode 1D (Code 128) & QR Code Verifikasi.
     * Bersifat ringkas: fokus pada Barcode, Otorisasi Digital & Validasi (tanpa rincian transaksi).
     */
    public function printBarcode(Request $request): View
    {
        $user = Auth::guard('makelaran')->user();
        $kodeToko = session('kode_toko') ?? $user?->kode_toko;

        if (! $kodeToko) {
            abort(403, 'Akses ditolak: Kode toko tidak ditemukan dalam session.');
        }

        $tanggal = $request->query('tanggal', date('Y-m-d'));
        try {
            $tanggalParsed = Carbon::parse($tanggal)->format('Y-m-d');
        } catch (\Exception $e) {
            $tanggalParsed = date('Y-m-d');
        }

        $cDate = Carbon::parse($tanggalParsed);

        $laporan = LaporanHarian::where('tanggal', $tanggalParsed)
            ->where('kode_toko', $kodeToko)
            ->first();

        if (! $laporan) {
            abort(404, 'Laporan harian tidak ditemukan untuk tanggal '.$tanggalParsed);
        }

        if (! $laporan->isClosed()) {
            abort(403, 'Cetak struk barcode dan QR verifikasi hanya diizinkan untuk laporan yang sudah Tutup Laporan.');
        }

        $saldoAkhir = self::calculateSaldoAkhir($laporan);

        $namaToko = session('store_call') ?? $user?->store_call ?? ('Toko '.$kodeToko);
        $kodeTokoStr = session('kode_toko_str') ?? $user?->kode_toko_str ?? $kodeToko;

        // Metadata Keamanan Digital & QR Persetujuan HO (payload ringkas non-URL, tidak bergantung APP_URL)
        $docRef = DocumentSecurityService::generateDocumentReference($laporan);
        $token = DocumentSecurityService::generateVerificationToken($laporan);
        $qrPayload = DocumentSecurityService::generateQrPayload($laporan);

        return view('harian.print_barcode', [
            'laporan' => $laporan,
            'tanggal' => $tanggalParsed,
            'tanggalObj' => $cDate,
            'kodeToko' => $kodeToko,
            'kodeTokoStr' => $kodeTokoStr,
            'namaToko' => $namaToko,
            'saldoAkhir' => $saldoAkhir,
            'docRef' => $docRef,
            'token' => $token,
            'qrPayload' => $qrPayload,
        ]);
    }

    /**
     * Update field laporan harian (via modal/inline AJAX/form submit).
     */
    public function updateField(UpdateLaporanFieldRequest $request): JsonResponse|RedirectResponse
    {
        $laporan = LaporanHarian::findOrFail($request->laporan_harian_id);

        $currentStore = session('kode_toko') ?? Auth::guard('makelaran')->user()?->kode_toko;
        if (! $currentStore || $laporan->kode_toko !== $currentStore) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak: Anda tidak memiliki wewenang untuk toko ini.',
                ], 403);
            }
            abort(403, 'Akses ditolak: Anda tidak memiliki wewenang untuk toko ini.');
        }

        $editableFields = ['pinjam_modal_kasir', 'tambahan_modal', 'setor_laba_mkl', 'setor_modal_mkl', 'pembulatan'];
        $submittedFields = array_values(array_filter($editableFields, fn (string $field) => $request->has($field)));

        // Guard transaksi harian bersama (A7, A8, A12 + batas 1x/bulan setor laba + Paket 3)
        $fieldsToCheck = ! empty($submittedFields) ? $submittedFields : [null];
        foreach ($fieldsToCheck as $field) {
            $newVal = $field === 'setor_laba_mkl' ? (float) $request->input($field, 0) : null;
            $guard = $this->guardTransaksi->checkWriteAllowed($laporan, 'edit_field', $field, $newVal);
            if (! $guard['allowed']) {
                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json([
                        'success' => false,
                        'message' => $guard['message'],
                        'blocking_date' => $guard['blocking_date'],
                    ], $guard['status']);
                }

                return redirect()->route('harian.index', ['tanggal' => $laporan->tanggal->format('Y-m-d')])
                    ->with('error', $guard['message']);
            }
        }

        $dataToUpdate = [];
        foreach ($submittedFields as $field) {
            $dataToUpdate[$field] = $request->input($field, 0);
        }

        $resubmittedMeta = null;

        DB::connection('db_makelaran')->transaction(function () use ($laporan, $dataToUpdate, &$resubmittedMeta): void {
            $oldSetorLaba = (float) $laporan->setor_laba_mkl;
            $laporan->update($dataToUpdate);

            // Paket 3: mengubah nominal Setor Laba saat status `rejected` menghapus baris keputusan
            // sehingga status kembali ke "Menunggu" (riwayat keputusan tetap tercatat di admin_audit_logs).
            if (array_key_exists('setor_laba_mkl', $dataToUpdate)) {
                $rejectedApproval = SetoranLabaApproval::where('laporan_harian_id', $laporan->id)
                    ->where('status', SetoranLabaApproval::STATUS_REJECTED)
                    ->lockForUpdate()
                    ->first();

                if ($rejectedApproval) {
                    $resubmittedMeta = [
                        'via' => 'update_nominal',
                        'kode_toko' => $laporan->kode_toko,
                        'tanggal' => $laporan->tanggal->format('Y-m-d'),
                        'old_nominal' => $oldSetorLaba,
                        'new_nominal' => (float) $dataToUpdate['setor_laba_mkl'],
                        'previous_approval_id' => $rejectedApproval->id,
                        'previous_alasan_tolak' => $rejectedApproval->alasan_tolak,
                    ];
                    $rejectedApproval->delete();
                }
            }
        });

        if ($resubmittedMeta !== null) {
            $this->auditLogger->log(
                action: 'setoran_laba_resubmitted',
                request: $request,
                targetType: 'laporan_harian',
                targetId: $laporan->id,
                metadata: $resubmittedMeta
            );
        }

        // Rekalkulasi saldo berjalan untuk hari-hari sesudahnya dalam bulan yang sama
        LaporanHarian::recalculateCascadeSaldo($laporan->tanggal, $laporan->kode_toko);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Laporan harian berhasil diperbarui.',
                'data' => $laporan->fresh(),
            ]);
        }

        return redirect()->route('harian.index', ['tanggal' => $laporan->tanggal->format('Y-m-d')])
            ->with('success', 'Laporan harian berhasil disimpan.');
    }

    /**
     * Paket 3: Tombol "Ajukan Ulang" di sisi toko ketika Setor Laba berstatus `rejected` (bulan berjalan).
     * Menghapus baris keputusan pada `setoran_laba_approval` agar status kembali Menunggu; riwayat tetap di audit log.
     */
    public function ajukanUlangSetoran(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $laporan = LaporanHarian::with('setoranLabaApproval')->findOrFail($id);

        $currentStore = session('kode_toko') ?? Auth::guard('makelaran')->user()?->kode_toko;
        if (! $currentStore || $laporan->kode_toko !== $currentStore) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak: Anda tidak memiliki wewenang untuk laporan toko ini.',
                ], 403);
            }
            abort(403, 'Akses ditolak: Anda tidak memiliki wewenang untuk laporan toko ini.');
        }

        if (! $this->guardTransaksi->isAllowedSetorLabaCorrection($laporan) || ! $laporan->hasSetorLaba()) {
            $msg = 'Pengajuan ulang hanya diizinkan untuk Setor Laba bulan berjalan yang berstatus Ditolak.';
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }

            return redirect()->route('harian.index', ['tanggal' => $laporan->tanggal->format('Y-m-d')])
                ->with('error', $msg);
        }

        $auditMeta = null;
        DB::connection('db_makelaran')->transaction(function () use ($laporan, &$auditMeta): void {
            $rejected = SetoranLabaApproval::where('laporan_harian_id', $laporan->id)
                ->where('status', SetoranLabaApproval::STATUS_REJECTED)
                ->lockForUpdate()
                ->first();

            if (! $rejected) {
                return;
            }

            $auditMeta = [
                'via' => 'ajukan_ulang',
                'kode_toko' => $laporan->kode_toko,
                'tanggal' => $laporan->tanggal->format('Y-m-d'),
                'nominal' => (float) $laporan->setor_laba_mkl,
                'previous_approval_id' => $rejected->id,
                'previous_alasan_tolak' => $rejected->alasan_tolak,
            ];

            $rejected->delete();
        });

        if ($auditMeta !== null) {
            $this->auditLogger->log(
                action: 'setoran_laba_resubmitted',
                request: $request,
                targetType: 'laporan_harian',
                targetId: $laporan->id,
                metadata: $auditMeta
            );
        }

        $successMsg = 'Setor Laba berhasil diajukan ulang dan kembali berstatus Menunggu persetujuan Admin Area.';
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => true, 'message' => $successMsg]);
        }

        return redirect()->route('harian.index', ['tanggal' => $laporan->tanggal->format('Y-m-d')])
            ->with('success', $successMsg);
    }

    /**
     * Verifikasi kredensial kasir sebelum pemeriksaan nota tutup buku.
     */
    public function verifyKasir(VerifyKasirRequest $request, int|string $id): JsonResponse
    {
        $laporan = LaporanHarian::findOrFail($id);

        $user = Auth::guard('makelaran')->user();
        $currentStore = session('kode_toko') ?? $user?->kode_toko;
        if (! $currentStore || $laporan->kode_toko !== $currentStore) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak: Anda tidak memiliki wewenang untuk toko ini.',
            ], 403);
        }

        if ($laporan->isClosed()) {
            return response()->json([
                'success' => false,
                'message' => 'Laporan harian ini sudah berstatus Tutup Laporan.',
            ], 422);
        }

        $authResult = $this->supervisorAuth->verifyKasir($request->nip, $request->password, $laporan->kode_toko);
        if (! $authResult['success']) {
            return response()->json([
                'success' => false,
                'message' => $authResult['message'],
            ], 422);
        }

        $laporan->update([
            'kasir_verified_at' => now(),
            'kasir_verified_nip' => $authResult['user']->nip,
            'kasir_verified_name' => $authResult['user']->nama,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Kasir berhasil diverifikasi.',
            'kasir' => [
                'nip' => $authResult['user']->nip,
                'nama' => $authResult['user']->nama,
            ],
        ]);
    }

    /**
     * Tutup Buku Harian oleh Kepala Toko / Deputi.
     */
    public function tutupBuku(TutupBukuRequest $request, int|string $id): JsonResponse
    {
        $laporan = LaporanHarian::findOrFail($id);

        $user = Auth::guard('makelaran')->user();
        $currentStore = session('kode_toko') ?? $user?->kode_toko;
        if (! $currentStore || $laporan->kode_toko !== $currentStore) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak: Anda tidak memiliki wewenang untuk toko ini.',
            ], 403);
        }

        if ($laporan->isClosed()) {
            return response()->json([
                'success' => false,
                'message' => 'Laporan harian ini sudah berstatus Tutup Laporan.',
            ], 422);
        }

        // Guard: Pastikan seluruh laporan harian di hari-hari sebelumnya sudah ditutup buku secara berurutan (termasuk hari nihil)
        $unclosedQuery = LaporanHarian::where('kode_toko', $laporan->kode_toko)
            ->where('tanggal', '<', $laporan->tanggal->format('Y-m-d'))
            ->where('status', '!=', 'closed');

        $unclosedCount = (clone $unclosedQuery)->count();
        if ($unclosedCount > 0) {
            $firstUnclosed = (clone $unclosedQuery)->orderBy('tanggal', 'asc')->first();
            $prevDateStr = $firstUnclosed->tanggal instanceof Carbon
                ? $firstUnclosed->tanggal->format('d/m/Y')
                : Carbon::parse($firstUnclosed->tanggal)->format('d/m/Y');

            $message = $unclosedCount === 1
                ? "Tidak dapat menutup laporan: Laporan harian tanggal {$prevDateStr} belum ditutup laporan. Harap lakukan tutup laporan pada tanggal tersebut terlebih dahulu."
                : "Tidak dapat menutup laporan: Terdapat {$unclosedCount} laporan harian sebelumnya yang belum ditutup laporan (dimulai dari tanggal {$prevDateStr}). Harap lakukan tutup laporan secara berurutan.";

            return response()->json([
                'success' => false,
                'message' => $message,
            ], 422);
        }

        // Guard A3: Wajib verifikasi kasir terlebih dahulu sebelum penutupan laporan
        if (! $laporan->isKasirVerified()) {
            return response()->json([
                'success' => false,
                'message' => 'Kasir bertugas harus melakukan verifikasi terlebih dahulu sebelum tutup laporan.',
            ], 422);
        }

        // Verifikasi User & wewenang via SupervisorAuthService:
        // - Ada transaksi pada hari ini -> WAJIB Kepala Toko (allowDeputy = false).
        // - Nihil transaksi -> Kepala Toko ATAU Deputy berizin approve_lap = 1 (allowDeputy = true).
        $allowDeputy = ! $laporan->hasAnyTransaction();
        $authResult = $this->supervisorAuth->verify($request->nip, $request->password, $laporan->kode_toko, $allowDeputy);
        if (! $authResult['success']) {
            return response()->json([
                'success' => false,
                'message' => $authResult['message'],
            ], 403);
        }

        $user = $authResult['user'];

        // Otomatis setujui seluruh nota penjualan yang masih pending saat Tutup Buku
        $laporan->notaPenjualan()->where('status', 'pending')->update([
            'status' => 'approved',
            'approved_at' => now(),
            'approved_by' => $user->id ?? null,
        ]);

        $laporan->update([
            'status' => 'closed',
            'closed_at' => now(),
            'closed_by_nip' => $user->nip,
            'closed_by_name' => $user->nama,
        ]);

        return response()->json([
            'success' => true,
            'message' => "Laporan harian tanggal {$laporan->tanggal->format('d/m/Y')} berhasil ditutup oleh {$user->nama} ({$authResult['role']}).",
        ]);
    }

    /**
     * Buka Kembali Buku Harian (hanya diizinkan untuk transaksi hari ini saja, tanpa NIP/password).
     */
    public function bukaBuku(Request $request, int|string $id): JsonResponse
    {
        $laporan = LaporanHarian::findOrFail($id);

        $user = Auth::guard('makelaran')->user();
        $currentStore = session('kode_toko') ?? $user?->kode_toko;
        if (! $currentStore || $laporan->kode_toko !== $currentStore) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak: Anda tidak memiliki wewenang untuk toko ini.',
            ], 403);
        }

        if (! $laporan->isClosed()) {
            return response()->json([
                'success' => false,
                'message' => 'Laporan harian ini sedang terbuka (Open).',
            ], 422);
        }

        // Guard A6: Tolak Buka Buku jika laporan sudah disetujui Pusat ("Laporan Selesai")
        if ($laporan->isHqApproved()) {
            return response()->json([
                'success' => false,
                'message' => 'Laporan harian ini sudah berstatus Laporan Selesai (disetujui Pusat) sehingga tidak dapat dibuka kembali.',
            ], 422);
        }

        // Aturan: Toko yang sudah tutup buku di hari-hari sebelumnya tidak bisa dibuka.
        // Pembukaan kembali tutup buku hanya bisa dilakukan untuk transaksi hari ini saja.
        if (! $laporan->tanggal->isToday()) {
            return response()->json([
                'success' => false,
                'message' => 'Toko yang sudah tutup laporan di hari-hari sebelumnya tidak dapat dibuka kembali. Pembukaan kembali tutup laporan hanya dapat dilakukan untuk transaksi hari ini saja.',
            ], 422);
        }

        $laporan->update([
            'status' => 'open',
            'kasir_verified_at' => null,
            'kasir_verified_nip' => null,
            'kasir_verified_name' => null,
            'closed_at' => null,
            'closed_by_nip' => null,
            'closed_by_name' => null,
        ]);

        // Reset status seluruh nota penjualan kembali ke pending dan hapus info approval
        $laporan->notaPenjualan()->update([
            'status' => 'pending',
            'approved_at' => null,
            'approved_by' => null,
            'kepala_toko' => null,
        ]);

        // Rekalkulasi saldo berjalan untuk hari-hari sesudahnya
        LaporanHarian::recalculateCascadeSaldo($laporan->tanggal, $laporan->kode_toko);

        return response()->json([
            'success' => true,
            'message' => "Laporan harian tanggal {$laporan->tanggal->format('d/m/Y')} berhasil dibuka kembali.",
        ]);
    }
}
