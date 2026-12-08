<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Services\Admin\AdminAccessService;
use App\Services\SupervisorAuthService;
use App\Support\LegacyPasswordVerifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class UserActiveStatusFilterTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, string> */
    protected array $connectionsToTransact = ['db_makelaran'];

    /**
     * Ambil 1 user aktif (status=2, hapus=1/NULL, deleted_at IS NULL) dengan link role nyata di db_wamb.
     *
     * @return array{user: AdminUser, link_name: string}|null
     */
    protected function findActiveAdminFixture(): ?array
    {
        $row = AdminUser::applyActiveConstraint(
            DB::connection('db_wamb')
                ->table('role_detail')
                ->join('user', 'user.id', '=', 'role_detail.user_id')
                ->join('role', 'role.id', '=', 'role_detail.role_id')
                ->join('link_role', 'link_role.role_id', '=', 'role.id')
                ->join('link', 'link.id', '=', 'link_role.link_id')
                ->whereNull('role.deleted_at')
                ->whereNull('link.deleted_at')
                ->whereNotNull('user.nip')
                ->where('user.nip', '!=', ''),
            'user'
        )->select('user.id', 'link.nama as link_name')->first();

        if (! $row) {
            return null;
        }

        $user = AdminUser::find($row->id);

        return $user ? ['user' => $user, 'link_name' => (string) $row->link_name] : null;
    }

    /**
     * Kumpulkan sampel nyata user tidak aktif dari db_wamb.user (read-only):
     * - resign (status = 3)
     * - hapus = 0
     * - deleted_at IS NOT NULL
     *
     * @return array<string, AdminUser>
     */
    protected function findInactiveUsers(): array
    {
        $result = [];

        $resign = AdminUser::where('status', AdminUser::STATUS_RESIGN)
            ->whereNotNull('nip')
            ->where('nip', '!=', '')
            ->whereNotNull('tkkd')
            ->where('tkkd', '!=', '')
            ->first();
        if ($resign) {
            $result['resign'] = $resign;
        }

        $hapusZero = AdminUser::where('hapus', 0)
            ->whereNotNull('nip')
            ->where('nip', '!=', '')
            ->first();
        if ($hapusZero) {
            $result['hapus_zero'] = $hapusZero;
        }

        $softDeleted = AdminUser::whereNotNull('deleted_at')
            ->whereNotNull('nip')
            ->where('nip', '!=', '')
            ->first();
        if ($softDeleted) {
            $result['soft_deleted'] = $softDeleted;
        }

        return $result;
    }

    public function test_admin_user_active_scope_and_is_active_reject_resign_hapus_and_deleted(): void
    {
        $active = AdminUser::active()->whereNotNull('nip')->where('nip', '!=', '')->first();
        $this->assertNotNull($active);
        $this->assertTrue($active->isActive());

        $inactives = $this->findInactiveUsers();
        $this->assertArrayHasKey('resign', $inactives, 'Data resign (status=3) harus tersedia di db_wamb.user.');
        $this->assertArrayHasKey('hapus_zero', $inactives, 'Data hapus=0 harus tersedia di db_wamb.user.');
        $this->assertArrayHasKey('soft_deleted', $inactives, 'Data deleted_at IS NOT NULL harus tersedia di db_wamb.user.');

        foreach ($inactives as $label => $inactive) {
            $this->assertFalse($inactive->isActive(), "User {$label} tidak boleh dianggap aktif oleh isActive().");
            $this->assertNull(
                AdminUser::active()->where('id', $inactive->id)->first(),
                "User {$label} tidak boleh lolos scope AdminUser::active()."
            );
        }
    }

    public function test_supervisor_and_kasir_verification_accept_active_and_reject_inactive_with_generic_error(): void
    {
        $service = app(SupervisorAuthService::class);

        // 1. Cari 1 toko aktif + Kepala Toko aktif
        $storeWithKpl = DB::connection('db_wamb')->table('store')
            ->where('status', 1)
            ->where('hapus', 1)
            ->whereNull('deleted_at')
            ->where('status_toko', 1)
            ->whereNotNull('nip_kpltoko')
            ->where('nip_kpltoko', '!=', '')
            ->get(['kode_toko', 'nip_kpltoko'])
            ->first(function ($s) {
                $u = AdminUser::active()->where('nip', trim((string) $s->nip_kpltoko))->first();

                return $u && LegacyPasswordVerifier::verify('123456', $u->getAuthPassword());
            });

        $this->assertNotNull($storeWithKpl, 'Minimal 1 toko aktif dengan Kepala Toko aktif berpassword lokal diperlukan.');
        $kodeToko = trim((string) $storeWithKpl->kode_toko);
        $kplNip = trim((string) $storeWithKpl->nip_kpltoko);

        RateLimiter::clear('supervisor_auth:'.$kplNip);
        $okSup = $service->verify($kplNip, '123456', $kodeToko, false);
        $this->assertTrue($okSup['success'], 'Kepala Toko aktif harus diterima SupervisorAuthService::verify().');

        // 2. Kasir aktif pada toko tersebut
        $activeKasir = AdminUser::active()
            ->where('tkkd', $kodeToko)
            ->whereNotNull('nip')
            ->where('nip', '!=', '')
            ->get()
            ->first(fn (AdminUser $u) => LegacyPasswordVerifier::verify('123456', $u->getAuthPassword()));

        $this->assertNotNull($activeKasir, 'Minimal 1 petugas aktif pada toko uji diperlukan.');
        RateLimiter::clear('kasir_auth:'.trim((string) $activeKasir->nip));
        $okKasir = $service->verifyKasir(trim((string) $activeKasir->nip), '123456', $kodeToko);
        $this->assertTrue($okKasir['success'], 'Petugas aktif toko harus diterima SupervisorAuthService::verifyKasir().');

        // 3. Semua user nonaktif (resign status=3, hapus=0, deleted_at terisi) wajib ditolak
        // dengan pesan error generik (tidak membocorkan status resign/hapus).
        $inactives = $this->findInactiveUsers();
        foreach ($inactives as $label => $inactive) {
            $nip = trim((string) $inactive->nip);
            $targetToko = trim((string) ($inactive->tkkd ?? '')) !== '' ? trim((string) $inactive->tkkd) : $kodeToko;
            // Pastikan store target ada di db_wamb.store agar test benar-benar melewati lookup store dan mengetes filter user
            $storeExists = DB::connection('db_wamb')->table('store')->where('kode_toko', $targetToko)->exists();
            $effectiveToko = $storeExists ? $targetToko : $kodeToko;

            RateLimiter::clear('supervisor_auth:'.$nip);
            $resSup = $service->verify($nip, '123456', $effectiveToko, true);
            $this->assertFalse($resSup['success'], "Supervisor verify harus menolak user {$label}.");
            $this->assertSame('NIP atau password yang Anda masukkan tidak sesuai.', $resSup['message']);
            RateLimiter::clear('supervisor_auth:'.$nip);

            RateLimiter::clear('kasir_auth:'.$nip);
            $resKasir = $service->verifyKasir($nip, '123456', $effectiveToko);
            $this->assertFalse($resKasir['success'], "Kasir verify harus menolak user {$label}.");
            $this->assertSame('NIP atau password kasir yang Anda masukkan tidak sesuai.', $resKasir['message']);
            RateLimiter::clear('kasir_auth:'.$nip);
        }
    }

    public function test_unified_login_and_admin_login_reject_resign_hapus_and_deleted_with_generic_error(): void
    {
        $fixture = $this->findActiveAdminFixture();
        $this->assertNotNull($fixture);

        // 1. User aktif diterima pada unified login (/login) & admin login (/admin/login)
        $activeUser = $fixture['user'];
        if (LegacyPasswordVerifier::verify('123456', $activeUser->getAuthPassword())) {
            config(['makelaran.super_admin_link' => $fixture['link_name']]);

            RateLimiter::clear('admin_login:'.strtolower((string) $activeUser->nip));
            $this->withServerVariables(['REMOTE_ADDR' => '10.99.2.1'])
                ->post(route('login'), [
                    'username' => $activeUser->nip,
                    'password' => '123456',
                ])->assertRedirect(route('admin.dashboard'));
            $this->assertAuthenticatedAs($activeUser, 'admin');
            auth('admin')->logout();

            RateLimiter::clear('admin_login:'.strtolower((string) $activeUser->nip));
            $this->withServerVariables(['REMOTE_ADDR' => '10.99.2.2'])
                ->post(route('admin.login.submit'), [
                    'nip' => $activeUser->nip,
                    'password' => '123456',
                ])->assertRedirect(route('admin.dashboard'));
            $this->assertAuthenticatedAs($activeUser, 'admin');
            auth('admin')->logout();
        }

        // 2. User nonaktif (resign, hapus=0, deleted_at terisi) wajib ditolak di /login dan /admin/login
        // dengan pesan error generik.
        $inactives = $this->findInactiveUsers();
        $ipIdx = 10;
        foreach ($inactives as $label => $inactive) {
            $nip = trim((string) $inactive->nip);
            $throttleKey = 'admin_login:'.strtolower($nip);

            RateLimiter::clear($throttleKey);
            $unifiedRes = $this->withServerVariables(['REMOTE_ADDR' => '10.99.2.'.$ipIdx++])
                ->post(route('login'), [
                    'username' => $nip,
                    'password' => '123456',
                ]);
            $unifiedRes->assertSessionHasErrors('username');
            $this->assertSame(
                'Username / NIP atau password yang dimasukkan salah.',
                (string) session('errors')->first('username'),
                "Unified login harus menolak user {$label} dengan pesan generik."
            );
            $this->assertGuest('admin');

            RateLimiter::clear($throttleKey);
            $adminRes = $this->withServerVariables(['REMOTE_ADDR' => '10.99.2.'.$ipIdx++])
                ->post(route('admin.login.submit'), [
                    'nip' => $nip,
                    'password' => '123456',
                ]);
            $adminRes->assertSessionHasErrors('nip');
            $this->assertSame(
                'NIP atau password yang dimasukkan salah.',
                (string) session('errors')->first('nip'),
                "Admin login harus menolak user {$label} dengan pesan generik."
            );
            $this->assertGuest('admin');
            RateLimiter::clear($throttleKey);
        }
    }

    public function test_admin_access_service_and_middlewares_reject_inactive_user_even_with_valid_role_link(): void
    {
        $fixture = $this->findActiveAdminFixture();
        $this->assertNotNull($fixture);

        $service = app(AdminAccessService::class);
        config(['makelaran.super_admin_link' => $fixture['link_name']]);

        // Kontrol: user aktif asli diterima
        $this->assertTrue($service->isSuperAdmin($fixture['user'], true));

        // Simulasi in-memory pada salinan model (tanpa menulis ke db_wamb):
        // (1) status = 3 (Resign), (2) hapus = 0, (3) deleted_at terisi
        $variants = [
            'resign' => ['status' => AdminUser::STATUS_RESIGN],
            'hapus_zero' => ['hapus' => 0],
            'soft_deleted' => ['deleted_at' => now()->toDateTimeString()],
        ];

        foreach ($variants as $label => $overrides) {
            $clone = clone $fixture['user'];
            foreach ($overrides as $attr => $val) {
                $clone->setAttribute($attr, $val);
            }

            $this->assertFalse($clone->isActive(), "Varian {$label} tidak boleh aktif.");
            $this->assertFalse($service->isSuperAdmin($clone, true), "AdminAccessService::isSuperAdmin harus menolak varian {$label}.");
            $this->assertFalse($service->isAreaManager($clone, true), "AdminAccessService::isAreaManager harus menolak varian {$label}.");

            // Middleware EnsureAdminAccess harus menolak & logout
            $this->actingAs($clone, 'admin')
                ->get(route('admin.dashboard'))
                ->assertRedirect(route('login'));
            $this->assertGuest('admin');

            // Middleware EnsureAdminCapability harus menolak (401 JSON / redirect)
            $this->actingAs($clone, 'admin')
                ->getJson(route('admin.scanner.index'))
                ->assertStatus(401);
            auth('admin')->logout();
        }
    }
}
