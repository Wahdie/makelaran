<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SetoranLabaApproval extends Model
{
    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $connection = 'db_makelaran';

    protected $table = 'setoran_laba_approval';

    protected $fillable = [
        'laporan_harian_id',
        'status',
        'nominal',
        'decided_by',
        'decided_name',
        'decided_at',
        'bukti_path',
        'alasan_tolak',
        'catatan',
    ];

    protected $casts = [
        'laporan_harian_id' => 'integer',
        'nominal' => 'decimal:2',
        'decided_by' => 'integer',
        'decided_at' => 'datetime',
    ];

    public function laporanHarian(): BelongsTo
    {
        return $this->belongsTo(LaporanHarian::class, 'laporan_harian_id');
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }
}
