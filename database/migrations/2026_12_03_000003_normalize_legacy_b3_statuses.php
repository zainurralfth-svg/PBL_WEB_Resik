<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('b3_pendaftarans') || ! Schema::hasColumn('b3_pendaftarans', 'status')) {
            return;
        }

        if (Schema::hasColumn('b3_pendaftarans', 'alasan_tidak_sesuai')) {
            DB::table('b3_pendaftarans')
                ->where('status', 'menunggu_verifikasi')
                ->whereNotNull('alasan_tidak_sesuai')
                ->where('alasan_tidak_sesuai', '<>', '')
                ->update(['status' => 'tidak_sesuai']);

            DB::table('b3_pendaftarans')
                ->where('status', 'menunggu_verifikasi')
                ->where(function ($query) {
                    $query->whereNull('alasan_tidak_sesuai')
                        ->orWhere('alasan_tidak_sesuai', '');
                })
                ->update(['status' => 'selesai']);
        } else {
            DB::table('b3_pendaftarans')
                ->where('status', 'menunggu_verifikasi')
                ->update(['status' => 'selesai']);
        }

        DB::table('b3_pendaftarans')
            ->where('status', 'diverifikasi')
            ->update(['status' => 'selesai']);
    }

    public function down(): void
    {
        // Keep normalized statuses to avoid restoring an obsolete verification flow.
    }
};
