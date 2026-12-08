<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProdukController extends Controller
{
    /**
     * Search product for autocomplete and Select2 from db_wamb.tmabrg.
     */
    public function search(Request $request)
    {
        $q = trim($request->query('q', ''));

        if (empty($q)) {
            try {
                $popular = DB::connection('db_wamb')->table('tmabrg')
                    ->where('Aktif', 1)
                    ->orderBy('BrNm')
                    ->limit(20)
                    ->get([
                        'Id as id',
                        'BrNm as nama_barang',
                        'BrKd as kode_barang',
                    ])
                    ->map(fn ($row) => [
                        'id' => $row->id,
                        'kode_barang' => trim((string) ($row->kode_barang ?? '')),
                        'nama_barang' => trim((string) ($row->nama_barang ?? '')),
                    ]);

                return response()->json($popular);
            } catch (\Exception $e) {
                return response()->json([]);
            }
        }

        $results = collect();

        // 1. Cari dari db_wamb.tmabrg (database master produk Warna Abadi)
        try {
            $wambBarang = DB::connection('db_wamb')->table('tmabrg')
                ->where('Aktif', 1)
                ->where(function ($query) use ($q) {
                    $query->where('BrNm', 'like', '%'.$q.'%')
                        ->orWhere('BrKd', 'like', '%'.$q.'%');
                })
                ->limit(30)
                ->get([
                    'Id as id',
                    'BrNm as nama_barang',
                    'BrKd as kode_barang',
                ])
                ->map(fn ($row) => (object) [
                    'id' => $row->id,
                    'kode_barang' => trim((string) ($row->kode_barang ?? '')),
                    'nama_barang' => trim((string) ($row->nama_barang ?? '')),
                ]);

            $results = $results->merge($wambBarang);
        } catch (\Exception $e) {
            // Fallback jika wamb.tmabrg ada kendala
        }

        // 2. Cari dari db_makelaran.product (produk custom makelaran)
        try {
            $mklProduct = Product::where('nama_barang', 'like', '%'.$q.'%')
                ->limit(15)
                ->get(['id', 'nama_barang']);

            foreach ($mklProduct as $mp) {
                if (! $results->contains('nama_barang', $mp->nama_barang)) {
                    $results->push((object) [
                        'id' => $mp->id,
                        'nama_barang' => $mp->nama_barang,
                        'kode_barang' => null,
                    ]);
                }
            }
        } catch (\Exception $e) {
        }

        return response()->json($results->values());
    }
}
