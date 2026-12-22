<?php

namespace Tests\Feature;

use App\Http\Controllers\B3\B3PeriodeController;
use App\Services\NotificationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class B3PickupCompletionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        $this->createSchema();
    }

    public function test_b3_pickup_completes_without_crediting_bank_sampah_balance(): void
    {
        $desaId = DB::table('desa')->insertGetId(['nama_desa' => 'Desa Uji'], 'id_desa');
        $masyarakatId = DB::table('masyarakat')->insertGetId([
            'nama' => 'Warga Uji',
            'no_telepon' => '08123456789',
            'alamat' => 'Alamat Uji',
            'saldo' => 12500,
        ], 'id_masyarakat');
        $periodeId = DB::table('b3_periode')->insertGetId([
            'tgl_buka' => now()->subDays(5)->toDateString(),
            'tgl_tutup' => now()->subDays(2)->toDateString(),
            'tgl_jemput' => now()->toDateString(),
            'selesai_at' => null,
        ], 'id_periode');
        $pendaftaranId = DB::table('b3_pendaftarans')->insertGetId([
            'id_periode' => $periodeId,
            'id_masyarakat' => $masyarakatId,
            'id_desa' => $desaId,
            'id_petugas' => 7,
            'status' => 'dijadwalkan',
        ]);
        $itemId = DB::table('b3_pendaftaran_items')->insertGetId([
            'id_pendaftaran' => $pendaftaranId,
            'jenis_b3' => 'Baterai',
            'jumlah' => 0,
            'satuan' => 'Pcs',
        ]);

        $notifications = Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('sendB3')->once();
        $this->app->instance(NotificationService::class, $notifications);

        $this->postJson("/api/petugas/b3-tasks/{$pendaftaranId}/status", [
            'id_petugas' => 7,
            'status' => 'selesai',
            'items' => [['id' => $itemId, 'jumlah' => 2]],
        ])->assertOk()
            ->assertJsonPath('data.status_db', 'selesai')
            ->assertJsonPath('data.status', 'selesai');

        $this->assertSame(12500.0, (float) DB::table('masyarakat')->where('id_masyarakat', $masyarakatId)->value('saldo'));

        $this->getJson("/api/b3/{$pendaftaranId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'selesai')
            ->assertJsonPath('data.total_imbalan', null)
            ->assertJsonPath('data.rincian_saldo', null);
    }

    public function test_detail_returns_petugas_assigned_to_the_period(): void
    {
        DB::table('petugas')->insert([
            'id_petugas' => 7,
            'nama_lengkap' => 'Petugas Uji',
            'level' => 'petugas_dlh',
        ]);
        $masyarakatId = DB::table('masyarakat')->insertGetId([
            'nama' => 'Warga Uji',
            'alamat' => 'Alamat Uji',
        ], 'id_masyarakat');
        $periodeId = DB::table('b3_periode')->insertGetId([
            'tgl_buka' => now()->subDays(5)->toDateString(),
            'tgl_tutup' => now()->addDays(2)->toDateString(),
            'tgl_jemput' => now()->addDays(3)->toDateString(),
            'id_petugas' => 7,
            'selesai_at' => null,
        ], 'id_periode');
        $pendaftaranId = DB::table('b3_pendaftarans')->insertGetId([
            'id_periode' => $periodeId,
            'id_masyarakat' => $masyarakatId,
            'status' => 'dijadwalkan',
            'id_petugas' => null,
        ]);

        $this->getJson("/api/b3/{$pendaftaranId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'dijadwalkan')
            ->assertJsonPath('data.petugas', 'Petugas Uji');
    }

    public function test_marking_b3_not_at_location_stores_evidence_photo(): void
    {
        $desaId = DB::table('desa')->insertGetId(['nama_desa' => 'Desa Uji'], 'id_desa');
        $masyarakatId = DB::table('masyarakat')->insertGetId([
            'nama' => 'Warga Uji',
            'no_telepon' => '08123456789',
            'alamat' => 'Alamat Uji',
        ], 'id_masyarakat');
        $periodeId = DB::table('b3_periode')->insertGetId([
            'tgl_buka' => now()->subDays(5)->toDateString(),
            'tgl_tutup' => now()->subDays(2)->toDateString(),
            'tgl_jemput' => now()->toDateString(),
            'selesai_at' => null,
        ], 'id_periode');
        $pendaftaranId = DB::table('b3_pendaftarans')->insertGetId([
            'id_periode' => $periodeId,
            'id_masyarakat' => $masyarakatId,
            'id_desa' => $desaId,
            'id_petugas' => 7,
            'status' => 'dijadwalkan',
        ]);

        $notifications = Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('sendB3')->once();
        $this->app->instance(NotificationService::class, $notifications);

        $response = $this->post(
            "/api/petugas/b3-tasks/{$pendaftaranId}/tidak-ada",
            [
                'id_petugas' => 7,
                'alasan' => 'rumah_kosong',
                'foto' => UploadedFile::fake()->createWithContent(
                    'bukti.png',
                    base64_decode(
                        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l9sAAAAASUVORK5CYII=',
                    ),
                ),
            ],
        )->assertOk()
            ->assertJsonPath('data.status_db', 'tidak_ada_di_tempat');

        $fotoPath = $response->json('data.foto_bukti');
        $this->assertIsString($fotoPath);
        $this->assertStringStartsWith('b3/b3_' . $pendaftaranId . '_tidakada_', $fotoPath);
        $this->assertFileExists(public_path('uploads/' . $fotoPath));
        $this->assertDatabaseHas('b3_pendaftarans', [
            'id' => $pendaftaranId,
            'status' => 'tidak_ada_di_tempat',
            'foto_bukti' => $fotoPath,
        ]);

        @unlink(public_path('uploads/' . $fotoPath));
    }

    public function test_period_creation_rejects_a_past_opening_date(): void
    {
        $desaId = DB::table('desa')->insertGetId(['nama_desa' => 'Desa Uji'], 'id_desa');

        $this->withoutMiddleware()
            ->post('/admin/b3/periode', [
                '_form' => 'buat-periode',
                'id_desa' => [$desaId],
                'tgl_buka' => now()->subDay()->toDateString(),
                'tgl_tutup' => now()->addDay()->toDateString(),
                'tgl_jemput' => now()->addDays(2)->toDateString(),
                'berat_min' => 1,
                'berat_max' => 10,
            ])
            ->assertRedirect()
            ->assertSessionHasErrors(['tgl_buka']);

        $this->assertDatabaseCount('b3_periode', 0);
    }

    public function test_period_creation_saves_weight_and_liter_limits(): void
    {
        $desaId = DB::table('desa')->insertGetId(['nama_desa' => 'Desa Uji'], 'id_desa');

        $this->withoutMiddleware()
            ->post('/admin/b3/periode', [
                '_form' => 'buat-periode',
                'id_desa' => [$desaId],
                'tgl_buka' => now()->addDay()->toDateString(),
                'tgl_tutup' => now()->addDays(2)->toDateString(),
                'tgl_jemput' => now()->addDays(3)->toDateString(),
                'berat_min' => 1,
                'berat_max' => 10,
                'liter_min' => 2,
                'liter_max' => 5,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('b3_periode', [
            'berat_min' => 1,
            'berat_max' => 10,
            'liter_min' => 2,
            'liter_max' => 5,
        ]);
    }

    public function test_b3_registration_enforces_the_period_liter_limits(): void
    {
        $desaId = DB::table('desa')->insertGetId(['nama_desa' => 'Desa Uji'], 'id_desa');
        $masyarakatId = DB::table('masyarakat')->insertGetId([
            'nama' => 'Warga Uji',
            'id_desa' => $desaId,
        ], 'id_masyarakat');
        $periodeId = DB::table('b3_periode')->insertGetId([
            'tgl_buka' => now()->subDay()->toDateString(),
            'tgl_tutup' => now()->addDay()->toDateString(),
            'tgl_jemput' => now()->addDays(2)->toDateString(),
            'liter_min' => 2,
            'liter_max' => 5,
        ], 'id_periode');
        DB::table('b3_periode_desa')->insert([
            'id_periode' => $periodeId,
            'id_desa' => $desaId,
        ]);
        DB::table('jenis_sampah')->insert([
            'jenis' => 'Oli bekas',
            'satuan' => 'Lt',
            'kategori' => 'b3',
            'aktif' => true,
        ]);

        $this->postJson('/api/b3', [
            'id_periode' => $periodeId,
            'id_masyarakat' => $masyarakatId,
            'est_liter' => 1,
            'items' => [['jenis_b3' => 'Oli bekas']],
        ])
            ->assertStatus(422)
            ->assertJsonPath('errors.est_liter.0', 'Volume harus antara 2 dan 5 liter.');

        $this->postJson('/api/b3', [
            'id_periode' => $periodeId,
            'id_masyarakat' => $masyarakatId,
            'est_liter' => 6,
            'items' => [['jenis_b3' => 'Oli bekas']],
        ])
            ->assertStatus(422)
            ->assertJsonPath('errors.est_liter.0', 'Volume harus antara 2 dan 5 liter.');
    }

    public function test_legacy_pickup_statuses_are_normalized_without_losing_rejection_status(): void
    {
        $menungguId = DB::table('b3_pendaftarans')->insertGetId([
            'id_periode' => 1,
            'status' => 'menunggu_verifikasi',
        ]);
        $tidakSesuaiId = DB::table('b3_pendaftarans')->insertGetId([
            'id_periode' => 1,
            'status' => 'menunggu_verifikasi',
            'alasan_tidak_sesuai' => 'Jenis tidak sesuai',
        ]);
        $diverifikasiId = DB::table('b3_pendaftarans')->insertGetId([
            'id_periode' => 1,
            'status' => 'diverifikasi',
        ]);

        $migration = require base_path('database/migrations/2026_12_03_000003_normalize_legacy_b3_statuses.php');
        $migration->up();

        $this->assertSame('selesai', DB::table('b3_pendaftarans')->where('id', $menungguId)->value('status'));
        $this->assertSame('tidak_sesuai', DB::table('b3_pendaftarans')->where('id', $tidakSesuaiId)->value('status'));
        $this->assertSame('selesai', DB::table('b3_pendaftarans')->where('id', $diverifikasiId)->value('status'));
    }

    public function test_assigning_a_period_schedules_all_pending_registrations_under_one_petugas(): void
    {
        $this->assertFalse(Route::has('admin.b3.pendaftaran.tugaskan'));

        DB::table('petugas')->insert([
            'id_petugas' => 7,
            'nama_lengkap' => 'Petugas Uji',
            'level' => 'petugas_dlh',
        ]);
        $periodeId = DB::table('b3_periode')->insertGetId([
            'tgl_buka' => now()->subDays(5)->toDateString(),
            'tgl_tutup' => now()->subDays(2)->toDateString(),
            'tgl_jemput' => now()->toDateString(),
            'selesai_at' => null,
        ], 'id_periode');
        $terdaftarId = DB::table('b3_pendaftarans')->insertGetId([
            'id_periode' => $periodeId,
            'status' => 'terdaftar',
        ]);
        $dijadwalkanId = DB::table('b3_pendaftarans')->insertGetId([
            'id_periode' => $periodeId,
            'id_petugas' => 99,
            'status' => 'dijadwalkan',
        ]);

        $this->withoutMiddleware()
            ->post("/admin/b3/periode/{$periodeId}/tugaskan", ['id_petugas' => 7])
            ->assertRedirect();

        $this->assertDatabaseHas('b3_periode', [
            'id_periode' => $periodeId,
            'id_petugas' => 7,
        ]);
        foreach ([$terdaftarId, $dijadwalkanId] as $pendaftaranId) {
            $this->assertDatabaseHas('b3_pendaftarans', [
                'id' => $pendaftaranId,
                'status' => 'dijadwalkan',
                'id_petugas' => null,
            ]);
        }
    }

    public function test_petugas_can_finish_a_closed_route_without_registrations(): void
    {
        $periodeId = DB::table('b3_periode')->insertGetId([
            'tgl_buka' => now()->subDays(5)->toDateString(),
            'tgl_tutup' => now()->subDay()->toDateString(),
            'tgl_jemput' => now()->toDateString(),
            'id_petugas' => 7,
            'selesai_at' => null,
        ], 'id_periode');

        $this->postJson('/api/petugas/b3-rute/selesai', ['id_petugas' => 7])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertNotNull(
            DB::table('b3_periode')->where('id_periode', $periodeId)->value('selesai_at')
        );
    }

    public function test_pickup_and_route_summaries_include_weight_and_liters(): void
    {
        $periodeId = DB::table('b3_periode')->insertGetId([
            'tgl_buka' => now()->subDays(5)->toDateString(),
            'tgl_tutup' => now()->subDay()->toDateString(),
            'tgl_jemput' => now()->toDateString(),
            'id_petugas' => 7,
            'selesai_at' => null,
        ], 'id_periode');
        DB::table('b3_pendaftarans')->insert([
            'id_periode' => $periodeId,
            'id_petugas' => 7,
            'status' => 'selesai',
            'est_berat' => 5,
            'est_liter' => 4,
            'berat_dijemput' => 3,
            'liter_dijemput' => 6,
        ]);

        $this->getJson('/api/petugas/b3-muatan?id_petugas=7')
            ->assertOk()
            ->assertJsonPath('data.berat_aktual', 3)
            ->assertJsonPath('data.liter_aktual', 6);

        $this->getJson('/api/petugas/b3-rute?id_petugas=7')
            ->assertOk()
            ->assertJsonPath('data.total_berat', 5)
            ->assertJsonPath('data.total_liter', 4)
            ->assertJsonPath('data.list_desa.0.est_berat_desa', 5)
            ->assertJsonPath('data.list_desa.0.est_liter_desa', 4);
    }

    private function createSchema(): void
    {
        Schema::create('desa', function (Blueprint $table) {
            $table->increments('id_desa');
            $table->string('nama_desa');
        });

        Schema::create('masyarakat', function (Blueprint $table) {
            $table->increments('id_masyarakat');
            $table->string('nama');
            $table->string('no_telepon')->nullable();
            $table->string('alamat')->nullable();
            $table->unsignedInteger('id_desa')->nullable();
            $table->decimal('saldo', 12, 2)->default(0);
        });

        Schema::create('pns', function (Blueprint $table) {
            $table->increments('id_pns');
            $table->string('nama')->nullable();
            $table->string('no_telepon')->nullable();
            $table->string('alamat')->nullable();
        });

        Schema::create('petugas', function (Blueprint $table) {
            $table->increments('id_petugas');
            $table->string('nama_lengkap')->nullable();
            $table->string('level')->nullable();
        });

        Schema::create('b3_periode', function (Blueprint $table) {
            $table->increments('id_periode');
            $table->date('tgl_buka');
            $table->date('tgl_tutup');
            $table->date('tgl_jemput');
            $table->decimal('berat_min', 8, 2)->default(0);
            $table->decimal('berat_max', 8, 2)->default(99999);
            $table->decimal('liter_min', 8, 2)->default(0);
            $table->decimal('liter_max', 8, 2)->default(99999);
            $table->timestamp('selesai_at')->nullable();
            $table->unsignedInteger('id_petugas')->nullable();
            $table->timestamps();
        });

        Schema::create('b3_periode_desa', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('id_periode');
            $table->unsignedInteger('id_desa');
        });

        Schema::create('jenis_sampah', function (Blueprint $table) {
            $table->increments('id_jenis_sampah');
            $table->string('jenis');
            $table->string('satuan')->nullable();
            $table->string('kategori')->nullable();
            $table->boolean('aktif')->default(true);
        });

        Schema::create('b3_pendaftarans', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('id_periode');
            $table->unsignedInteger('id_masyarakat')->nullable();
            $table->unsignedInteger('id_pns')->nullable();
            $table->unsignedInteger('id_desa')->nullable();
            $table->string('status');
            $table->unsignedInteger('id_petugas')->nullable();
            $table->decimal('est_berat', 8, 2)->default(0);
            $table->decimal('est_liter', 8, 2)->default(0);
            $table->decimal('berat_dijemput', 8, 2)->nullable();
            $table->decimal('liter_dijemput', 8, 2)->nullable();
            $table->decimal('berat_verifikasi', 8, 2)->nullable();
            $table->decimal('total_imbalan', 12, 2)->default(0);
            $table->text('catatan_verifikasi')->nullable();
            $table->timestamp('tgl_verifikasi')->nullable();
            $table->timestamp('tgl_dijemput')->nullable();
            $table->timestamp('tgl_dijadwalkan')->nullable();
            $table->string('foto_bukti')->nullable();
            $table->string('alasan_tidak_ada')->nullable();
            $table->text('catatan_tidak_ada')->nullable();
            $table->timestamp('tgl_tidak_ada')->nullable();
            $table->text('alasan_tidak_sesuai')->nullable();
            $table->timestamps();
        });

        Schema::create('b3_pendaftaran_items', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('id_pendaftaran');
            $table->string('jenis_b3');
            $table->decimal('jumlah', 10, 2)->default(0);
            $table->string('satuan')->nullable();
            $table->decimal('jumlah_petugas', 10, 2)->nullable();
            $table->decimal('jumlah_verifikasi', 10, 2)->nullable();
            $table->decimal('harga_satuan', 12, 2)->default(0);
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->timestamps();
        });
    }
}
