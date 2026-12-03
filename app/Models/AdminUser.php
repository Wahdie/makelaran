<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class AdminUser extends Authenticatable
{
    /**
     * Database pusat Warna Abadi — STRICTLY READ-ONLY dari aplikasi ini.
     */
    protected $connection = 'db_wamb';

    protected $table = 'user';

    protected $primaryKey = 'id';

    public $timestamps = true;

    protected $hidden = [
        'password',
        'token',
    ];

    protected function casts(): array
    {
        return [
            'status' => 'integer',
            'hapus' => 'integer',
            'role_id' => 'integer',
            'id_jabatan' => 'integer',
        ];
    }

    /**
     * Pastikan Laravel tidak pernah menulis remember_token ke db_wamb.user (read-only).
     */
    public function getRememberTokenName(): ?string
    {
        return null;
    }

    /**
     * Cek apakah akun karyawan berstatus aktif di db_wamb.user.
     * Hasil inspeksi nyata: status=2 (Aktif), status=3 (Resign), hapus=1 (tidak dihapus), deleted_at IS NULL.
     */
    public function isActive(): bool
    {
        return (int) $this->status === 2
            && ($this->hapus === null || (int) $this->hapus === 1)
            && $this->deleted_at === null;
    }

    public function getAuthPassword(): string
    {
        return (string) ($this->password ?? '');
    }
}
