<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('b3_pendaftarans')) {
            return;
        }

        Schema::table('b3_pendaftarans', function (Blueprint $table) {
            if (! Schema::hasColumn('b3_pendaftarans', 'alasan_tidak_ada')) {
                $table->string('alasan_tidak_ada', 50)->nullable();
            }
            if (! Schema::hasColumn('b3_pendaftarans', 'catatan_tidak_ada')) {
                $table->text('catatan_tidak_ada')->nullable();
            }
            if (! Schema::hasColumn('b3_pendaftarans', 'tgl_tidak_ada')) {
                $table->timestamp('tgl_tidak_ada')->nullable();
            }
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        // Tambah nilai enum yang kurang tanpa membuang nilai yang sudah ada
        $kolom = DB::selectOne("SHOW COLUMNS FROM `b3_pendaftarans` WHERE Field = 'status'");
        if (! $kolom || stripos($kolom->Type, 'enum(') !== 0) {
            return;
        }

        preg_match_all("/'((?:[^']|'')*)'/", $kolom->Type, $m);
        $nilai = array_map(fn ($v) => str_replace("''", "'", $v), $m[1]);

        $tambah = array_diff(['tidak_sesuai', 'tidak_ada_di_tempat'], $nilai);
        if (! $tambah) {
            return;
        }

        $semua    = array_merge($nilai, $tambah);
        $daftar   = implode(',', array_map(fn ($v) => DB::getPdo()->quote($v), $semua));
        $default  = $kolom->Default !== null ? ' DEFAULT ' . DB::getPdo()->quote($kolom->Default) : '';
        $nullable = $kolom->Null === 'YES' ? ' NULL' : ' NOT NULL';

        DB::statement("ALTER TABLE `b3_pendaftarans` MODIFY `status` ENUM({$daftar}){$nullable}{$default}");
    }

    public function down(): void
    {
        if (! Schema::hasTable('b3_pendaftarans')) {
            return;
        }

        Schema::table('b3_pendaftarans', function (Blueprint $table) {
            foreach (['alasan_tidak_ada', 'catatan_tidak_ada', 'tgl_tidak_ada'] as $k) {
                if (Schema::hasColumn('b3_pendaftarans', $k)) {
                    $table->dropColumn($k);
                }
            }
        });
    }
};