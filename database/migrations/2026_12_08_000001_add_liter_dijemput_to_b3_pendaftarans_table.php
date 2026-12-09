<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('b3_pendaftarans', function (Blueprint $table) {
            if (! Schema::hasColumn('b3_pendaftarans', 'liter_dijemput')) {
                $table->decimal('liter_dijemput', 10, 2)->nullable()->after('berat_dijemput');
            }
        });
    }

    public function down(): void
    {
        Schema::table('b3_pendaftarans', function (Blueprint $table) {
            if (Schema::hasColumn('b3_pendaftarans', 'liter_dijemput')) {
                $table->dropColumn('liter_dijemput');
            }
        });
    }
};