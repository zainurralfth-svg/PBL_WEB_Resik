<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('b3_pendaftaran_items') && ! Schema::hasColumn('b3_pendaftaran_items', 'satuan')) {
            Schema::table('b3_pendaftaran_items', function (Blueprint $table) {
                $table->string('satuan', 10)->nullable()->after('jumlah');
            });
        }
    }

    public function down(): void
    {
        // dikosongkan agar data satuan tidak hilang
    }
};