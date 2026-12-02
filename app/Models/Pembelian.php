<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Pembelian extends Model
{
    use HasFactory, SoftDeletes;

    protected $connection = 'db_makelaran';

    protected $table = 'pembelian';

    protected $fillable = [
        'laporan_harian_id',
        'nama_supplier',
        'harga_total',
        'attachment_path',
        'keterangan',
        'deleted_by',
    ];

    protected $casts = [
        'harga_total' => 'decimal:2',
    ];

    public function laporanHarian(): BelongsTo
    {
        return $this->belongsTo(LaporanHarian::class, 'laporan_harian_id');
    }
}
