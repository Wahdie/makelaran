<?php

namespace App\Http\Controllers;

use App\Http\Requests\TutupBukuRequest;
use App\Http\Requests\UpdateLaporanFieldRequest;
use App\Http\Requests\VerifyKasirRequest;
use App\Models\LaporanHarian;
use App\Models\Pembelian;
use App\Services\DocumentSecurityService;
use App\Services\LaporanSyncService;
use App\Services\SupervisorAuthService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class HarianController extends Controller
{
    public function __construct(
        protected SupervisorAuthService $supervisorAuth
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
        if ($parsedCarbon->gt($today)) {
            return redirect()->route('harian.index', ['tanggal' => $today->format('Y-m-d')])
                ->with('warning', 'Tanggal tidak boleh melebihi hari ini.');
        }

        // Auto-sync hari dalam bulan bersangkutan agar saldo berjalan runtut
        self::syncMonthlyRecords($parsedCarbon->year, $parsedCarbon->month, $kodeToko, $user?->id);

        // Ambil atau buat record laporan harian
        $laporan = LaporanHarian::where('tanggal', $tanggal)
            ->where('kode_toko', $kodeToko)
            ->first();

        if (! $laporan) {
            $prevLaporan = LaporanHarian::where('tanggal', '<', $tanggal)
                ->where('kode_toko', $kodeToko)
                ->orderByDesc('tanggal')
                ->first();

            $saldoAwal = $prevLaporan ? $prevLaporan->hitungSaldoAkhir() : 0;

            if ($parsedCarbon->isToday()) {
                // Hari ini: buat record otomatis agar kasir bisa mulai bertugas
                $laporan = LaporanHarian::create([
                    'tanggal' => $tanggal,
                    'saldo_awal' => $saldoAwal,
                    'pinjam_modal_kasir' => 0,
                    'tambahan_modal' => 0,
                    'setor_laba_mkl' => 0,
                    'setor_modal_mkl' => 0,
                    'pembulatan' => 0,
                    'kode_toko' => $kodeToko,
                    'created_by' => $user?->id,
                    'status' => 'open',
                ]);
            } else {
                // Tanggal lampau: jangan buat record di DB jika tidak pernah ada aktivitas
                $laporan = new LaporanHarian([
                    'tanggal' => $tanggal,
                    'saldo_awal' => $saldoAwal,
                    'pinjam_modal_kasir' => 0,
                    'tambahan_modal' => 0,
                    'setor_laba_mkl' => 0,
                    'setor_modal_mkl' => 0,
                    'pembulatan' => 0,
                    'kode_toko' => $kodeToko,
                    'created_by' => $user?->id,
                    'status' => 'closed',
                ]);
                $laporan->setRelation('pembelian', collect());
                $laporan->setRelation('notaPenjualan', collect());
            }
        }

        // Cek apakah ada laporan hari-hari sebelumnya yang memiliki transaksi aktif tapi belum ditutup buku
        $unclosedPrevQuery = LaporanHarian::where('kode_toko', $kodeToko)
            ->where('tanggal', '<', $tanggal)
            ->where('status', '!=', 'closed')
            ->where(function ($q) {
                $q->has('notaPenjualan')
                    ->orHas('pembelian')
                    ->orWhereNotNull('kasir_verified_at')
                    ->orWhere('pinjam_modal_kasir', '>', 0)
                    ->orWhere('tambahan_modal', '>', 0)
                    ->orWhere('setor_laba_mkl', '>', 0)
                    ->orWhere('setor_modal_mkl', '>', 0);
            });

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
            $laporan->load(['pembelian', 'notaPenjualan.items']);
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

        // Cek apakah tanggal ini adalah akhir bulan
        $isEndOfMonth = $parsedCarbon->isLastOfMonth();

        // Jumlah nota yang masih pending (in-memory)
        $pendingNotaCount = $laporan->notaPenjualan->where('status', '!=', 'approved')->count();

        // Ambil daftar karyawan toko untuk Kasir, Sales, dan Kepala Toko
        $staffUsers = collect();
        $kasirUsers = collect();
        $salesUsers = collect();
        $kepalaTokoUsers = collect();
        $defaultKasir = null;
        $defaultKepalaToko = null;

        try {
            $staffUsers = DB::connection('db_wamb')->table('user')
                ->leftJoin('jabatan', 'user.id_jabatan', '=', 'jabatan.id_jabatan')
                ->where(function ($q) use ($kodeToko) {
                    $q->where('user.tkkd', $kodeToko)
                        ->orWhere('user.tkkd_asli', $kodeToko);
                })
                ->where('user.status', '!=', 'Resign')
                ->orderBy('user.nama')
                ->get([
                    'user.nip',
                    'user.nama',
                    'user.panggilan',
                    'user.id_jabatan',
                    'jabatan.nama as nama_jabatan',
                    'jabatan.kode_jabatan',
                ]);

            // Kasir: id_jabatan = 9 (Kasir) atau 5 (Kepala Kasir)
            $kasirUsers = $staffUsers->filter(function ($u) {
                return in_array((int) $u->id_jabatan, [9, 5]);
            });
            if ($kasirUsers->isEmpty()) {
                $kasirUsers = $staffUsers;
            }

            // Sales: id_jabatan = 8 (Shopkeeper), 6 (Staff), 14 (Rekanan), 15 (Teknisi), atau kasir (9)
            $salesUsers = $staffUsers->filter(function ($u) {
                return in_array((int) $u->id_jabatan, [8, 6, 14, 15, 9]);
            });
            if ($salesUsers->isEmpty()) {
                $salesUsers = $staffUsers;
            }

            // Kepala Toko: id_jabatan = 13 (Kepala Toko), 11 (Deputy), 7 (Supervisor), 3 (Kepala Area)
            $kepalaTokoUsers = $staffUsers->filter(function ($u) use ($user) {
                return in_array((int) $u->id_jabatan, [13, 11, 7, 3])
                    || (! empty($user->nip_kpltoko) && $u->nip == $user->nip_kpltoko);
            });
            if ($kepalaTokoUsers->isEmpty()) {
                $kepalaTokoUsers = $staffUsers;
            }

            // Default Kasir: kasir pertama jika ada
            $defaultKasir = $kasirUsers->first()?->nama;

            // Default Kepala Toko: kepala toko berdasarkan nip_kpltoko jika ada
            if (! empty($user->nip_kpltoko)) {
                $kpl = $staffUsers->firstWhere('nip', $user->nip_kpltoko);
                if ($kpl) {
                    $defaultKepalaToko = $kpl->nama;
                } else {
                    $kplDb = DB::connection('db_wamb')->table('user')
                        ->leftJoin('jabatan', 'user.id_jabatan', '=', 'jabatan.id_jabatan')
                        ->where('user.nip', $user->nip_kpltoko)
                        ->first([
                            'user.nip',
                            'user.nama',
                            'user.panggilan',
                            'user.id_jabatan',
                            'jabatan.nama as nama_jabatan',
                            'jabatan.kode_jabatan',
                        ]);
                    if ($kplDb) {
                        $defaultKepalaToko = $kplDb->nama;
                        if (! $kepalaTokoUsers->contains('nip', $kplDb->nip)) {
                            $kepalaTokoUsers->prepend($kplDb);
                        }
                    }
                }
            }
            if (! $defaultKepalaToko) {
                $defaultKepalaToko = $kepalaTokoUsers->first()?->nama;
            }
        } catch (\Exception $e) {
            // Fallback jika database user wamb offline/kosong
        }

        return view('harian.index', compact(
            'laporan',
            'tanggal',
            'totalPembelian',
            'totalPenjualan',
            'labaPenjualan',
            'rugiPenjualan',
            'saldoAkhir',
            'totalLabaRugiBulan',
            'isEndOfMonth',
            'pendingNotaCount',
            'staffUsers',
            'kasirUsers',
            'salesUsers',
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
     * Tampilan cetak khusus struk/nota kasir laporan harian.
     */
    public function print(Request $request): View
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

        // Sinkronisasi rolling balance jika belum dibuat
        self::syncMonthlyRecords($cDate->year, $cDate->month, $kodeToko, $user?->id);

        $laporan = LaporanHarian::where('tanggal', $tanggalParsed)
            ->where('kode_toko', $kodeToko)
            ->first();

        if (! $laporan) {
            abort(404, 'Laporan harian tidak ditemukan untuk tanggal '.$tanggalParsed);
        }

        $laporan->load(['pembelian', 'notaPenjualan.items']);

        // Pembelian hari itu
        $pembelianList = $laporan->pembelian()->orderBy('id', 'asc')->get();
        $totalPembelian = (float) $pembelianList->sum('harga_total');

        // Nota penjualan + item hari itu
        $notaList = $laporan->notaPenjualan()->with('items')->orderBy('id', 'asc')->get();
        $totalPenjualan = 0;
        foreach ($notaList as $nota) {
            $totalPenjualan += (float) $nota->items->sum('total');
        }

        // Kalkulasi laba/rugi dan saldo akhir memakai rumus tunggal model LaporanHarian
        $ringkasan = $laporan->hitungRingkasanDenganTotal($totalPembelian, $totalPenjualan);
        $labaPenjualan = $ringkasan['laba'];
        $rugiPenjualan = $ringkasan['rugi'];

        // Total laba/rugi bulan berjalan untuk toko ini
        $startOfMonth = $cDate->copy()->startOfMonth()->format('Y-m-d');
        $endOfMonth = $cDate->copy()->endOfMonth()->format('Y-m-d');
        $laporanBulan = LaporanHarian::where('kode_toko', $kodeToko)
            ->whereBetween('tanggal', [$startOfMonth, $endOfMonth])
            ->get();

        $bulanLapIds = $laporanBulan->pluck('id')->all();
        $beliBlnSums = ! empty($bulanLapIds) ? (float) Pembelian::whereIn('laporan_harian_id', $bulanLapIds)->sum('harga_total') : 0;
        $jualBlnSums = ! empty($bulanLapIds) ? (float) DB::connection('db_makelaran')
            ->table('nota_item')
            ->join('nota_penjualan', 'nota_item.nota_penjualan_id', '=', 'nota_penjualan.id')
            ->whereIn('nota_penjualan.laporan_harian_id', $bulanLapIds)
            ->sum('nota_item.total') : 0;
        $totalLabaRugiBulanIni = $jualBlnSums - $beliBlnSums;

        // Saldo akhir
        $saldoAkhir = $ringkasan['saldo_akhir'];

        // Nama Toko & Kode Toko
        $namaToko = session('store_call') ?? $user?->store_call ?? ('Toko '.$kodeToko);
        $kodeTokoStr = session('kode_toko_str') ?? $user?->kode_toko_str ?? $kodeToko;

        return view('harian.print', [
            'laporan' => $laporan,
            'tanggal' => $tanggalParsed,
            'tanggalObj' => $cDate,
            'kodeToko' => $kodeToko,
            'kodeTokoStr' => $kodeTokoStr,
            'namaToko' => $namaToko,
            'pembelianList' => $pembelianList,
            'totalPembelian' => $totalPembelian,
            'notaList' => $notaList,
            'totalPenjualan' => $totalPenjualan,
            'labaPenjualan' => $labaPenjualan,
            'rugiPenjualan' => $rugiPenjualan,
            'totalLabaRugiBulanIni' => $totalLabaRugiBulanIni,
            'saldoAkhir' => $saldoAkhir,
        ]);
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
        self::syncMonthlyRecords($cDate->year, $cDate->month, $kodeToko, $user?->id);

        $laporan = LaporanHarian::where('tanggal', $tanggalParsed)
            ->where('kode_toko', $kodeToko)
            ->first();

        if (! $laporan) {
            abort(404, 'Laporan harian tidak ditemukan untuk tanggal '.$tanggalParsed);
        }

        if (! $laporan->isClosed()) {
            abort(403, 'Cetak struk barcode dan QR verifikasi hanya diizinkan untuk laporan yang sudah Tutup Buku.');
        }

        $saldoAkhir = self::calculateSaldoAkhir($laporan);

        $namaToko = session('store_call') ?? $user?->store_call ?? ('Toko '.$kodeToko);
        $kodeTokoStr = session('kode_toko_str') ?? $user?->kode_toko_str ?? $kodeToko;

        // Metadata Keamanan Digital & Barcode Scan HP (QR Code)
        $docRef = DocumentSecurityService::generateDocumentReference($laporan);
        $token = DocumentSecurityService::generateVerificationToken($laporan);
        $baseUrl = rtrim(config('app.url'), '/');
        $path = route('harian.verifikasi', ['id' => $laporan->id, 'token' => $token], false);
        $verificationUrl = $baseUrl.$path;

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
            'verificationUrl' => $verificationUrl,
        ]);
    }

    /**
     * Halaman portal publik verifikasi keaslian dokumen / struk laporan harian via Scan QR Code.
     * Dilengkapi proteksi privasi: data keuangan hanya dimuat jika token kriptografi valid.
     */
    public function verifikasiDokumen(Request $request, int|string $id): View|Response
    {
        $laporan = LaporanHarian::find($id);
        $token = $request->query('token');
        $isValidToken = $laporan ? DocumentSecurityService::verifyToken($laporan, $token) : false;

        // Anti-enumerasi ID: kembalikan status 404 dan respon identik baik saat ID tidak ada maupun token tidak valid
        if (! $laporan || ! $isValidToken) {
            return response()->view('harian.verifikasi', [
                'laporan' => null,
                'isValidToken' => false,
                'docRef' => 'TIDAK-TERVERIFIKASI',
                'token' => $token,
                'totalPembelian' => 0,
                'totalPenjualan' => 0,
                'labaRugi' => 0,
                'saldoAkhir' => 0,
            ], 404);
        }

        $docRef = DocumentSecurityService::generateDocumentReference($laporan);

        $totalPembelian = $laporan->hitungTotalPembelian();
        $totalPenjualan = $laporan->hitungTotalPenjualan();
        $ringkasan = $laporan->hitungRingkasanDenganTotal($totalPembelian, $totalPenjualan);

        $labaRugi = $ringkasan['laba_rugi'];
        $saldoAkhir = $ringkasan['saldo_akhir'];

        return view('harian.verifikasi', [
            'laporan' => $laporan,
            'isValidToken' => true,
            'docRef' => $docRef,
            'token' => $token,
            'totalPembelian' => $totalPembelian,
            'totalPenjualan' => $totalPenjualan,
            'labaRugi' => $labaRugi,
            'saldoAkhir' => $saldoAkhir,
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

        // Kunci jika laporan sudah Tutup Buku
        if ($laporan->isClosed()) {
            return response()->json([
                'success' => false,
                'message' => 'Laporan harian tanggal ini sudah Tutup Buku. Perubahan nilai dikunci.',
            ], 422);
        }

        // Aturan: Setor Laba & Setor Modal hanya boleh diisi pada akhir bulan
        if ($request->has('setor_laba_mkl') || $request->has('setor_modal_mkl')) {
            if (! $laporan->tanggal->isLastOfMonth()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Setor Laba Makelar dan Setor Modal Makelar hanya dapat diinput pada tanggal akhir bulan.',
                ], 422);
            }
        }

        $dataToUpdate = [];
        foreach (['pinjam_modal_kasir', 'tambahan_modal', 'setor_laba_mkl', 'setor_modal_mkl', 'pembulatan'] as $field) {
            if ($request->has($field)) {
                $dataToUpdate[$field] = $request->input($field, 0);
            }
        }

        $laporan->update($dataToUpdate);

        // Rekalkulasi saldo berjalan untuk hari-hari sesudahnya
        LaporanHarian::recalculateCascadeSaldo($laporan->tanggal, $laporan->kode_toko);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Laporan harian berhasil diperbarui.',
                'data' => $laporan,
            ]);
        }

        return redirect()->route('harian.index', ['tanggal' => $laporan->tanggal->format('Y-m-d')])
            ->with('success', 'Laporan harian berhasil disimpan.');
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
                'message' => 'Laporan harian ini sudah berstatus Tutup Buku.',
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
                'message' => 'Laporan harian ini sudah berstatus Tutup Buku.',
            ], 422);
        }

        // Guard: Pastikan seluruh laporan harian di hari-hari sebelumnya yang memiliki transaksi aktif sudah ditutup buku secara berurutan
        $unclosedQuery = LaporanHarian::where('kode_toko', $laporan->kode_toko)
            ->where('tanggal', '<', $laporan->tanggal->format('Y-m-d'))
            ->where('status', '!=', 'closed')
            ->where(function ($q) {
                $q->has('notaPenjualan')
                    ->orHas('pembelian')
                    ->orWhereNotNull('kasir_verified_at')
                    ->orWhere('pinjam_modal_kasir', '>', 0)
                    ->orWhere('tambahan_modal', '>', 0)
                    ->orWhere('setor_laba_mkl', '>', 0)
                    ->orWhere('setor_modal_mkl', '>', 0);
            });

        $unclosedCount = (clone $unclosedQuery)->count();
        if ($unclosedCount > 0) {
            $firstUnclosed = (clone $unclosedQuery)->orderBy('tanggal', 'asc')->first();
            $prevDateStr = $firstUnclosed->tanggal instanceof Carbon
                ? $firstUnclosed->tanggal->format('d/m/Y')
                : Carbon::parse($firstUnclosed->tanggal)->format('d/m/Y');

            $message = $unclosedCount === 1
                ? "Tidak dapat menutup buku: Laporan harian tanggal {$prevDateStr} belum ditutup buku. Harap lakukan tutup buku pada tanggal tersebut terlebih dahulu."
                : "Tidak dapat menutup buku: Terdapat {$unclosedCount} laporan harian sebelumnya yang belum ditutup buku (dimulai dari tanggal {$prevDateStr}). Harap lakukan tutup buku secara berurutan.";

            return response()->json([
                'success' => false,
                'message' => $message,
            ], 422);
        }

        // Guard A3: Wajib verifikasi kasir terlebih dahulu sebelum penutupan buku
        if (! $laporan->isKasirVerified()) {
            return response()->json([
                'success' => false,
                'message' => 'Kasir bertugas harus melakukan verifikasi terlebih dahulu sebelum tutup buku.',
            ], 422);
        }

        // Verifikasi User & wewenang via SupervisorAuthService (Kepala Toko / Deputy approve_lap = 1)
        $authResult = $this->supervisorAuth->verify($request->nip, $request->password, $laporan->kode_toko);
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
            'closing_notes' => $request->notes,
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

        // Aturan: Toko yang sudah tutup buku di hari-hari sebelumnya tidak bisa dibuka.
        // Pembukaan kembali tutup buku hanya bisa dilakukan untuk transaksi hari ini saja.
        if (! $laporan->tanggal->isToday()) {
            return response()->json([
                'success' => false,
                'message' => 'Toko yang sudah tutup buku di hari-hari sebelumnya tidak dapat dibuka kembali. Pembukaan kembali tutup buku hanya dapat dilakukan untuk transaksi hari ini saja.',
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
            'closing_notes' => null,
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
