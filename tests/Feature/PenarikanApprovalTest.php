<?php

namespace Tests\Feature;

use App\Http\Controllers\BankSampah\PenarikanController as AdminPenarikanController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PenarikanApprovalTest extends TestCase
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
        Event::fake();

        Schema::create('desa', function (Blueprint $table) {
            $table->unsignedBigInteger('id_desa')->primary();
            $table->string('nama_desa')->nullable();
        });

        Schema::create('masyarakat', function (Blueprint $table) {
            $table->id('id_masyarakat');
            $table->string('nama');
            $table->unsignedBigInteger('id_desa')->nullable();
            $table->decimal('saldo', 12, 2)->default(0);
            $table->string('fcm_token')->nullable();
            $table->timestamps();
        });

        Schema::create('pns', function (Blueprint $table) {
            $table->id('id_pns');
            $table->string('nama');
            $table->unsignedBigInteger('id_dinas')->nullable();
            $table->decimal('saldo', 12, 2)->default(0);
            $table->string('fcm_token')->nullable();
            $table->timestamps();
        });

        Schema::create('dinas', function (Blueprint $table) {
            $table->unsignedBigInteger('id_dinas')->primary();
            $table->string('nama_dinas')->nullable();
        });

        Schema::create('penarikan', function (Blueprint $table) {
            $table->id('id_penarikan');
            $table->unsignedBigInteger('id_masyarakat')->nullable();
            $table->unsignedBigInteger('id_pns')->nullable();
            $table->string('nama_penerima')->nullable();
            $table->decimal('jumlah_uang', 12, 2);
            $table->string('jenis_ewallet')->nullable();
            $table->string('nomor_ewallet')->nullable();
            $table->string('jenis_layanan')->nullable();
            $table->string('nama_bank')->nullable();
            $table->string('status');
            $table->text('alasan_penolakan')->nullable();
            $table->timestamp('tanggal_penarikan')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamp('tanggal_disetujui')->nullable();
            $table->boolean('saldo_dipotong')->default(true);
        });

        Schema::create('admin', function (Blueprint $table) {
            $table->unsignedBigInteger('id_admin')->primary();
            $table->unsignedBigInteger('id_desa')->nullable();
        });

        Schema::create('admin_fcm_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_admin');
            $table->string('fcm_token');
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('tipe_user');
            $table->string('title');
            $table->text('body');
            $table->string('type');
            $table->text('data');
            $table->boolean('is_read');
            $table->timestamps();
        });

        DB::table('masyarakat')->insert([
            'id_masyarakat' => 1,
            'nama' => 'Test User',
            'saldo' => 100000,
        ]);
    }

    public function test_withdrawal_request_keeps_balance_unchanged_until_admin_approval(): void
    {
        $response = $this->postJson('/api/penarikan', $this->requestData(60000));

        $response->assertOk()
            ->assertJsonPath('data.status', 'diproses');
        $this->assertSame(100000.0, (float) DB::table('masyarakat')->value('saldo'));

        $penarikanId = $response->json('data.id');
        $adminResponse = app(AdminPenarikanController::class)->updateStatus(
            Request::create('/', 'PUT', ['status' => 'berhasil']),
            $penarikanId
        );

        $this->assertSame(200, $adminResponse->getStatusCode());
        $this->assertSame(40000.0, (float) DB::table('masyarakat')->value('saldo'));
        $this->assertDatabaseHas('penarikan', [
            'id_penarikan' => $penarikanId,
            'status' => 'berhasil',
            'saldo_dipotong' => 1,
        ]);
    }

    public function test_rejected_new_request_does_not_change_balance(): void
    {
        $response = $this->postJson('/api/penarikan', $this->requestData(60000));
        $response->assertOk();

        $adminResponse = app(AdminPenarikanController::class)->updateStatus(
            Request::create('/', 'PUT', [
                'status' => 'ditolak',
                'alasan_penolakan' => 'Data rekening tidak sesuai',
            ]),
            $response->json('data.id')
        );

        $this->assertSame(200, $adminResponse->getStatusCode());
        $this->assertSame(100000.0, (float) DB::table('masyarakat')->value('saldo'));
    }

    public function test_rejecting_legacy_request_refunds_its_previously_deducted_balance(): void
    {
        DB::table('masyarakat')->where('id_masyarakat', 1)->update(['saldo' => 40000]);
        $penarikanId = DB::table('penarikan')->insertGetId([
            'id_masyarakat' => 1,
            'nama_penerima' => 'Test User',
            'jumlah_uang' => 60000,
            'jenis_layanan' => 'e-wallet',
            'jenis_ewallet' => 'Dana',
            'nomor_ewallet' => '08123456789',
            'status' => 'diproses',
            'tanggal_penarikan' => now(),
            'saldo_dipotong' => true,
        ], 'id_penarikan');

        $adminResponse = app(AdminPenarikanController::class)->updateStatus(
            Request::create('/', 'PUT', [
                'status' => 'ditolak',
                'alasan_penolakan' => 'Data rekening tidak sesuai',
            ]),
            $penarikanId
        );

        $this->assertSame(200, $adminResponse->getStatusCode());
        $this->assertSame(100000.0, (float) DB::table('masyarakat')->value('saldo'));
        $this->assertDatabaseHas('penarikan', [
            'id_penarikan' => $penarikanId,
            'status' => 'ditolak',
            'saldo_dipotong' => 0,
        ]);
    }

    public function test_pending_requests_reserve_balance_without_deducting_it(): void
    {
        $firstResponse = $this->postJson('/api/penarikan', $this->requestData(70000));
        $firstResponse->assertOk();

        $secondResponse = $this->postJson('/api/penarikan', $this->requestData(40000));
        $secondResponse->assertUnprocessable();
        $this->assertSame(100000.0, (float) DB::table('masyarakat')->value('saldo'));
    }

    private function requestData(float $amount): array
    {
        return [
            'id_masyarakat' => 1,
            'id_pns' => null,
            'tipe_user' => 'masyarakat',
            'nama_penerima' => 'Test User',
            'jenis_layanan' => 'e-wallet',
            'jenis_ewallet' => 'Dana',
            'nomor_ewallet' => '08123456789',
            'jumlah_uang' => $amount,
        ];
    }
}
