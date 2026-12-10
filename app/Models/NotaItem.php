<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NotaItem extends Model
{
    use HasFactory;

    protected $connection = 'db_makelaran';

    protected $table = 'nota_item';

    protected $fillable = [
        'nota_penjualan_id',
        'kode_barang',
        'nama_barang',
        'qty',
        'harga_satuan',
        'total',
    ];

    /**
     * Format tampilan standar: "KODE - Nama Barang" jika kode_barang terisi, atau "Nama Barang" saja.
     */
    public function getDisplayNamaAttribute(): string
    {
        $kode = trim((string) ($this->kode_barang ?? ''));

        return $kode !== '' ? "{$kode} - {$this->nama_barang}" : (string) $this->nama_barang;
    }

    protected $casts = [
        'qty' => 'decimal:2',
        'harga_satuan' => 'decimal:2',
        'total' => 'decimal:2',
    ];

    public function notaPenjualan(): BelongsTo
    {
        return $this->belongsTo(NotaPenjualan::class, 'nota_penjualan_id');
    }

    public function barkosSyncLogs(): HasMany
    {
        return $this->hasMany(BarkosSyncLog::class, 'nota_item_id');
    }
}
