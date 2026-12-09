<?php

namespace App\Services\Admin;

use App\Models\AdminUser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AdminAccessService
{
    public function __construct(
        protected ?AdminAreaScopeService $adminAreaScope = null
    ) {}

    /**
     * Cek apakah user memiliki izin akses Dashboard Admin Makelaran
     * (khusus Super Admin HO melalui link `makelaran_super_admin`).
     */
    public function hasAccess(AdminUser $user, bool $fresh = false): bool
    {
        return $this->isSuperAdmin($user, $fresh);
    }

    /**
     * Cek apakah user memiliki kapabilitas Super Admin (Akunting HO: `makelaran_super_admin`).
     */
    public function isSuperAdmin(AdminUser $user, bool $fresh = false): bool
    {
        if (! $user->isActive()) {
            return false;
        }

        $linkName = (string) config('makelaran.super_admin_link', 'makelaran_super_admin');
        if ($linkName === '') {
            return false;
        }

        return $this->hasLinkCapability($user, $linkName, $fresh);
    }

    /**
     * Cek apakah user merupakan Admin Area secara otomatis dari struktur organisasi `db_wamb`:
     * user aktif + Departemen Area (`id_departemen = 21`) + jabatan Staff (`id_jabatan = 6`)
     * atau Kepala Admin (`id_jabatan = 18`) + Sub Departemen Area valid
     * (`departemenId = 21`, `kd_sub_srt` berawalan `ADMA-`).
     * Tidak membutuhkan role/link manual di `db_wamb`.
     */
    public function isAdminArea(AdminUser $user, bool $fresh = false): bool
    {
        if (! $user->isActive()) {
            return false;
        }

        $scopeService = $this->adminAreaScope ?? app(AdminAreaScopeService::class);

        return $scopeService->resolveScope($user, $fresh)['allowed'];
    }

    /**
     * Cek apakah user memiliki salah satu kapabilitas panel `/admin` (Super Admin atau Admin Area).
     */
    public function hasAnyPanelAccess(AdminUser $user, bool $fresh = false): bool
    {
        return $this->isSuperAdmin($user, $fresh) || $this->isAdminArea($user, $fresh);
    }

    /**
     * Tentukan route beranda default setelah login guard `admin`.
     */
    public function defaultHomeRoute(AdminUser $user): string
    {
        if ($this->isSuperAdmin($user)) {
            return 'admin.dashboard';
        }

        if ($this->isAdminArea($user)) {
            return 'admin.setoran.index';
        }

        return 'login';
    }

    /**
     * Cek apakah user memiliki link penanda tertentu di db_wamb (dengan cache TTL <= 300s).
     */
    public function hasLinkCapability(AdminUser $user, string $linkName, bool $fresh = false): bool
    {
        if (! $user->isActive() || $linkName === '') {
            return false;
        }

        $cacheKey = $this->cacheKey((int) $user->id, $linkName);
        $ttl = min(300, max(0, (int) config('makelaran.admin_access_cache_ttl', 300)));

        if ($fresh || $ttl === 0) {
            $allowed = $this->checkDatabaseAccess($user, $linkName);
            if ($ttl > 0) {
                Cache::put($cacheKey, $allowed, $ttl);
            }

            return $allowed;
        }

        return (bool) Cache::remember($cacheKey, $ttl, fn () => $this->checkDatabaseAccess($user, $linkName));
    }

    /**
     * Hapus cache izin akses seluruh kapabilitas untuk user tertentu.
     */
    public function clearCache(int $userId): void
    {
        $links = array_unique(array_filter([
            (string) config('makelaran.super_admin_link', 'makelaran_super_admin'),
        ]));

        foreach ($links as $linkName) {
            Cache::forget($this->cacheKey($userId, $linkName));
        }
    }

    /**
     * Query langsung (read-only) ke db_wamb untuk memverifikasi rantai izin user.
     */
    protected function checkDatabaseAccess(AdminUser $user, string $linkName): bool
    {
        $db = DB::connection('db_wamb');

        // Kumpulkan semua role_id milik user dari pivot `role_detail` (utama) dan kolom legacy `user.role_id`
        $roleIds = $db->table('role_detail')
            ->where('user_id', $user->id)
            ->whereNotNull('role_id')
            ->pluck('role_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (! empty($user->role_id)) {
            $roleIds[] = (int) $user->role_id;
        }

        $roleIds = array_values(array_unique(array_filter($roleIds)));
        if (empty($roleIds)) {
            return false;
        }

        return $db->table('link_role')
            ->join('role', 'role.id', '=', 'link_role.role_id')
            ->join('link', 'link.id', '=', 'link_role.link_id')
            ->whereIn('link_role.role_id', $roleIds)
            ->where('link.nama', $linkName)
            ->whereNull('role.deleted_at')
            ->whereNull('link.deleted_at')
            ->exists();
    }

    protected function cacheKey(int $userId, string $linkName): string
    {
        return "makelaran:admin_access:{$userId}:{$linkName}";
    }
}
