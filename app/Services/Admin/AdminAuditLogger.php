<?php

namespace App\Services\Admin;

use App\Models\AdminAuditLog;
use App\Models\AdminUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Pencatat jejak audit aktivitas sensitif pada Dashboard Admin (login, ekspor, buka lampiran)
 * ke tabel db_makelaran.admin_audit_logs.
 */
class AdminAuditLogger
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function log(
        string $action,
        ?Request $request = null,
        ?AdminUser $admin = null,
        ?string $targetType = null,
        int|string|null $targetId = null,
        array $metadata = []
    ): ?AdminAuditLog {
        $resolvedAdmin = $admin ?? Auth::guard('admin')->user();
        $resolvedRequest = $request ?? (app()->bound('request') ? request() : null);

        try {
            return AdminAuditLog::create([
                'admin_user_id' => $resolvedAdmin instanceof AdminUser ? $resolvedAdmin->id : null,
                'admin_nip' => $resolvedAdmin instanceof AdminUser ? $resolvedAdmin->nip : null,
                'admin_nama' => $resolvedAdmin instanceof AdminUser ? $resolvedAdmin->nama : null,
                'action' => $action,
                'target_type' => $targetType,
                'target_id' => $targetId !== null ? (string) $targetId : null,
                'metadata' => ! empty($metadata) ? $metadata : null,
                'ip_address' => $resolvedRequest?->ip(),
                'user_agent' => $resolvedRequest ? mb_substr((string) $resolvedRequest->userAgent(), 0, 255) : null,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Gagal mencatat admin_audit_logs', [
                'action' => $action,
                'target_type' => $targetType,
                'target_id' => $targetId,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }
}
