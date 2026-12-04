<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class B3Pendaftaran extends Model
{
    public const TERDAFTAR = 'terdaftar';
    public const DIJADWALKAN = 'dijadwalkan';
    public const MENUNGGU_VERIFIKASI = 'menunggu_verifikasi';
    public const DIVERIFIKASI = 'diverifikasi';
    public const SELESAI = 'selesai';
    public const TIDAK_ADA_DI_TEMPAT = 'tidak_ada_di_tempat';
    public const TIDAK_SESUAI = 'tidak_sesuai';

    public const STATUS_LABEL = [
        self::TERDAFTAR => 'Terdaftar',
        self::DIJADWALKAN => 'Dijadwalkan',
        self::MENUNGGU_VERIFIKASI => 'Menunggu verifikasi',
        self::DIVERIFIKASI => 'Diverifikasi',
        self::SELESAI => 'Selesai',
        self::TIDAK_ADA_DI_TEMPAT => 'Tidak ada di tempat',
        self::TIDAK_SESUAI => 'Tidak sesuai',
    ];

    public const ALASAN_TIDAK_ADA = [
        'rumah_kosong' => 'Rumah kosong',
        'tidak_bisa_dihubungi' => 'Warga tidak bisa dihubungi',
        'b3_belum_disiapkan' => 'B3 belum disiapkan / tidak ada di lokasi',
        'lainnya' => 'Lainnya',
    ];

    protected $table = 'b3_pendaftarans';

    protected $fillable = [
        'id_periode',
        'id_masyarakat',
        'id_pns',
        'id_desa',
        'est_berat',
        'status',
        'id_petugas',
        'total_imbalan',
        'catatan_verifikasi',
        'tgl_verifikasi',
        'berat_dijemput',
        'berat_verifikasi',
        'tgl_dijadwalkan',
        'tgl_dijemput',
        'alasan_tidak_sesuai',
        'foto_bukti',
        'alasan_tidak_ada',
        'catatan_tidak_ada',
        'tgl_tidak_ada',
        'satuan',
        'est_berat',
        'est_liter',
    ];

    protected $casts = [
        'est_berat' => 'decimal:2',
        'est_liter' => 'decimal:2',
        'berat_dijemput' => 'decimal:2',
        'berat_verifikasi' => 'decimal:2',
        'total_imbalan' => 'decimal:2',
        'tgl_verifikasi' => 'datetime',
        'berat_dijemput' => 'decimal:2',
        'berat_verifikasi' => 'decimal:2',
        'tgl_dijadwalkan' => 'datetime',
        'tgl_dijemput' => 'datetime',
        'tgl_tidak_ada' => 'datetime',
    ];

    /** B3Periode dibuat oleh temanmu; relasi ini baru dipakai kalau modelnya sudah ada. */
    public function periode(): BelongsTo
    {
        return $this->belongsTo(B3Periode::class, 'id_periode');
    }

    /** "Rumah kosong" dari kode alasan_tidak_ada; null jika bukan status tidak ada di tempat. */
    public function getAlasanTidakAdaLabelAttribute(): ?string
    {
        if (! $this->alasan_tidak_ada) {
            return null;
        }
        return self::ALASAN_TIDAK_ADA[$this->alasan_tidak_ada] ?? $this->alasan_tidak_ada;
    }

    public function masyarakat(): BelongsTo
    {
        return $this->belongsTo(Masyarakat::class, 'id_masyarakat', 'id_masyarakat');
    }

    public function pns(): BelongsTo
    {
        return $this->belongsTo(Pns::class, 'id_pns', 'id_pns');
    }

    /** Nama pendaftar, baik warga maupun PNS */
    public function getNamaPendaftarAttribute(): string
    {
        return $this->masyarakat->nama ?? $this->pns->nama ?? '-';
    }

    public function desa(): BelongsTo
    {
        return $this->belongsTo(Desa::class, 'id_desa', 'id_desa');
    }

    public function getNamaDesaAttribute(): string
    {
        return $this->desa->nama_desa ?? '-';
    }

    public function petugas(): BelongsTo
    {
        return $this->belongsTo(Petugas::class, 'id_petugas', 'id_petugas');
    }

    public function getPetugasNamaAttribute(): string
    {
        return $this->petugas->nama_lengkap ?? $this->petugas->nama ?? '-';
    }

    public function items(): HasMany
    {
        return $this->hasMany(B3PendaftaranItem::class, 'id_pendaftaran');
    }

    /** Batasi ke satu desa (untuk admin desa). Kosong = semua desa (super admin). */
    public function scopeUntukDesa($query, $idDesa)
    {
        return $idDesa ? $query->where('id_desa', $idDesa) : $query;
    }

    /** Angka merah di tab Pendaftaran: yang belum ditugaskan */
    public static function jumlahBaru($idDesa = null): int
    {
        if (! Schema::hasTable((new static)->getTable())) {
            return 0;
        }

        return static::untukDesa($idDesa)->where('status', self::TERDAFTAR)->count();
    }

    /** "Baterai bekas x20, Lampu neon x4" */
    public function getItemsTextAttribute(): string
    {
        return $this->items
            ->map(fn ($item) => $item->jenis_b3 . ($item->jumlah_label ? ' ' . $item->jumlah_label : ''))
            ->implode(', ');
    }

    /** Teks barang yang dibawa petugas di lapangan. Jika masih dijadwalkan, tampil '-' */
    public function getItemsDibawaPetugasTextAttribute(): string
    {
        if (in_array($this->status, [self::DIJADWALKAN, self::TERDAFTAR, self::TIDAK_ADA_DI_TEMPAT], true)) {
            return '-';
        }

        $list = $this->items->map(function ($item) {
            $jml = $item->jumlah_petugas ?? $item->jumlah_verifikasi ?? $item->jumlah;
            return $item->jenis_b3 . ' ' . B3Pendaftaran::fmtAngka($jml) . ($item->satuan ? ' ' . $item->satuan : '');
        })->filter();

        return $list->isNotEmpty() ? $list->implode(', ') : '-';
    }

    /** "1,2 kg", "2 kg" */
    public function getEstBeratLabelAttribute(): string
    {
        $bagian = [];
        if ((float) $this->est_berat > 0) {
            $bagian[] = self::fmtAngka($this->est_berat) . ' kg';
        }
        if ((float) $this->est_liter > 0) {
            $bagian[] = self::fmtAngka($this->est_liter) . ' liter';
        }

        return $bagian ? implode(' + ', $bagian) : '-';
    }
    public function getBeratAktualLabelAttribute(): string
    {
        $kg = (float) $this->berat_dijemput;
        $liter = (float) $this->items
            ->where('ukur', 'liter')
            ->sum(fn ($i) => (float) $i->jumlah_petugas);

        $bagian = [];
        if ($kg > 0) {
            $bagian[] = self::fmtAngka($kg) . ' kg';
        }
        if ($liter > 0) {
            $bagian[] = self::fmtAngka($liter) . ' liter';
        }

        return $bagian ? implode(' + ', $bagian) : '-';
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABEL[$this->status] ?? $this->status;
    }

    public static function fmtAngka($v, int $desimal = 2): string
    {
        $s = number_format((float) $v, $desimal, ',', '');

        return rtrim(rtrim($s, '0'), ',');
    }

    public function getTotalImbalanLabelAttribute(): string
    {
        return 'Rp ' . number_format((float) $this->total_imbalan, 0, ',', '.');
    }
}