<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SetorExport implements FromCollection, WithHeadings, WithStyles, WithColumnFormatting, ShouldAutoSize
{
    protected Collection $setorData;

    public function __construct(Collection $setorData)
    {
        $this->setorData = $setorData;
    }

    public function collection()
    {
        return $this->setorData->values()->map(function ($row, $index) {
            $pengguna = $row->masyarakat ?: $row->pns;
            $namaPengguna = $pengguna->nama ?? 'Unknown';
            $kecamatan = $row->masyarakat->desa->kecamatan->nama_kecamatan
                ?? $row->pns->desa->kecamatan->nama_kecamatan
                ?? '-';
            $desa = $row->masyarakat->desa->nama_desa
                ?? $row->pns->desa->nama_desa
                ?? '-';

            if ($row->masyarakat) {
                $pekerjaan = "Masyarakat ({$kecamatan}, {$desa})";
            } else {
                $instansi = $row->pns->dinas->nama_dinas ?? 'ASN/PNS';
                $pekerjaan = "{$instansi} ({$kecamatan}, {$desa})";
            }

            $namaPetugas = $row->petugas->nama_lengkap ?? '-';
            $wilayahPetugas = $row->petugas->nama_wilayah ?? '';
            $petugas = $wilayahPetugas ? "{$namaPetugas} - {$wilayahPetugas}" : $namaPetugas;

            return [
                $index + 1,
                $namaPengguna,
                optional($row->tanggal_transaksi)->format('d/m/Y H:i'),
                $pekerjaan,
                $row->jenisSampah->jenis ?? 'N/A',
                (float) $row->berat,
                (float) $row->total_rupiah,
                (float) $row->harga_per_kg,
                $petugas,
            ];
        });
    }

    public function headings(): array
    {
        return [
            'No',
            'Nama Pengguna',
            'Waktu Setor',
            'Pekerjaan (instansi/masyarakat beserta wilayahnya)',
            'Jenis Sampah',
            'Berat (Kg)',
            'Harga (total)',
            'Harga per Kg',
            'Petugas',
        ];
    }

    public function columnFormats(): array
    {
        return [
            'F' => '#,##0.00',
            'G' => '"Rp" #,##0.00',
            'H' => '"Rp" #,##0.00',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        $sheet->getStyle('A1:I1')->getFont()->setBold(true);

        return [];
    }
}
