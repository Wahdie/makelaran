<?php

namespace App\Services\Admin;

use App\Models\AdminUser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AdminAccessService
{
    /**
     * Cek apakah user memiliki izin akses Dashboard Admin Makelaran
     * melalui rantai: (role_detail ATAU user.role_id) -> role -> link_role -> link.
     */
    public function hasAccess(AdminUser $user, bool $fresh = false): bool
    {
        if (! $user->isActive()) {
            return false;
        }

        $linkName = (string) config('makelaran.admin_access_link', 'makelaran_admin');
        if ($linkName === '') {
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
     * Hapus cache izin akses untuk user tertentu.
     */
    public function clearCache(int $userId): void
    {
        $linkName = (string) config('makelaran.admin_access_link', 'makelaran_admin');
        Cache::forget($this->cacheKey($userId, $linkName));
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
