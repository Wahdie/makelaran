<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdminAuditLog extends Model
{
    protected $connection = 'db_makelaran';

    protected $table = 'admin_audit_logs';

    public $timestamps = false;

    protected $fillable = [
        'admin_user_id',
        'admin_nip',
        'admin_nama',
        'action',
        'target_type',
        'target_id',
        'metadata',
        'ip_address',
        'user_agent',
        'created_at',
    ];

    protected $casts = [
        'metadata' => 'array',
        'created_at' => 'datetime',
    ];
}
