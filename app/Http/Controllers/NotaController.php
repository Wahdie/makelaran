<?php

namespace App\Http\Controllers;

use App\Http\Requests\ApproveNotaRequest;
use App\Http\Requests\StoreNotaRequest;
use App\Models\LaporanHarian;
use App\Models\NotaItem;
use App\Models\NotaPenjualan;
use App\Models\Product;
use App\Services\GuardTransaksiHarian;
use App\Services\StoreStaffAreaService;
use App\Services\SupervisorAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class NotaController extends Controller
{
    public function __construct(
        protected SupervisorAuthService $supervisorAuth,
        protected GuardTransaksiHarian $guardTransaksi,
        protected StoreStaffAreaService $staffAreaService,
    ) {}

    /**
     * Create new sales nota with items.
     */
    public function store(StoreNotaRequest $request): JsonResponse|RedirectResponse
    {
        $laporan = LaporanHarian::findOrFail($request->laporan_harian_id);

        // IDOR Check: Pastikan user hanya dapat membuat nota pada toko miliknya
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

        // Guard A12 & status tutup buku: hanya boleh pada hari ini dan tidak ada hari sebelumnya belum tutup buku
        $guard = $this->guardTransaksi->checkWriteAllowed($laporan, 'buat_nota');
        if (! $guard['allowed']) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $guard['message'],
                ], $guard['status']);
            }

            return back()->with('error', $guard['message']);
        }

        $user = Auth::guard('makelaran')->user();

        // Ambil kode string toko (e.g. BJN / CBN)
        $kodeTokoStr = session('kode_toko_str') ?: ($user?->kode_toko_str ?: 'MKL');
        $year2Digit = substr(date('Y'), -2);
        $prefix = $kodeTokoStr.$year2Digit;

        try {
            $nota = DB::connection('db_makelaran')->transaction(function () use ($request, $laporan, $user, $prefix) {
                // Cegah race condition & sequence gap: cari nilai numerik MAX sequence dari kode_nota untuk prefix ini
                $prefixLen = strlen($prefix);
                $maxSeq = NotaPenjualan::where('kode_nota', 'like', $prefix.'%')
                    ->lockForUpdate()
                    ->selectRaw('MAX(CAST(SUBSTRING(kode_nota, ?) AS UNSIGNED)) as max_seq', [$prefixLen + 1])
                    ->value('max_seq');

                $seq = ($maxSeq !== null) ? ((int) $maxSeq + 1) : 1;
                $kodeNota = $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);

                // Rekalkulasi total dan kembalian secara aman di server
                $grandTotal = 0;
                $processedItems = [];

                foreach ($request->items as $item) {
                    $qty = (float) $item['qty'];
                    $harga = (float) $item['harga_satuan'];
                    $lineTotal = round($qty * $harga, 2);
                    $grandTotal += $lineTotal;

                    $kodeBarangRaw = trim((string) ($item['kode_barang'] ?? ''));

                    $processedItems[] = [
                        'kode_barang' => $kodeBarangRaw !== '' ? $kodeBarangRaw : null,
                        'nama_barang' => trim($item['nama_barang']),
                        'qty' => $qty,
                        'harga_satuan' => $harga,
                        'total' => $lineTotal,
                    ];
                }

                $bayarNominal = (float) ($request->bayar_nominal ?? 0);
                $kembalian = max(0, round($bayarNominal - $grandTotal, 2));
                $kasirName = trim((string) $request->kasir) ?: ($user?->username ?? 'Kasir');
                $kasirNip = $this->staffAreaService->resolveKasirNip(
                    $laporan->kode_toko,
                    $kasirName,
                    $request->input('kasir_nip'),
                    $user?->nip_kpltoko
                );

                $nota = NotaPenjualan::create([
                    'laporan_harian_id' => $laporan->id,
                    'kode_nota' => $kodeNota,
                    'status' => 'pending',
                    'kasir' => $kasirName,
                    'kasir_nip' => $kasirNip,
                    'sales' => trim((string) $request->sales),
                    'kepala_toko' => $request->kepala_toko,
                    'bayar_nominal' => $bayarNominal,
                    'kembalian' => $kembalian,
                ]);

                foreach ($processedItems as $pItem) {
                    NotaItem::create([
                        'nota_penjualan_id' => $nota->id,
                        'kode_barang' => $pItem['kode_barang'],
                        'nama_barang' => $pItem['nama_barang'],
                        'qty' => $pItem['qty'],
                        'harga_satuan' => $pItem['harga_satuan'],
                        'total' => $pItem['total'],
                    ]);

                    // Fallback simpan produk baru ke db_makelaran.product jika belum ada
                    Product::firstOrCreate([
                        'nama_barang' => $pItem['nama_barang'],
                    ]);
                }

                return $nota;
            });

            // Rekalkulasi saldo berjalan untuk hari-hari berikutnya
            LaporanHarian::recalculateCascadeSaldo($laporan->tanggal, $laporan->kode_toko);

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => "Nota {$nota->kode_nota} berhasil dibuat.",
                    'kode_nota' => $nota->kode_nota,
                    'nota_id' => $nota->id,
                    'print_url' => route('nota.print', $nota->id),
                ]);
            }

            return redirect()->route('harian.index', ['tanggal' => $laporan->tanggal->format('Y-m-d')])
                ->with('success', "Nota {$nota->kode_nota} berhasil dibuat (Status: Pending).");
        } catch (\Throwable $e) {
            Log::error('Gagal membuat nota penjualan', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Terjadi kesalahan sistem saat membuat nota. Silakan coba kembali.',
                ], 500);
            }

            return back()->with('error', 'Terjadi kesalahan sistem saat membuat nota. Silakan coba kembali.');
        }
    }

    /**
     * Show details of a specific nota.
     */
    public function show(int|string $id): JsonResponse
    {
        $nota = NotaPenjualan::with('items', 'laporanHarian')->findOrFail($id);

        // IDOR Check: Pastikan nota milik toko yang sedang aktif di session
        $currentStore = session('kode_toko') ?? Auth::guard('makelaran')->user()?->kode_toko;
        if (! $nota->laporanHarian || ! $currentStore || $nota->laporanHarian->kode_toko !== $currentStore) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak: Anda tidak memiliki wewenang untuk nota toko ini.',
            ], 403);
        }

        $approverName = null;
        if ($nota->approved_by) {
            $approver = DB::connection('db_wamb')->table('user')
                ->where('id', $nota->approved_by)
                ->first();
            $approverName = $approver ? ($approver->nama ?? $approver->nip) : 'Petugas';
        }

        return response()->json([
            'id' => $nota->id,
            'kode_nota' => $nota->kode_nota,
            'tanggal' => $nota->laporanHarian->tanggal->format('d/m/Y'),
            'status' => $nota->status,
            'kasir' => $nota->kasir ?: '-',
            'sales' => $nota->sales ?: '-',
            'kepala_toko' => $nota->kepala_toko ?: '-',
            'bayar_nominal' => $nota->bayar_nominal,
            'kembalian' => $nota->kembalian,
            'approved_by' => $approverName,
            'approved_at' => $nota->approved_at ? $nota->approved_at->format('d/m/Y H:i') : null,
            'items' => $nota->items->map(fn (NotaItem $item) => [
                'id' => $item->id,
                'kode_barang' => $item->kode_barang,
                'nama_barang' => $item->nama_barang,
                'display_nama' => $item->display_nama,
                'qty' => $item->qty,
                'harga_satuan' => $item->harga_satuan,
                'total' => $item->total,
            ])->values(),
            'total' => $nota->total,
            'print_count' => (int) ($nota->print_count ?? 0),
        ]);
    }

    /**
     * Cetak Nota Penjualan thermal 80mm (A9).
     * Diizinkan di tanggal lampau (hanya membaca data, tidak terkena guard A12).
     * print_count ditambah 1 SETELAH view dirender; "** REPRINT **" tampil bila print_count sebelum increment >= 1.
     */
    public function print(Request $request, int|string $id): Response
    {
        $nota = NotaPenjualan::with(['items', 'laporanHarian'])->findOrFail($id);

        // Anti-IDOR: pastikan nota milik toko yang sedang login
        $currentStore = session('kode_toko') ?? Auth::guard('makelaran')->user()?->kode_toko;
        if (! $nota->laporanHarian || ! $currentStore || $nota->laporanHarian->kode_toko !== $currentStore) {
            abort(403, 'Akses ditolak: Anda tidak memiliki wewenang untuk nota toko ini.');
        }

        // Ambil header toko (nama, alamat 2 baris, telp, whatsapp) dari db_wamb.store (read-only)
        $storeRow = null;
        try {
            $storeRow = DB::connection('db_wamb')
                ->table('store')
                ->where('kode_toko', $nota->laporanHarian->kode_toko)
                ->first([
                    'nama_toko',
                    'store_call',
                    'alamat_toko',
                    'kelurahan',
                    'kecamatan',
                    'kota_kab',
                    'telp',
                    'whatsapp',
                ]);
        } catch (\Throwable) {
            $storeRow = null;
        }

        $namaTokoRaw = trim((string) ($storeRow->nama_toko ?? session('nama_toko') ?? $storeRow->store_call ?? ('TOKO '.$nota->laporanHarian->kode_toko)));
        $alamatLine1 = trim((string) ($storeRow->alamat_toko ?? ''));
        $alamatParts2 = array_filter([
            trim((string) ($storeRow->kelurahan ?? '')),
            trim((string) ($storeRow->kecamatan ?? '')),
            trim((string) ($storeRow->kota_kab ?? '')),
        ], fn (string $p) => $p !== '');
        $alamatLine2 = implode(', ', $alamatParts2);
        $phone = trim((string) ($storeRow->telp ?? ''));
        $whatsapp = trim((string) ($storeRow->whatsapp ?? ''));

        $storeHeader = [
            'nama_toko' => mb_strtoupper($namaTokoRaw),
            'alamat_line1' => $alamatLine1 !== '' ? mb_strtoupper($alamatLine1) : null,
            'alamat_line2' => $alamatLine2 !== '' ? mb_strtoupper($alamatLine2) : null,
            'phone' => $phone !== '' ? $phone : null,
            'wa' => $whatsapp !== '' ? $whatsapp : null,
        ];

        $isReprint = ((int) ($nota->print_count ?? 0)) >= 1;
        $tz = config('app.timezone', 'Asia/Jakarta');
        $tanggalFormatted = $nota->laporanHarian->tanggal->format('d-m-Y');
        $jamFormatted = $nota->created_at
            ? $nota->created_at->copy()->timezone($tz)->format('H:i:s')
            : now()->timezone($tz)->format('H:i:s');

        $totalNota = (float) $nota->items->sum('total');

        // Render HTML terlebih dahulu sebelum menaikkan print_count
        $html = view('nota.print', [
            'nota' => $nota,
            'storeHeader' => $storeHeader,
            'isReprint' => $isReprint,
            'tanggalFormatted' => $tanggalFormatted,
            'jamFormatted' => $jamFormatted,
            'totalNota' => $totalNota,
        ])->render();

        $nota->increment('print_count');

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        ]);
    }

    /**
     * Approve nota by Deputi or Kepala Toko.
     */
    public function approve(ApproveNotaRequest $request, int|string $id): JsonResponse
    {
        $nota = NotaPenjualan::with('laporanHarian')->findOrFail($id);

        // IDOR Check: Pastikan nota milik toko yang sedang aktif di session
        $currentStore = session('kode_toko') ?? Auth::guard('makelaran')->user()?->kode_toko;
        if (! $nota->laporanHarian || ! $currentStore || $nota->laporanHarian->kode_toko !== $currentStore) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak: Anda tidak memiliki wewenang untuk nota toko ini.',
            ], 403);
        }

        if ($nota->status === 'approved') {
            return response()->json([
                'success' => false,
                'message' => 'Nota ini sudah disetujui sebelumnya.',
            ], 422);
        }

        // Verifikasi User & wewenang via SupervisorAuthService
        $authResult = $this->supervisorAuth->verify($request->nip, $request->password, $nota->laporanHarian->kode_toko, false);
        if (! $authResult['success']) {
            return response()->json([
                'success' => false,
                'message' => $authResult['message'],
            ], 403);
        }

        $user = $authResult['user'];

        $nota->update([
            'status' => 'approved',
            'approved_by' => $user->id,
            'approved_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => "Nota {$nota->kode_nota} berhasil disetujui oleh {$user->nama} ({$authResult['role']}).",
            'approved_by' => $user->nama,
            'approved_at' => $nota->approved_at ? $nota->approved_at->format('d/m/Y H:i') : now()->format('d/m/Y H:i'),
        ]);
    }

    /**
     * Void / hapus nota penjualan (hanya status pending, hari ini & laporan open).
     * Memanggil `batal(external_ref_id)` ke Portal WAMB; penolakan 409 (ReqGroup sudah diproses)
     * ditampilkan sebagai pesan informatif dan TIDAK memblokir void nota.
     */
    public function destroy(Request $request, int|string $id): JsonResponse|RedirectResponse
    {
        $nota = NotaPenjualan::with(['laporanHarian', 'items'])->findOrFail($id);
        $laporan = $nota->laporanHarian;

        // IDOR Check: Pastikan nota milik toko yang sedang aktif di session
        $currentStore = session('kode_toko') ?? Auth::guard('makelaran')->user()?->kode_toko;
        if (! $laporan || ! $currentStore || $laporan->kode_toko !== $currentStore) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak: Anda tidak memiliki wewenang untuk nota toko ini.',
                ], 403);
            }
            abort(403, 'Akses ditolak: Anda tidak memiliki wewenang untuk nota toko ini.');
        }

        if ($nota->isApproved()) {
            $msg = 'Nota yang sudah disetujui tidak dapat dibatalkan.';
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }

            return back()->with('error', $msg);
        }

        $guard = $this->guardTransaksi->checkWriteAllowed($laporan, 'hapus_nota');
        if (! $guard['allowed']) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $guard['message'],
                ], $guard['status']);
            }

            return back()->with('error', $guard['message']);
        }

        $kodeNota = $nota->kode_nota;

        DB::connection('db_makelaran')->transaction(function () use ($nota): void {
            $nota->delete();
        });

        LaporanHarian::recalculateCascadeSaldo($laporan->tanggal, $laporan->kode_toko);

        $message = "Nota {$kodeNota} berhasil dibatalkan.";

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $message,
            ]);
        }

        return redirect()->route('harian.index', ['tanggal' => $laporan->tanggal->format('Y-m-d')])
            ->with('success', $message);
    }
}
