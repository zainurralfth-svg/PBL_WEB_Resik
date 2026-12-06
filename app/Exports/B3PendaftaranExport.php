<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Export daftar pendaftaran B3 / data penjemputan B3 (sesuai filter di layar).
 * Tanpa harga dan saldo.
 */
class B3PendaftaranExport implements FromCollection, WithHeadings, WithStyles, ShouldAutoSize
{
    protected Collection $data;

    public function __construct(Collection $data)
    {
        $this->data = $data;
    }

    public function collection()
    {
        return $this->data->values()->map(fn ($r, $i) => [
            $i + 1,
            $r->nama_pendaftar,
            $r->desa->nama_desa ?? '-',
            $r->items->pluck('jenis_b3')->implode(', ') ?: '-',
            $r->est_berat_label,
            $r->items_dibawa_petugas_text,
            $r->status_label,
            $r->petugas->nama_lengkap ?? $r->periode?->petugas?->nama_lengkap ?? '-',
            optional($r->created_at)->format('d-m-Y H:i'),
        ]);
    }

    public function headings(): array
    {
        return ['No', 'Nama', 'Desa', 'Jenis B3', 'Perkiraan', 'Jumlah Aktual', 'Status', 'Petugas DLH', 'Tanggal Daftar'];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '4FA574']],
            ],
        ];
    }
}