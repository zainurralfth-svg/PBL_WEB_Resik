<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('b3_pendaftarans') || DB::getDriverName() !== 'mysql') {
            return;
        }

        $kolom = DB::selectOne("SHOW COLUMNS FROM `b3_pendaftarans` WHERE Field = 'status'");
        if (! $kolom || stripos($kolom->Type, 'enum(') !== 0) {
            return;
        }

        preg_match_all("/'((?:[^']|'')*)'/", $kolom->Type, $matches);
        $nilai = array_map(fn ($value) => str_replace("''", "'", $value), $matches[1]);
        if (in_array('selesai', $nilai, true)) {
            return;
        }

        $nilai[] = 'selesai';
        $daftar = implode(',', array_map(fn ($value) => DB::getPdo()->quote($value), $nilai));
        $default = $kolom->Default !== null ? ' DEFAULT ' . DB::getPdo()->quote($kolom->Default) : '';
        $nullable = $kolom->Null === 'YES' ? ' NULL' : ' NOT NULL';

        DB::statement("ALTER TABLE `b3_pendaftarans` MODIFY `status` ENUM({$daftar}){$nullable}{$default}");
    }

    public function down(): void
    {
        // Keep the status value so existing completed pickups remain valid.
    }
};
