<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NotaPenjualan extends Model
{
    use HasFactory;

    protected $connection = 'db_makelaran';

    protected $table = 'nota_penjualan';

    protected $fillable = [
        'laporan_harian_id',
        'kode_nota',
        'status',
        'kasir',
        'sales',
        'kepala_toko',
        'bayar_nominal',
        'kembalian',
        'print_count',
        'approved_by',
        'approved_at',
    ];

    protected $casts = [
        'approved_at' => 'datetime',
        'bayar_nominal' => 'float',
        'kembalian' => 'float',
        'print_count' => 'integer',
    ];

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function laporanHarian(): BelongsTo
    {
        return $this->belongsTo(LaporanHarian::class, 'laporan_harian_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(NotaItem::class, 'nota_penjualan_id');
    }

    public function getTotalAttribute(): float
    {
        return (float) $this->items->sum('total');
    }
}
