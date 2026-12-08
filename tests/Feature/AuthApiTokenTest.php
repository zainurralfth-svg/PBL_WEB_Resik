<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AuthApiTokenTest extends TestCase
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

        Schema::create('kecamatan', function (Blueprint $table) {
            $table->increments('id_kecamatan');
            $table->string('nama_kecamatan')->nullable();
        });

        Schema::create('desa', function (Blueprint $table) {
            $table->increments('id_desa');
            $table->unsignedInteger('id_kecamatan')->nullable();
            $table->string('nama_desa')->nullable();
        });

        Schema::create('masyarakat', function (Blueprint $table) {
            $table->increments('id_masyarakat');
            $table->string('nama');
            $table->string('email')->unique();
            $table->string('password');
            $table->unsignedInteger('id_desa')->nullable();
            $table->decimal('saldo', 12, 2)->default(0);
        });

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('transaksi_setor', function (Blueprint $table) {
            $table->increments('id_transaksi');
            $table->unsignedInteger('id_masyarakat')->nullable();
            $table->timestamp('tanggal_koreksi')->nullable();
            $table->string('status_transaksi')->nullable();
            $table->decimal('berat', 10, 2)->default(0);
        });
    }

    public function test_login_token_authorizes_the_saldo_endpoint(): void
    {
        $userId = DB::table('masyarakat')->insertGetId([
            'nama' => 'Warga Uji',
            'email' => 'warga@example.test',
            'password' => Hash::make('password'),
            'saldo' => 12500,
        ], 'id_masyarakat');

        $login = $this->postJson('/api/login', [
            'email' => 'warga@example.test',
            'password' => 'password',
        ])->assertOk();

        $token = $login->json('data.token');
        $this->assertIsString($token);
        $this->assertNotSame('', $token);

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson("/api/get-saldo?user_id={$userId}&tipe=masyarakat")
            ->assertOk()
            ->assertJsonPath('data.saldo', 12500);
    }
}
