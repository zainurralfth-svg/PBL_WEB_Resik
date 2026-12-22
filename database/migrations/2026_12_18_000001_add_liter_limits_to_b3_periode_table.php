<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('b3_periode')) {
            return;
        }

        $addLiterMin = ! Schema::hasColumn('b3_periode', 'liter_min');
        $addLiterMax = ! Schema::hasColumn('b3_periode', 'liter_max');

        if ($addLiterMin || $addLiterMax) {
            Schema::table('b3_periode', function (Blueprint $table) use ($addLiterMin, $addLiterMax) {
                if ($addLiterMin) {
                    $table->decimal('liter_min', 8, 2)->default(0);
                }
                if ($addLiterMax) {
                    $table->decimal('liter_max', 8, 2)->default(99999);
                }
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('b3_periode')) {
            return;
        }

        $columns = array_filter(
            ['liter_min', 'liter_max'],
            fn ($column) => Schema::hasColumn('b3_periode', $column)
        );

        if ($columns) {
            Schema::table('b3_periode', fn (Blueprint $table) => $table->dropColumn($columns));
        }
    }
};
