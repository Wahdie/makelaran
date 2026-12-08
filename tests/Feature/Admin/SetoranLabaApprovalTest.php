<?php

namespace Tests\Feature\Admin;

use App\Models\AdminAuditLog;
use App\Models\AdminUser;
use App\Models\LaporanHarian;
use App\Models\SetoranLabaApproval;
use App\Models\User;
use App\Services\Admin\AdminAccessService;
use App\Services\Admin\KepalaAreaScopeService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class SetoranLabaApprovalTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, string> */
    protected array $connectionsToTransact = ['db_makelaran'];

    /**
     * Ambil 2 Kepala Area nyata berbeda dari db_wamb (`store.kpl_area_jnr`) beserta 1 toko aktif masing-masing.
     *
     * @return array{ka1: AdminUser, store1: array<string, mixed>, ka2: AdminUser, store2: array<string, mixed>}|null
     */
    protected function getTwoDistinctKepalaAreas(): ?array
    {
        $nips = DB::connection('db_wamb')
            ->table('store')
            ->where('status', 1)
            ->where('hapus', 1)
            ->whereNull('deleted_at')
            ->where('status_toko', 1)
            ->whereNotNull('kpl_area_jnr')
            ->where('kpl_area_jnr', '!=', '')
            ->distinct()
            ->pluck('kpl_area_jnr')
            ->values();

        $found = [];
        $scopeService = app(KepalaAreaScopeService::class);

        foreach ($nips as $nip) {
            $admin = AdminUser::where('nip', $nip)
                ->where('status', 2)
                ->where(fn ($q) => $q->whereNull('hapus')->orWhere('hapus', 1))
                ->whereNull('deleted_at')
                ->first();

            if (! $admin) {
                continue;
            }

            $scope = $scopeService->resolveScope($admin, true);
            if (! $scope['allowed'] || empty($scope['stores'])) {
                continue;
            }

            $found[] = ['admin' => $admin, 'store' => $scope['stores'][0]];
            if (count($found) >= 2) {
                break;
            }
        }

        if (count($found) < 2) {
            return null;
        }

        return [
            'ka1' => $found[0]['admin'],
            'store1' => $found[0]['store'],
            'ka2' => $found[1]['admin'],
            'store2' => $found[1]['store'],
        ];
    }

    /**
     * Ambil user aktif dari db_wamb yang TIDAK menjadi kpl_area_jnr untuk toko mana pun (0 area/toko).
     */
    protected function getActiveUserWithZeroStores(): ?AdminUser
    {
        $kaNips = DB::connection('db_wamb')
            ->table('store')
            ->where('status', 1)
            ->where('hapus', 1)
            ->whereNull('deleted_at')
            ->where('status_toko', 1)
            ->whereNotNull('kpl_area_jnr')
            ->distinct()
            ->pluck('kpl_area_jnr')
            ->all();

        return AdminUser::where('status', 2)
            ->where(fn ($q) => $q->whereNull('hapus')->orWhere('hapus', 1))
            ->whereNull('deleted_at')
            ->whereNotNull('nip')
            ->where('nip', '!=', '')
            ->whereNotIn('nip', $kaNips)
            ->first();
    }

    protected function mockCapabilities(bool $isSuperAdmin, bool $isAreaManager): void
    {
        $mock = Mockery::mock(AdminAccessService::class);
        $mock->shouldReceive('hasAccess')->andReturn($isSuperAdmin);
        $mock->shouldReceive('isSuperAdmin')->andReturn($isSuperAdmin);
        $mock->shouldReceive('isAreaManager')->andReturn($isAreaManager);
        $mock->shouldReceive('hasAnyPanelAccess')->andReturn($isSuperAdmin || $isAreaManager);
        $mock->shouldReceive('clearCache')->andReturnNull();
        $this->app->instance(AdminAccessService::class, $mock);
    }

    /**
     * Buat file PNG valid minimal (magic bytes PNG asli) untuk lolos validasi `mimes` & `mimetypes`.
     */
    protected function makeValidPngUpload(string $filename = 'bukti.png'): UploadedFile
    {
        $pngBytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8/5+hHgAHggJ/PchI7wAAAABJRU5ErkJggg=='
        );

        return UploadedFile::fake()->createWithContent($filename, $pngBytes);
    }

    public function test_kepala_area_with_zero_stores_is_denied_403(): void
    {
        $zeroUser = $this->getActiveUserWithZeroStores();
        if (! $zeroUser) {
            $this->markTestSkipped('Tidak ada user aktif non-Kepala-Area di db_wamb.');
        }

        $this->mockCapabilities(isSuperAdmin: false, isAreaManager: true);

        $this->actingAs($zeroUser, 'admin')
            ->get(route('admin.setoran.index'))
            ->assertStatus(403);
    }

    public function test_kepala_area_scope_isolation_validation_approval_rejection_and_anti_orphan(): void
    {
        $fixture = $this->getTwoDistinctKepalaAreas();
        if (! $fixture) {
            $this->markTestSkipped('Butuh minimal 2 Kepala Area aktif berbeda di db_wamb.');
        }

        Storage::fake('local');
        config(['filesystems.attachment_disk' => 'local']);

        $ka1 = $fixture['ka1'];
        $store1 = $fixture['store1'];
        $ka2 = $fixture['ka2'];
        $store2 = $fixture['store2'];

        $today = Carbon::today();
        $tgl1 = $today->copy()->format('Y-m-d');
        $tgl2 = $today->copy()->day > 1
            ? $today->copy()->subDay()->format('Y-m-d')
            : $tgl1;

        LaporanHarian::whereIn('kode_toko', [$store1['kode_toko'], $store2['kode_toko']])
            ->whereIn('tanggal', [$tgl1, $tgl2])
            ->delete();

        $lap1 = LaporanHarian::create([
            'tanggal' => $tgl1,
            'kode_toko' => $store1['kode_toko'],
            'saldo_awal' => 1_000_000,
            'setor_laba_mkl' => 500_000,
            'status' => 'closed',
        ]);

        $lap2 = LaporanHarian::create([
            'tanggal' => $tgl1,
            'kode_toko' => $store2['kode_toko'],
            'saldo_awal' => 800_000,
            'setor_laba_mkl' => 300_000,
            'status' => 'closed',
        ]);

        // Login sebagai Kepala Area 1
        $this->mockCapabilities(isSuperAdmin: false, isAreaManager: true);
        $this->actingAs($ka1, 'admin');

        // 1. Kepala Area 1 tidak bisa mengakses Dashboard Admin atau Monitoring Super Admin (403)
        $this->get(route('admin.dashboard'))->assertStatus(403);
        $this->get(route('admin.setoran.monitoring'))->assertStatus(403);

        // 2. Area Manager 1 hanya melihat toko miliknya di /admin/setoran (bukan toko AM 2) + filter multi-select Select2
        $indexRes = $this->get(route('admin.setoran.index', ['bulan' => $today->format('Y-m')]));
        $indexRes->assertStatus(200);
        $indexRes->assertSee($store1['store_call']);
        $indexRes->assertDontSee($store2['kode_toko']);
        $indexRes->assertSee('name="areas[]"', false);
        $indexRes->assertSee('name="stores[]"', false);

        // Filter multi-select toko & area valid di dalam cakupan -> 200
        $this->get(route('admin.setoran.index', [
            'bulan' => $today->format('Y-m'),
            'areas' => [$store1['kode_area']],
            'stores' => [$store1['kode_toko']],
        ]))->assertStatus(200)->assertSee($store1['store_call']);

        // Filter toko di luar area (tunggal maupun multi-select) -> 403
        $this->get(route('admin.setoran.index', ['toko' => $store2['kode_toko']]))->assertStatus(403);
        $this->get(route('admin.setoran.index', ['stores' => [$store1['kode_toko'], $store2['kode_toko']]]))->assertStatus(403);

        // Approve & Reject toko di luar area -> 403
        $this->post(route('admin.setoran.approve', $lap2->id), [
            'confirmed_nominal' => 300_000,
            'bukti' => $this->makeValidPngUpload(),
        ])->assertStatus(403);

        $this->post(route('admin.setoran.reject', $lap2->id), [
            'alasan_tolak' => 'Coba tolak lintas area',
        ])->assertStatus(403);

        // 3. Approve tanpa bukti -> 422
        $this->postJson(route('admin.setoran.approve', $lap1->id), [
            'confirmed_nominal' => 500_000,
        ])->assertStatus(422)->assertJsonValidationErrors('bukti');

        // 4. Approve dengan file palsu (ekstensi .jpg berisi teks polos / PHP) -> 422 ditolak magic bytes
        $fakeFile = UploadedFile::fake()->createWithContent('palsu.jpg', '<?php echo "hacked"; ?>');
        $this->postJson(route('admin.setoran.approve', $lap1->id), [
            'confirmed_nominal' => 500_000,
            'bukti' => $fakeFile,
        ])->assertStatus(422)->assertJsonValidationErrors('bukti');

        // 5. Reject tanpa alasan -> 422
        $this->postJson(route('admin.setoran.reject', $lap1->id), [
            'alasan_tolak' => '',
        ])->assertStatus(422)->assertJsonValidationErrors('alasan_tolak');

        // 6. Anti-orphan: nominal snapshot tidak cocok -> ditolak 422 & tidak menyisakan file orphan di storage
        $this->postJson(route('admin.setoran.approve', $lap1->id), [
            'confirmed_nominal' => 450_000,
            'bukti' => $this->makeValidPngUpload('mismatch.png'),
        ])->assertStatus(422)->assertJsonValidationErrors('confirmed_nominal');
        $this->assertEmpty(Storage::disk('local')->allFiles('setoran'));

        // 7. Approve valid berhasil -> simpan bukti di setoran/{kode_toko_safe}/{YYYY}/{MM}/..., catat audit log
        $approveRes = $this->postJson(route('admin.setoran.approve', $lap1->id), [
            'confirmed_nominal' => 500_000,
            'bukti' => $this->makeValidPngUpload('struk-setor.png'),
            'catatan' => 'Sesuai mutasi bank',
        ]);
        $approveRes->assertStatus(200)->assertJsonPath('success', true);

        $approval = SetoranLabaApproval::where('laporan_harian_id', $lap1->id)->first();
        $this->assertNotNull($approval);
        $this->assertSame('approved', $approval->status);
        $this->assertEquals(500_000.0, (float) $approval->nominal);
        $this->assertSame((int) $ka1->id, (int) $approval->decided_by);
        $this->assertNotEmpty($approval->bukti_path);
        $this->assertTrue(Storage::disk('local')->exists($approval->bukti_path));
        $this->assertStringStartsWith('setoran/', $approval->bukti_path);

        $this->assertTrue(
            AdminAuditLog::where('action', 'setoran_laba_approved')
                ->where('target_id', (string) $lap1->id)
                ->exists()
        );

        // 8. Unduh bukti oleh pemilik area -> 200 + header nosniff
        $buktiRes = $this->get(route('admin.setoran.bukti', $lap1->id));
        $buktiRes->assertStatus(200);
        $this->assertSame('nosniff', $buktiRes->headers->get('X-Content-Type-Options'));

        // 9. Keputusan ganda (approve ulang atau reject yang sudah approved) -> 409 & tidak meninggalkan orphan file
        $filesCountBefore = count(Storage::disk('local')->allFiles('setoran'));
        $this->postJson(route('admin.setoran.approve', $lap1->id), [
            'confirmed_nominal' => 500_000,
            'bukti' => $this->makeValidPngUpload('double.png'),
        ])->assertStatus(409);
        $this->assertCount($filesCountBefore, Storage::disk('local')->allFiles('setoran'));

        $this->postJson(route('admin.setoran.reject', $lap1->id), [
            'alasan_tolak' => 'Mencoba batalkan keputusan final',
        ])->assertStatus(409);

        // 10. Unduh bukti lintas area oleh Kepala Area 2 -> 403
        $this->actingAs($ka2, 'admin')
            ->get(route('admin.setoran.bukti', $lap1->id))
            ->assertStatus(403);
    }

    public function test_store_side_effects_approved_locks_and_rejected_reopens_only_setor_laba_with_resubmit_and_admin_level3_status(): void
    {
        $fixture = $this->getTwoDistinctKepalaAreas();
        if (! $fixture) {
            $this->markTestSkipped('Butuh minimal 2 Kepala Area aktif berbeda di db_wamb.');
        }

        $ka1 = $fixture['ka1'];
        $store1 = $fixture['store1'];
        $store2 = $fixture['store2'];

        $storeUser1 = User::where('kode_toko', $store1['kode_toko'])->first();
        $storeUser2 = User::where('kode_toko', $store2['kode_toko'])->first();
        if (! $storeUser1 || ! $storeUser2) {
            $this->markTestSkipped('User toko tidak ditemukan di db_wamb.store.');
        }

        $today = Carbon::today();
        $tglToday = $today->format('Y-m-d');
        $tglClosedInMonth = $today->day > 1
            ? $today->copy()->subDay()->format('Y-m-d')
            : $tglToday;

        // Bersihkan hari uji di bulan berjalan agar guard A12 tidak terganggu data sisa
        LaporanHarian::where('kode_toko', $store1['kode_toko'])
            ->where('tanggal', '<', $tglToday)
            ->where('status', '!=', 'closed')
            ->update(['status' => 'closed']);

        LaporanHarian::where('kode_toko', $store1['kode_toko'])
            ->whereBetween('tanggal', [
                $today->copy()->startOfMonth()->format('Y-m-d'),
                $today->copy()->endOfMonth()->format('Y-m-d'),
            ])
            ->delete();

        // Kasus A: Hari ini masih OPEN, tetapi Setor Laba sudah APPROVED -> field setor_laba_mkl TERKUNCI
        $lapOpenApproved = LaporanHarian::create([
            'tanggal' => $tglToday,
            'kode_toko' => $store1['kode_toko'],
            'saldo_awal' => 1_000_000,
            'setor_laba_mkl' => 200_000,
            'status' => 'open',
        ]);

        SetoranLabaApproval::create([
            'laporan_harian_id' => $lapOpenApproved->id,
            'status' => SetoranLabaApproval::STATUS_APPROVED,
            'nominal' => 200_000,
            'decided_by' => (int) $ka1->id,
            'decided_name' => (string) $ka1->nama,
            'decided_at' => now(),
            'bukti_path' => 'setoran/dummy/approved.png',
        ]);

        $this->actingAs($storeUser1, 'makelaran')
            ->withSession(['kode_toko' => $store1['kode_toko']])
            ->postJson(route('harian.field'), [
                'laporan_harian_id' => $lapOpenApproved->id,
                'setor_laba_mkl' => 250_000,
            ])
            ->assertStatus(422);

        // Tampilan toko memuat badge "Disetujui Area Manager"
        $this->actingAs($storeUser1, 'makelaran')
            ->withSession(['kode_toko' => $store1['kode_toko']])
            ->get(route('harian.index', ['tanggal' => $tglToday]))
            ->assertStatus(200)
            ->assertSee('Disetujui Area Manager');

        // Kasus B: Laporan CLOSED bulan berjalan yang Setor Laba-nya REJECTED
        // Bersihkan setoran kasus A dulu karena sistem membatasi Setor Laba positif maks 1x/bulan
        SetoranLabaApproval::where('laporan_harian_id', $lapOpenApproved->id)->delete();
        $lapOpenApproved->update(['setor_laba_mkl' => 0]);

        if ($tglClosedInMonth === $tglToday) {
            // Jika tanggal 1, ubah lapOpenApproved menjadi closed & rejected untuk pengujian kasus B
            $lapOpenApproved->update([
                'setor_laba_mkl' => 300_000,
                'status' => 'closed',
            ]);
            $lapClosedRejected = $lapOpenApproved->fresh();
        } else {
            // updateOrCreate karena GET /harian hari ini kini otomatis membuat record open untuk hari-hari sebelumnya
            $lapClosedRejected = LaporanHarian::updateOrCreate(
                [
                    'tanggal' => $tglClosedInMonth,
                    'kode_toko' => $store1['kode_toko'],
                ],
                [
                    'saldo_awal' => 1_000_000,
                    'setor_laba_mkl' => 300_000,
                    'status' => 'closed',
                ]
            );
            // Cascade: saldo_awal hari ini awalnya = 1.000.000 - 300.000 = 700.000
            $lapOpenApproved->update(['saldo_awal' => 700_000]);
        }

        // Kepala Area menolak laporan closed bulan berjalan
        $this->mockCapabilities(isSuperAdmin: false, isAreaManager: true);
        $this->actingAs($ka1, 'admin')
            ->postJson(route('admin.setoran.reject', $lapClosedRejected->id), [
                'alasan_tolak' => 'Nominal setoran kurang 50 ribu',
            ])
            ->assertStatus(200);

        // Admin Level 3 harus menampilkan status "Menunggu Area Manager" (closed + setor_laba != 0 belum approved)
        $this->mockCapabilities(isSuperAdmin: true, isAreaManager: false);
        $this->actingAs($ka1, 'admin')
            ->get(route('admin.laporan.toko', ['storeId' => $store1['id'], 'bulan' => $today->format('Y-m')]))
            ->assertStatus(200)
            ->assertSee('Menunggu Area Manager');

        // Di sisi toko: tampil badge Ditolak + alasan + tombol Ajukan Ulang + status Menunggu Area Manager
        $this->actingAs($storeUser1, 'makelaran')
            ->withSession(['kode_toko' => $store1['kode_toko']])
            ->get(route('harian.index', ['tanggal' => $tglClosedInMonth]))
            ->assertStatus(200)
            ->assertSee('Nominal setoran kurang 50 ribu')
            ->assertSee('Ajukan Ulang')
            ->assertSee('Menunggu Area Manager');

        // Field LAIN (pembulatan / setor_modal_mkl) pada hari closed/rejected TETAP DITOLAK (hanya setor_laba_mkl dibuka!)
        $this->actingAs($storeUser1, 'makelaran')
            ->withSession(['kode_toko' => $store1['kode_toko']])
            ->postJson(route('harian.field'), [
                'laporan_harian_id' => $lapClosedRejected->id,
                'pembulatan' => 50,
            ])
            ->assertStatus(422);

        $this->actingAs($storeUser1, 'makelaran')
            ->withSession(['kode_toko' => $store1['kode_toko']])
            ->postJson(route('harian.field'), [
                'laporan_harian_id' => $lapClosedRejected->id,
                'setor_modal_mkl' => 100_000,
            ])
            ->assertStatus(422);

        // Anti-IDOR pada Ajukan Ulang: toko lain -> 403
        $this->actingAs($storeUser2, 'makelaran')
            ->withSession(['kode_toko' => $store2['kode_toko']])
            ->postJson(route('harian.ajukanUlangSetoran', $lapClosedRejected->id))
            ->assertStatus(403);

        $saldoAwalClosed = (float) $lapClosedRejected->fresh()->saldo_awal;

        // Mengubah nominal setor_laba_mkl pada hari closed+rejected DIIZINKAN, cascade saldo benar, & menghapus baris rejected
        $this->actingAs($storeUser1, 'makelaran')
            ->withSession(['kode_toko' => $store1['kode_toko']])
            ->postJson(route('harian.field'), [
                'laporan_harian_id' => $lapClosedRejected->id,
                'setor_laba_mkl' => 350_000,
            ])
            ->assertStatus(200);

        $this->assertEquals(350_000.0, (float) $lapClosedRejected->fresh()->setor_laba_mkl);
        $this->assertNull(SetoranLabaApproval::where('laporan_harian_id', $lapClosedRejected->id)->first());
        $this->assertTrue(
            AdminAuditLog::where('action', 'setoran_laba_resubmitted')
                ->where('target_id', (string) $lapClosedRejected->id)
                ->exists()
        );

        if ($tglClosedInMonth !== $tglToday) {
            // Cascade saldo hari berikutnya (hari ini) berubah mengikuti nominal koreksi 350.000
            $this->assertEquals($saldoAwalClosed - 350_000.0, (float) $lapOpenApproved->fresh()->saldo_awal);
        }

        // Uji juga tombol "Ajukan Ulang" tanpa ubah nominal
        SetoranLabaApproval::create([
            'laporan_harian_id' => $lapClosedRejected->id,
            'status' => SetoranLabaApproval::STATUS_REJECTED,
            'nominal' => 350_000,
            'decided_by' => (int) $ka1->id,
            'decided_name' => (string) $ka1->nama,
            'decided_at' => now(),
            'alasan_tolak' => 'Cek ulang bukti',
        ]);

        $this->actingAs($storeUser1, 'makelaran')
            ->withSession(['kode_toko' => $store1['kode_toko']])
            ->postJson(route('harian.ajukanUlangSetoran', $lapClosedRejected->id))
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertNull(SetoranLabaApproval::where('laporan_harian_id', $lapClosedRejected->id)->first());
    }

    public function test_super_admin_can_monitor_all_areas_and_view_bukti_but_gets_403_on_decision_endpoints(): void
    {
        $fixture = $this->getTwoDistinctKepalaAreas();
        if (! $fixture) {
            $this->markTestSkipped('Butuh minimal 2 Kepala Area aktif berbeda di db_wamb.');
        }

        Storage::fake('local');
        config(['filesystems.attachment_disk' => 'local']);

        $ka1 = $fixture['ka1'];
        $store1 = $fixture['store1'];
        $store2 = $fixture['store2'];
        $superAdmin = $this->getActiveUserWithZeroStores() ?? $ka1;

        $today = Carbon::today();
        $tgl = $today->format('Y-m-d');

        LaporanHarian::whereIn('kode_toko', [$store1['kode_toko'], $store2['kode_toko']])
            ->where('tanggal', $tgl)
            ->delete();

        $lap1 = LaporanHarian::create([
            'tanggal' => $tgl,
            'kode_toko' => $store1['kode_toko'],
            'saldo_awal' => 500_000,
            'setor_laba_mkl' => 150_000,
            'status' => 'closed',
        ]);

        $lap2 = LaporanHarian::create([
            'tanggal' => $tgl,
            'kode_toko' => $store2['kode_toko'],
            'saldo_awal' => 600_000,
            'setor_laba_mkl' => 250_000,
            'status' => 'closed',
        ]);

        Storage::disk('local')->put('setoran/test/bukti1.png', 'png-bytes');
        SetoranLabaApproval::create([
            'laporan_harian_id' => $lap1->id,
            'status' => SetoranLabaApproval::STATUS_APPROVED,
            'nominal' => 150_000,
            'decided_by' => (int) $ka1->id,
            'decided_name' => (string) $ka1->nama,
            'decided_at' => now(),
            'bukti_path' => 'setoran/test/bukti1.png',
        ]);

        // Login sebagai Super Admin (bahkan seandainya flag area_manager ikut true, tetap 403 di endpoint keputusan!)
        $this->mockCapabilities(isSuperAdmin: true, isAreaManager: false);
        $this->actingAs($superAdmin, 'admin');

        // 1. Monitoring menampilkan setoran dari SEMUA area, TANPA tombol Setujui/Tolak + filter multi-select Select2
        $monRes = $this->get(route('admin.setoran.monitoring', ['bulan' => $today->format('Y-m')]));
        $monRes->assertStatus(200);
        $monRes->assertSee($store1['store_call']);
        $monRes->assertSee($store2['store_call']);
        $monRes->assertSee('name="areas[]"', false);
        $monRes->assertSee('name="stores[]"', false);
        $monRes->assertDontSee('openApproveModal(');
        $monRes->assertDontSee('openRejectModal(');

        // 1b. Filter multi-select Monitoring (`stores[]` & `areas[]`) memfilter baris dengan benar
        $monFiltered = $this->get(route('admin.setoran.monitoring', [
            'bulan' => $today->format('Y-m'),
            'areas' => [$store1['kode_area'], $store2['kode_area']],
            'stores' => [$store1['kode_toko']],
        ]));
        $monFiltered->assertStatus(200);
        $monFiltered->assertSee($store1['store_call']);
        $monFiltered->assertDontSee($store2['kode_toko'].'</div>', false);

        // 2. Super Admin boleh melihat/unduh bukti lintas semua area dengan header nosniff
        $buktiRes = $this->get(route('admin.setoran.bukti', $lap1->id));
        $buktiRes->assertStatus(200);
        $this->assertSame('nosniff', $buktiRes->headers->get('X-Content-Type-Options'));

        // 3. Super Admin DILARANG mengakses halaman & endpoint keputusan Kepala Area -> 403
        $this->get(route('admin.setoran.index'))->assertStatus(403);
        $this->postJson(route('admin.setoran.approve', $lap2->id), [
            'confirmed_nominal' => 250_000,
            'bukti' => $this->makeValidPngUpload(),
        ])->assertStatus(403);
        $this->postJson(route('admin.setoran.reject', $lap2->id), [
            'alasan_tolak' => 'Super Admin mencoba tolak',
        ])->assertStatus(403);

        // 4. User tanpa super_admin maupun area_manager -> 403 di keduanya
        $this->mockCapabilities(isSuperAdmin: false, isAreaManager: false);
        $this->get(route('admin.setoran.monitoring'))->assertStatus(403);
        $this->get(route('admin.setoran.index'))->assertStatus(403);
    }

    public function test_past_month_forbids_reject_requires_note_when_discrepancy_and_negative_correction_today_enters_queue(): void
    {
        $fixture = $this->getTwoDistinctKepalaAreas();
        if (! $fixture) {
            $this->markTestSkipped('Butuh minimal 2 Kepala Area aktif berbeda di db_wamb.');
        }

        Storage::fake('local');
        config(['filesystems.attachment_disk' => 'local']);

        $ka1 = $fixture['ka1'];
        $store1 = $fixture['store1'];
        $storeUser1 = User::where('kode_toko', $store1['kode_toko'])->first();
        if (! $storeUser1) {
            $this->markTestSkipped('User toko tidak ditemukan di db_wamb.store.');
        }

        $today = Carbon::today();
        $pastMonthDate = $today->copy()->subMonthNoOverflow()->day(15);
        $pastTanggal = $pastMonthDate->format('Y-m-d');
        $pastBulan = $pastMonthDate->format('Y-m');
        $todayStr = $today->format('Y-m-d');

        LaporanHarian::where('kode_toko', $store1['kode_toko'])
            ->where('tanggal', '<', $todayStr)
            ->where('status', '!=', 'closed')
            ->update(['status' => 'closed']);

        LaporanHarian::where('kode_toko', $store1['kode_toko'])
            ->whereIn('tanggal', [$pastTanggal, $todayStr])
            ->delete();

        $lapPast = LaporanHarian::create([
            'tanggal' => $pastTanggal,
            'kode_toko' => $store1['kode_toko'],
            'saldo_awal' => 500_000,
            'setor_laba_mkl' => 400_000,
            'status' => 'closed',
        ]);

        // Login sebagai Kepala Area 1
        $this->mockCapabilities(isSuperAdmin: false, isAreaManager: true);
        $this->actingAs($ka1, 'admin');

        // 1. UI bulan lewat menyembunyikan tombol Tolak, hanya menampilkan Setujui
        $pastListRes = $this->get(route('admin.setoran.index', ['bulan' => $pastBulan, 'toko' => $store1['kode_toko']]));
        $pastListRes->assertStatus(200);
        $pastListRes->assertSee('openApproveModal('.$lapPast->id);
        $pastListRes->assertDontSee('openRejectModal('.$lapPast->id);

        // 2. Endpoint Tolak pada laporan bulan lewat DITOLAK server (422)
        $this->postJson(route('admin.setoran.reject', $lapPast->id), [
            'alasan_tolak' => 'Mencoba menolak laporan bulan lalu',
        ])->assertStatus(422);

        // 3. Approve bulan lewat dengan ada_selisih = 1 TANPA catatan -> DITOLAK 422 & tanpa orphan file
        $this->postJson(route('admin.setoran.approve', $lapPast->id), [
            'confirmed_nominal' => 400_000,
            'bukti' => $this->makeValidPngUpload('past-no-note.png'),
            'ada_selisih' => 1,
            'catatan' => '',
        ])->assertStatus(422)->assertJsonValidationErrors('catatan');
        $this->assertEmpty(Storage::disk('local')->allFiles('setoran'));

        // 4. Approve bulan lewat dengan ada_selisih = 1 + catatan + bukti valid -> SUKSES (200)
        $this->postJson(route('admin.setoran.approve', $lapPast->id), [
            'confirmed_nominal' => 400_000,
            'bukti' => $this->makeValidPngUpload('past-with-note.png'),
            'ada_selisih' => 1,
            'catatan' => 'Selisih 75.000 akan dikoreksi toko lewat Setor Laba hari ini.',
        ])->assertStatus(200)->assertJsonPath('success', true);

        $pastApproval = SetoranLabaApproval::where('laporan_harian_id', $lapPast->id)->first();
        $this->assertNotNull($pastApproval);
        $this->assertSame('approved', $pastApproval->status);
        $this->assertStringContainsString('Selisih 75.000', (string) $pastApproval->catatan);

        // 5. Toko membuat entri koreksi Setor Laba bernilai NEGATIF di HARI INI
        $lapToday = LaporanHarian::create([
            'tanggal' => $todayStr,
            'kode_toko' => $store1['kode_toko'],
            'saldo_awal' => 200_000,
            'setor_laba_mkl' => 0,
            'status' => 'open',
        ]);

        // Nilai desimal ditolak (harus bilangan bulat)
        $this->actingAs($storeUser1, 'makelaran')
            ->withSession(['kode_toko' => $store1['kode_toko']])
            ->postJson(route('harian.field'), [
                'laporan_harian_id' => $lapToday->id,
                'setor_laba_mkl' => -75000.5,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('setor_laba_mkl');

        // Nilai bilangan bulat negatif diterima
        $this->actingAs($storeUser1, 'makelaran')
            ->withSession(['kode_toko' => $store1['kode_toko']])
            ->postJson(route('harian.field'), [
                'laporan_harian_id' => $lapToday->id,
                'setor_laba_mkl' => -75000,
            ])
            ->assertStatus(200);

        $this->assertEquals(-75_000.0, (float) $lapToday->fresh()->setor_laba_mkl);

        // 6. Entri koreksi negatif hari ini masuk antrian approval Kepala Area & dapat disetujui seperti biasa
        $this->actingAs($ka1, 'admin');
        $todayQueueRes = $this->get(route('admin.setoran.index', [
            'bulan' => $today->format('Y-m'),
            'toko' => $store1['kode_toko'],
            'status' => 'pending',
        ]));
        $todayQueueRes->assertStatus(200);
        $todayQueueRes->assertSee('Koreksi negatif');
        $todayQueueRes->assertSee('openApproveModal('.$lapToday->id);

        $this->postJson(route('admin.setoran.approve', $lapToday->id), [
            'confirmed_nominal' => -75_000,
            'bukti' => $this->makeValidPngUpload('koreksi-negatif.png'),
            'catatan' => 'Koreksi kelebihan setor bulan lalu terverifikasi',
        ])->assertStatus(200)->assertJsonPath('success', true);

        $this->assertSame('approved', $lapToday->fresh()->setorLabaApprovalStatus());
    }
}
