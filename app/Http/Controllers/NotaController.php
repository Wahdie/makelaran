<?php

namespace App\Http\Controllers;

use App\Http\Requests\ApproveNotaRequest;
use App\Http\Requests\StoreNotaRequest;
use App\Models\LaporanHarian;
use App\Models\NotaItem;
use App\Models\NotaPenjualan;
use App\Models\Product;
use App\Services\SupervisorAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class NotaController extends Controller
{
    public function __construct(
        protected SupervisorAuthService $supervisorAuth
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

        // Guard: Tolak pembuatan nota jika sudah Tutup Buku
        if ($laporan->isClosed()) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Laporan harian tanggal ini sudah Tutup Buku. Tidak dapat membuat nota penjualan baru.',
                ], 422);
            }

            return back()->with('error', 'Laporan harian tanggal ini sudah Tutup Buku. Tidak dapat membuat nota penjualan baru.');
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

                    $processedItems[] = [
                        'nama_barang' => trim($item['nama_barang']),
                        'qty' => $qty,
                        'satuan' => $item['satuan'] ?? 'unit',
                        'harga_satuan' => $harga,
                        'total' => $lineTotal,
                    ];
                }

                $bayarNominal = (float) ($request->bayar_nominal ?? 0);
                $kembalian = max(0, round($bayarNominal - $grandTotal, 2));

                $nota = NotaPenjualan::create([
                    'laporan_harian_id' => $laporan->id,
                    'kode_nota' => $kodeNota,
                    'status' => 'pending',
                    'kasir' => $request->kasir ?: ($user?->username ?? 'Kasir'),
                    'sales' => $request->sales,
                    'kepala_toko' => $request->kepala_toko,
                    'bayar_nominal' => $bayarNominal,
                    'kembalian' => $kembalian,
                ]);

                foreach ($processedItems as $pItem) {
                    NotaItem::create([
                        'nota_penjualan_id' => $nota->id,
                        'nama_barang' => $pItem['nama_barang'],
                        'qty' => $pItem['qty'],
                        'satuan' => $pItem['satuan'],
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
                    'message' => "Nota {$nota->kode_nota} berhasil dibuat dengan status Pending.",
                    'kode_nota' => $nota->kode_nota,
                    'nota_id' => $nota->id,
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
            'items' => $nota->items,
            'total' => $nota->total,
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
        $authResult = $this->supervisorAuth->verify($request->nip, $request->password, $nota->laporanHarian->kode_toko);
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
}
