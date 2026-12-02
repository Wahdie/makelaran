<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotaItem extends Model
{
    use HasFactory;

    protected $connection = 'db_makelaran';

    protected $table = 'nota_item';

    protected $fillable = [
        'nota_penjualan_id',
        'nama_barang',
        'qty',
        'satuan',
        'harga_satuan',
        'total',
    ];

    protected $casts = [
        'qty' => 'decimal:2',
        'harga_satuan' => 'decimal:2',
        'total' => 'decimal:2',
    ];

    public function notaPenjualan(): BelongsTo
    {
        return $this->belongsTo(NotaPenjualan::class, 'nota_penjualan_id');
    }
}
