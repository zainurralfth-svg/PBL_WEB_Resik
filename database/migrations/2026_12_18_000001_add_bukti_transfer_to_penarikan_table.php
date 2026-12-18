<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('penarikan', function (Blueprint $table) {
            // Path relatif foto bukti transfer, contoh: penarikan/bukti/1766000000_bukti_12.jpg
            // Nullable: data lama (sebelum fitur ini) tidak punya bukti.
            $table->string('bukti_transfer', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('penarikan', function (Blueprint $table) {
            $table->dropColumn('bukti_transfer');
        });
    }
};
