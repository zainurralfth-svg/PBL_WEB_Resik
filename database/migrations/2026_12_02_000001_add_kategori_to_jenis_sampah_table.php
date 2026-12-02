<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('jenis_sampah')) {
            return;
        }

        Schema::table('jenis_sampah', function (Blueprint $table) {
            if (! Schema::hasColumn('jenis_sampah', 'kategori')) {
                $table->string('kategori', 10)->default('umum');
            }
            if (! Schema::hasColumn('jenis_sampah', 'aktif')) {
                $table->boolean('aktif')->default(true);
            }
        });
    }

    public function down(): void
    {
        // dikosongkan: menghapus kolom bisa menghilangkan data jenis B3
    }
};