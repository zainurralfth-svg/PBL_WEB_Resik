<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1) Perkiraan liter di pendaftaran (est_berat tetap ada, diisi 0 bila tidak dipakai)
        if (! Schema::hasColumn('b3_pendaftarans', 'est_liter')) {
            Schema::table('b3_pendaftarans', function (Blueprint $t) {
                $t->decimal('est_liter', 8, 2)->default(0)->after('est_berat');
            });
        }

        // 2) Jumlah per jenis jadi desimal (kg / liter bisa 1,5)
        if (Schema::hasColumn('b3_pendaftaran_items', 'jumlah')) {
            DB::statement('ALTER TABLE b3_pendaftaran_items MODIFY jumlah DECIMAL(10,2) NOT NULL DEFAULT 0');
        }
        if (Schema::hasColumn('b3_pendaftaran_items', 'jumlah_petugas')) {
            DB::statement('ALTER TABLE b3_pendaftaran_items MODIFY jumlah_petugas DECIMAL(10,2) NULL');
        }
        if (Schema::hasColumn('b3_pendaftaran_items', 'jumlah_verifikasi')) {
            DB::statement('ALTER TABLE b3_pendaftaran_items MODIFY jumlah_verifikasi DECIMAL(10,2) NULL');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('b3_pendaftarans', 'est_liter')) {
            Schema::table('b3_pendaftarans', fn (Blueprint $t) => $t->dropColumn('est_liter'));
        }
    }
};