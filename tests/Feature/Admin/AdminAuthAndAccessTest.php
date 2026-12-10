<?php

namespace Tests\Feature\Admin;

use App\Models\AdminUser;
use App\Models\User;
use App\Services\Admin\AdminAccessService;
use App\Support\LegacyPasswordVerifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Mockery;
use Tests\TestCase;

class AdminAuthAndAccessTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * @var array<int, string>
     */
    protected array $connectionsToTransact = ['db_makelaran'];

    protected function tearDown(): void
    {
        RateLimiter::clear('admin_login:test_lockout_nip');
        parent::tearDown();
    }

    /**
     * Ambil 1 user aktif (status=2) dari db_wamb (read-only) yang terhubung ke link nyata via role_detail.
     *
     * @return array{user: AdminUser, link_name: string}|null
     */
    protected function findActiveUserWithRealRoleDetailLink(): ?array
    {
        $row = DB::connection('db_wamb')
            ->table('role_detail')
            ->join('user', 'user.id', '=', 'role_detail.user_id')
            ->join('role', 'role.id', '=', 'role_detail.role_id')
            ->join('link_role', 'link_role.role_id', '=', 'role.id')
            ->join('link', 'link.id', '=', 'link_role.link_id')
            ->where('user.status', 2)
            ->where(fn ($q) => $q->whereNull('user.hapus')->orWhere('user.hapus', 1))
            ->whereNull('user.deleted_at')
            ->whereNull('role.deleted_at')
            ->whereNull('link.deleted_at')
            ->whereNotNull('user.nip')
            ->where('user.nip', '!=', '')
            ->select('user.id', 'link.nama as link_name')
            ->first();

        if (! $row) {
            return null;
        }

        $user = AdminUser::find($row->id);

        return $user ? ['user' => $user, 'link_name' => $row->link_name] : null;
    }

    /**
     * Ambil 1 user aktif (status=2) yang memiliki role lewat kolom legacy user.role_id.
     *
     * @return array{user: AdminUser, link_name: string}|null
     */
    protected function findActiveUserWithLegacyRoleIdLink(): ?array
    {
        $row = DB::connection('db_wamb')
            ->table('user')
            ->join('role', 'role.id', '=', 'user.role_id')
            ->join('link_role', 'link_role.role_id', '=', 'role.id')
            ->join('link', 'link.id', '=', 'link_role.link_id')
            ->where('user.status', 2)
            ->where(fn ($q) => $q->whereNull('user.hapus')->orWhere('user.hapus', 1))
            ->whereNull('user.deleted_at')
            ->whereNull('role.deleted_at')
            ->whereNull('link.deleted_at')
            ->whereNotNull('user.role_id')
            ->select('user.id', 'link.nama as link_name')
            ->first();

        if (! $row) {
            return null;
        }

        $user = AdminUser::find($row->id);

        return $user ? ['user' => $user, 'link_name' => $row->link_name] : null;
    }

    public function test_unauthenticated_user_cannot_access_admin_and_is_redirected_to_login(): void
    {
        $response = $this->get(route('admin.dashboard'));
        $response->assertRedirect(route('login'));

        $jsonResponse = $this->getJson(route('admin.dashboard'));
        $jsonResponse->assertStatus(401);
    }

    public function test_admin_login_redirects_to_unified_login_page(): void
    {
        $response = $this->get(route('admin.login'));
        $response->assertRedirect(route('login'));

        $loginPage = $this->get(route('login'));
        $loginPage->assertStatus(200);
        $loginPage->assertSee('Username Toko / NIP Admin');
        $loginPage->assertDontSee('name="remember"', false);
        $loginPage->assertDontSee('Ingat akun ini');

        $this->assertNull((new User)->getRememberTokenName());
        $this->assertNull((new AdminUser)->getRememberTokenName());
    }

    public function test_store_account_logged_into_makelaran_guard_cannot_access_admin(): void
    {
        $storeUser = User::first();
        if (! $storeUser) {
            $this->markTestSkipped('Tidak ada akun toko di db_wamb.store.');
        }

        $response = $this->actingAs($storeUser, 'makelaran')
            ->withSession(['kode_toko' => $storeUser->kode_toko])
            ->get(route('admin.dashboard'));

        $response->assertRedirect(route('login'));
    }

    public function test_admin_account_cannot_access_store_pages(): void
    {
        $fixture = $this->findActiveUserWithRealRoleDetailLink();
        if (! $fixture) {
            $this->markTestSkipped('Tidak ada user aktif dengan role_detail di db_wamb.');
        }

        $response = $this->actingAs($fixture['user'], 'admin')
            ->get(route('harian.index'));

        $response->assertRedirect(route('login'));

        $riwayatResponse = $this->actingAs($fixture['user'], 'admin')
            ->get(route('riwayat.index'));

        $riwayatResponse->assertRedirect(route('login'));
    }

    public function test_admin_access_service_verifies_real_role_detail_chain_and_blocks_missing_link(): void
    {
        $fixture = $this->findActiveUserWithRealRoleDetailLink();
        if (! $fixture) {
            $this->markTestSkipped('Tidak ada user aktif dengan role_detail di db_wamb.');
        }

        $service = app(AdminAccessService::class);

        // Dengan link nyata yang dimiliki user lewat role_detail -> diizinkan (Super Admin)
        config(['makelaran.super_admin_link' => $fixture['link_name']]);
        $this->assertTrue($service->hasAccess($fixture['user'], true));

        // Dengan link yang tidak dimiliki user -> ditolak
        config(['makelaran.super_admin_link' => '__nonexistent_makelaran_link_xyz__']);
        $this->assertFalse($service->hasAccess($fixture['user'], true));
    }

    public function test_admin_access_service_supports_legacy_user_role_id_column(): void
    {
        $fixture = $this->findActiveUserWithLegacyRoleIdLink();
        if (! $fixture) {
            $this->markTestSkipped('Tidak ada user aktif dengan user.role_id di db_wamb.');
        }

        $service = app(AdminAccessService::class);
        config(['makelaran.super_admin_link' => $fixture['link_name']]);

        $this->assertTrue($service->hasAccess($fixture['user'], true));
    }

    public function test_user_without_role_or_link_is_denied_login_and_dashboard_access(): void
    {
        $activeUser = AdminUser::where('status', 2)
            ->where(fn ($q) => $q->whereNull('hapus')->orWhere('hapus', 1))
            ->whereNull('deleted_at')
            ->whereNotNull('nip')
            ->where(function ($q): void {
                $q->whereNull('id_departemen')
                    ->orWhere('id_departemen', '!=', (int) config('makelaran.admin_area_departemen_id', 21))
                    ->orWhereNull('id_jabatan')
                    ->orWhereNotIn('id_jabatan', (array) config('makelaran.admin_area_jabatan_ids', [6, 18]));
            })
            ->first();

        if (! $activeUser) {
            $this->markTestSkipped('Tidak ada user aktif non-Admin-Area di db_wamb.user.');
        }

        RateLimiter::clear('admin_login:'.strtolower((string) $activeUser->nip));
        config([
            'makelaran.super_admin_link' => '__nonexistent_makelaran_link_xyz__',
        ]);

        // 1. Percobaan login via halaman login bersama (/login) ditolak
        $loginResponse = $this->post(route('login'), [
            'username' => $activeUser->nip,
            'password' => '123456',
        ]);

        $loginResponse->assertSessionHasErrors('username');
        $this->assertGuest('admin');

        if (LegacyPasswordVerifier::verify('123456', $activeUser->getAuthPassword())) {
            $this->assertStringContainsString(
                'tidak memiliki izin Dashboard Admin',
                (string) session('errors')->first('username')
            );
        }

        // Password salah tetap mendapat pesan kredensial salah (tidak membocorkan status role)
        RateLimiter::clear('admin_login:'.strtolower((string) $activeUser->nip));
        $wrongPwResponse = $this->post(route('login'), [
            'username' => $activeUser->nip,
            'password' => 'password_salah_999',
        ]);
        $wrongPwResponse->assertSessionHasErrors('username');
        $this->assertStringContainsString(
            'Username / NIP atau password yang dimasukkan salah',
            (string) session('errors')->first('username')
        );

        // 2. Meskipun dipaksa actingAs, middleware EnsureAdminAccess wajib menolak & logout
        $dashResponse = $this->actingAs($activeUser, 'admin')
            ->get(route('admin.dashboard'));

        $dashResponse->assertRedirect(route('login'));
        $this->assertGuest('admin');
    }

    public function test_user_with_valid_role_can_login_via_unified_login_access_placeholder_and_logout(): void
    {
        $fixture = $this->findActiveUserWithRealRoleDetailLink();
        if (! $fixture) {
            $this->markTestSkipped('Tidak ada user aktif dengan role_detail di db_wamb.');
        }

        $user = $fixture['user'];
        // Pastikan password lokal sesuai (123456) agar test login end-to-end valid
        if (! LegacyPasswordVerifier::verify('123456', $user->getAuthPassword())) {
            $this->markTestSkipped('Password lokal user sampel bukan 123456.');
        }

        RateLimiter::clear('admin_login:'.strtolower((string) $user->nip));
        config(['makelaran.super_admin_link' => $fixture['link_name']]);

        // Login admin memakai halaman login yang sama dengan toko (/login)
        $loginResponse = $this->post(route('login'), [
            'username' => $user->nip,
            'password' => '123456',
        ]);

        $loginResponse->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($user, 'admin');
        $this->assertGuest('makelaran');

        // Akses /admin harus berhasil, menampilkan halaman placeholder + header Cache-Control: no-store
        $dashResponse = $this->get(route('admin.dashboard'));
        $dashResponse->assertStatus(200);
        $dashResponse->assertSee('Dashboard Admin Makelaran');
        $dashResponse->assertSee($user->nama);
        $this->assertStringContainsString('no-store', (string) $dashResponse->headers->get('Cache-Control'));

        // Logout harus invalidate sesi dan memblokir akses berikutnya
        $logoutResponse = $this->post(route('admin.logout'));
        $logoutResponse->assertRedirect(route('login'));
        $this->assertGuest('admin');

        $afterLogout = $this->get(route('admin.dashboard'));
        $afterLogout->assertRedirect(route('login'));
    }

    public function test_revoked_role_blocks_existing_admin_session_on_next_request(): void
    {
        $fixture = $this->findActiveUserWithRealRoleDetailLink();
        if (! $fixture) {
            $this->markTestSkipped('Tidak ada user aktif dengan role_detail di db_wamb.');
        }

        $user = $fixture['user'];

        // Simulasi: awalnya diizinkan, lalu izin dicabut (hasAccess berubah menjadi false)
        $mock = Mockery::mock(AdminAccessService::class);
        $mock->shouldReceive('hasAccess')->once()->andReturn(true);
        $mock->shouldReceive('hasAccess')->once()->andReturn(false);
        $mock->shouldReceive('isSuperAdmin')->andReturn(false);
        $mock->shouldReceive('isAdminArea')->andReturn(false);
        $mock->shouldReceive('clearCache')->once()->with((int) $user->id);
        $this->app->instance(AdminAccessService::class, $mock);

        // Request 1: masih punya izin -> 200
        $first = $this->actingAs($user, 'admin')->get(route('admin.dashboard'));
        $first->assertStatus(200);

        // Request 2: role dicabut -> langsung ditolak & sesi admin dicabut
        $second = $this->get(route('admin.dashboard'));
        $second->assertRedirect(route('login'));
        $this->assertGuest('admin');
    }

    public function test_login_fails_for_wrong_password_and_inactive_user_and_triggers_lockout(): void
    {
        // 1. User aktif dengan password salah
        $activeUser = AdminUser::where('status', 2)
            ->where(fn ($q) => $q->whereNull('hapus')->orWhere('hapus', 1))
            ->whereNull('deleted_at')
            ->whereNotNull('nip')
            ->first();

        if ($activeUser) {
            $key = 'admin_login:'.strtolower((string) $activeUser->nip);
            RateLimiter::clear($key);

            $wrongPw = $this->post(route('admin.login.submit'), [
                'nip' => $activeUser->nip,
                'password' => 'password_pasti_salah_999',
            ]);
            $wrongPw->assertSessionHasErrors('nip');
            $this->assertGuest('admin');
            RateLimiter::clear($key);
        }

        // 2. User nonaktif (status = 3 / Resign)
        $inactiveUser = AdminUser::where('status', 3)->whereNotNull('nip')->first();
        if ($inactiveUser) {
            $key = 'admin_login:'.strtolower((string) $inactiveUser->nip);
            RateLimiter::clear($key);

            $this->assertFalse($inactiveUser->isActive());
            $this->assertFalse(app(AdminAccessService::class)->hasAccess($inactiveUser, true));

            $res = $this->post(route('admin.login.submit'), [
                'nip' => $inactiveUser->nip,
                'password' => '123456',
            ]);
            $res->assertSessionHasErrors('nip');
            $this->assertGuest('admin');
            RateLimiter::clear($key);
        }

        // 3. Lockout setelah 5 kali gagal login
        $lockoutNip = 'test_lockout_nip';
        $lockoutKey = 'admin_login:'.$lockoutNip;
        RateLimiter::clear($lockoutKey);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('admin.login.submit'), [
                'nip' => $lockoutNip,
                'password' => 'salah',
            ])->assertSessionHasErrors('nip');
        }

        $locked = $this->post(route('admin.login.submit'), [
            'nip' => $lockoutNip,
            'password' => 'salah',
        ]);
        $locked->assertSessionHasErrors('nip');
        $this->assertStringContainsString(
            'Terlalu banyak percobaan login gagal',
            session('errors')->first('nip')
        );

        RateLimiter::clear($lockoutKey);
    }

    public function test_legacy_password_verifier_supports_md5_sha1_bcrypt_and_rejects_mismatch(): void
    {
        $plain = 'Rahasia#123';

        // MD5
        $md5 = md5($plain);
        $this->assertTrue(LegacyPasswordVerifier::verify($plain, $md5));
        $this->assertFalse(LegacyPasswordVerifier::verify('salah', $md5));

        // SHA1
        $sha1 = sha1($plain);
        $this->assertTrue(LegacyPasswordVerifier::verify($plain, $sha1));
        $this->assertFalse(LegacyPasswordVerifier::verify('salah', $sha1));

        // BCrypt
        $bcrypt = Hash::make($plain);
        $this->assertTrue(LegacyPasswordVerifier::verify($plain, $bcrypt));
        $this->assertFalse(LegacyPasswordVerifier::verify('salah', $bcrypt));

        // Empty
        $this->assertFalse(LegacyPasswordVerifier::verify($plain, ''));
    }

    public function test_admin_access_service_caches_result_up_to_5_minutes(): void
    {
        $this->assertLessThanOrEqual(300, config('makelaran.admin_access_cache_ttl'));
        Cache::flush();

        $fixture = $this->findActiveUserWithRealRoleDetailLink();
        if (! $fixture) {
            $this->markTestSkipped('Tidak ada user aktif dengan role_detail di db_wamb.');
        }

        $service = app(AdminAccessService::class);
        config(['makelaran.super_admin_link' => $fixture['link_name']]);

        // Panggilan pertama mengisi cache
        $this->assertTrue($service->hasAccess($fixture['user']));
        // Panggilan kedua membaca dari cache
        $this->assertTrue($service->hasAccess($fixture['user']));

        $service->clearCache((int) $fixture['user']->id);
    }
}
