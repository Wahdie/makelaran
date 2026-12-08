<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePembelianRequest;
use App\Models\LaporanHarian;
use App\Models\Pembelian;
use App\Services\GuardTransaksiHarian;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class PembelianController extends Controller
{
    public function __construct(
        protected GuardTransaksiHarian $guardTransaksi
    ) {}

    /**
     * Store a newly created purchase.
     */
    public function store(StorePembelianRequest $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validated();
        $laporan = LaporanHarian::findOrFail($validated['laporan_harian_id']);

        // IDOR Check: Pastikan user hanya dapat menambah pembelian pada toko miliknya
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

        // Guard A12 & status tutup buku
        $guard = $this->guardTransaksi->checkWriteAllowed($laporan, 'tambah_pembelian');
        if (! $guard['allowed']) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $guard['message'],
                ], $guard['status']);
            }

            return back()->with('error', $guard['message']);
        }

        $disk = config('filesystems.attachment_disk', 'local');
        $safeKodeToko = str_replace(['/', '\\'], '-', $laporan->kode_toko);
        $tahun = $laporan->tanggal ? $laporan->tanggal->format('Y') : date('Y');
        $bulan = $laporan->tanggal ? $laporan->tanggal->format('m') : date('m');
        $directory = "pembelian/{$safeKodeToko}/{$tahun}/{$bulan}";

        // Simpan file ke disk lampiran privat terpartisi
        $attachmentPath = null;
        if ($request->hasFile('attachment')) {
            $attachmentPath = $request->file('attachment')->store($directory, $disk);
        }

        try {
            $pembelian = Pembelian::create([
                'laporan_harian_id' => $laporan->id,
                'nama_supplier' => $validated['nama_supplier'],
                'harga_total' => $validated['harga_total'],
                'keterangan' => $validated['keterangan'] ?? null,
                'attachment_path' => $attachmentPath,
            ]);
        } catch (\Throwable $e) {
            // Hapus file yatim (orphan) jika insert DB gagal
            if ($attachmentPath && Storage::disk($disk)->exists($attachmentPath)) {
                Storage::disk($disk)->delete($attachmentPath);
            }
            throw $e;
        }

        // Rekalkulasi saldo berjalan untuk hari-hari berikutnya
        LaporanHarian::recalculateCascadeSaldo($laporan->tanggal, $laporan->kode_toko);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Entri pembelian berhasil disimpan.',
                'data' => $pembelian,
            ]);
        }

        return redirect()->route('harian.index', ['tanggal' => $laporan->tanggal->format('Y-m-d')])
            ->with('success', 'Entri pembelian berhasil ditambahkan.');
    }

    /**
     * Remove the specified purchase.
     */
    public function destroy(int|string $id): JsonResponse|RedirectResponse
    {
        $pembelian = Pembelian::with('laporanHarian')->findOrFail($id);
        $laporan = $pembelian->laporanHarian;

        // IDOR Check: Pastikan user hanya dapat menghapus pembelian toko miliknya
        $currentStore = session('kode_toko') ?? Auth::guard('makelaran')->user()?->kode_toko;
        if (! $laporan || ! $currentStore || $laporan->kode_toko !== $currentStore) {
            if (request()->expectsJson() || request()->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak: Anda tidak memiliki wewenang untuk toko ini.',
                ], 403);
            }
            abort(403, 'Akses ditolak: Anda tidak memiliki wewenang untuk toko ini.');
        }

        // Guard A12 & status tutup buku
        $guard = $this->guardTransaksi->checkWriteAllowed($laporan, 'hapus_pembelian');
        if (! $guard['allowed']) {
            if (request()->expectsJson() || request()->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $guard['message'],
                ], $guard['status']);
            }

            return back()->with('error', $guard['message']);
        }

        // Soft delete entri pembelian, catat user yang menghapus, dan pertahankan file bukti transaksi (S2)
        $pembelian->deleted_by = Auth::guard('makelaran')->id() ?? Auth::id();
        $pembelian->save();
        $pembelian->delete();

        // Rekalkulasi saldo berjalan untuk hari-hari berikutnya
        LaporanHarian::recalculateCascadeSaldo($laporan->tanggal, $laporan->kode_toko);

        if (request()->expectsJson() || request()->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Entri pembelian berhasil dihapus.',
            ]);
        }

        return redirect()->route('harian.index', ['tanggal' => $laporan->tanggal->format('Y-m-d')])
            ->with('success', 'Entri pembelian berhasil dihapus.');
    }

    /**
     * Download or view attachment with authorization check.
     */
    public function attachment(int|string $id): Response
    {
        $pembelian = Pembelian::with('laporanHarian')->findOrFail($id);
        $laporan = $pembelian->laporanHarian;

        // IDOR Check: Hanya pengguna dari cabang toko bersangkutan yang berhak melihat bukti transaksi
        $currentStore = session('kode_toko') ?? Auth::guard('makelaran')->user()?->kode_toko;
        if (! $laporan || ! $currentStore || $laporan->kode_toko !== $currentStore) {
            abort(403, 'Akses ditolak: Anda tidak memiliki hak akses untuk file bukti transaksi toko ini.');
        }

        if (! $pembelian->attachment_path) {
            abort(404, 'Attachment file tidak ditemukan.');
        }

        $disk = config('filesystems.attachment_disk', 'local');
        if (Storage::disk($disk)->exists($pembelian->attachment_path)) {
            return Storage::disk($disk)->response($pembelian->attachment_path);
        }

        if (Storage::disk('local')->exists($pembelian->attachment_path)) {
            return Storage::disk('local')->response($pembelian->attachment_path);
        }

        if (Storage::disk('public')->exists($pembelian->attachment_path)) {
            return Storage::disk('public')->response($pembelian->attachment_path);
        }

        abort(404, 'File lampiran tidak ditemukan pada server.');
    }
}
