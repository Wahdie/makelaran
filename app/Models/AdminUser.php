<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Foundation\Auth\User as Authenticatable;

class AdminUser extends Authenticatable
{
    public const STATUS_ACTIVE = 2;

    public const STATUS_RESIGN = 3;

    public const HAPUS_ACTIVE = 1;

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
     * Terapkan filter standar "user aktif" db_wamb.user pada Query Builder maupun Eloquent Builder:
     * status = 2 (Aktif), (hapus IS NULL OR hapus = 1), deleted_at IS NULL.
     *
     * @template TBuilder of EloquentBuilder|QueryBuilder
     *
     * @param  TBuilder  $query
     * @return TBuilder
     */
    public static function applyActiveConstraint(EloquentBuilder|QueryBuilder $query, string $prefix = ''): EloquentBuilder|QueryBuilder
    {
        $col = $prefix !== '' ? rtrim($prefix, '.').'.' : '';

        return $query
            ->where($col.'status', self::STATUS_ACTIVE)
            ->where(function ($q) use ($col) {
                $q->whereNull($col.'hapus')->orWhere($col.'hapus', self::HAPUS_ACTIVE);
            })
            ->whereNull($col.'deleted_at');
    }

    /**
     * Scope Eloquent standar untuk user aktif db_wamb.user.
     */
    public function scopeActive(EloquentBuilder $query): EloquentBuilder
    {
        return self::applyActiveConstraint($query);
    }

    /**
     * Cek apakah akun karyawan berstatus aktif di db_wamb.user.
     * Hasil inspeksi nyata: status=2 (Aktif), status=3 (Resign), hapus=1/NULL (aktif), hapus=0 (terhapus), deleted_at IS NULL.
     */
    public function isActive(): bool
    {
        return (int) $this->status === self::STATUS_ACTIVE
            && ($this->hapus === null || (int) $this->hapus === self::HAPUS_ACTIVE)
            && $this->deleted_at === null;
    }

    public function getAuthPassword(): string
    {
        return (string) ($this->password ?? '');
    }
}
