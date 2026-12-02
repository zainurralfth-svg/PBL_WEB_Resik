<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JenisSampah extends Model
{
    protected $table = 'jenis_sampah';
    protected $primaryKey = 'id_jenis_sampah';
    public $timestamps = false; // Karena di screenshot tidak ada created_at/updated_at

        protected $fillable = [
        'jenis',
        'satuan',
        'harga',
        'gambar',
        'kategori',
        'aktif',
    ];

    protected $casts = [
        'harga' => 'decimal:2',
        'aktif' => 'boolean',
    ];

    /** Sampah bank sampah biasa (alur setor/penjemputan). */
    public function scopeUmum($query)
    {
        return $query->where('kategori', 'umum');
    }

    /** Barang B3 (alur penjemputan berperiode). */
    public function scopeB3($query)
    {
        return $query->where('kategori', 'b3');
    }
}
