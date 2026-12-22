<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class B3PendaftaranItem extends Model
{
    protected $table = 'b3_pendaftaran_items';

    protected $fillable = [
        'id_pendaftaran',
        'jenis_b3',
        'satuan',
        'jumlah',
        'jumlah_petugas',
        'jumlah_verifikasi',
        'harga_satuan',
        'subtotal',
    ];

    protected $casts = [
        'jumlah' => 'decimal:2',
        'jumlah_petugas' => 'decimal:2',
        'jumlah_verifikasi' => 'decimal:2',
        'harga_satuan' => 'decimal:2',
        'subtotal' => 'decimal:2',
    ];

    public function pendaftaran(): BelongsTo
    {
        return $this->belongsTo(B3Pendaftaran::class, 'id_pendaftaran');
    }

    public function getJumlahLabelAttribute(): string
    {
        if ((float) $this->jumlah <= 0) {
            return '';
        }

        return B3Pendaftaran::fmtAngka($this->jumlah) . ($this->satuan ? ' ' . $this->satuan : '');
    }

        /** 'kg' | 'liter' | 'lain' berdasarkan satuan (item lama tanpa satuan = 'lain') */
    public function getUkurAttribute(): string
    {
        $s = mb_strtolower(trim((string) $this->satuan));

        if (in_array($s, ['kg', 'kilogram', 'kilo'], true)) return 'kg';
        if (in_array($s, ['lt', 'l', 'liter', 'litre'], true)) return 'liter';

        return 'lain';
    }
}
