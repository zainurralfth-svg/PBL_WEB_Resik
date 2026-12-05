{{-- Tab PENDAFTARAN. Dipanggil dari B3/Index.blade.php. Variabel: $pendaftarans, $desas, $periodes, $tabelBelumAda --}}

@if (! empty($tabelBelumAda))
    <div class="b3-alert b3-alert--err" role="status">
        Tabel B3 belum dibuat di database, jadi daftar masih kosong. Tampilan halaman sudah bisa dilihat; data akan muncul setelah tabel dibuat.
    </div>
@endif

{{-- Filter periode + desa. Penugasan petugas dikelola dari tab Periode. --}}
<form method="GET" action="{{ route('admin.b3.pendaftaran.index') }}" class="b3-filter b3-filter--bar">
    @if (request('q')) <input type="hidden" name="q" value="{{ request('q') }}"> @endif
    <label for="b3-periode" style="position:absolute;left:-9999px">Filter periode</label>
    <select id="b3-periode" name="periode_id" class="b3-select" onchange="this.form.submit()">
        <option value="">Semua periode</option>
        @foreach ($periodes as $p)
            <option value="{{ $p->id_periode }}" @selected(request('periode_id') == $p->id_periode)>
                Periode {{ isset($p->tgl_jemput) ? $p->tgl_jemput->locale('id')->translatedFormat('M Y') : '#' . $p->id_periode }}
            </option>
        @endforeach
    </select>
    <label for="b3-desa" style="position:absolute;left:-9999px">Filter desa</label>
    <select id="b3-desa" name="desa_id" class="b3-select" onchange="this.form.submit()">
        <option value="">Semua desa</option>
        @foreach ($desas as $desa)
            <option value="{{ $desa->id_desa }}" @selected(request('desa_id') == $desa->id_desa)>{{ $desa->nama_desa }}</option>
        @endforeach
    </select>
</form>

{{-- Tabel --}}
<div class="b3-tablewrap">
    <table class="b3-table">
        <thead>
            <tr>
                <th>Nama</th>
                <th>Desa</th>
                <th>B3 Didaftarkan</th>
                <th>Est. berat</th>
                <th>Status</th>
                <th>Petugas DLH</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($pendaftarans as $row)
                <tr>
                    <td>{{ $row->nama_pendaftar }}</td>
                    <td>{{ $row->desa->nama_desa ?? '-' }}</td>
                    <td>{{ $row->items->pluck('jenis_b3')->implode(', ') ?: '-' }}</td>
                    <td><span class="b3-pill b3-pill--{{ $row->status }}">{{ $row->status_label }}</span></td>
                    <td>{{ $row->est_berat_label }}</td>
                    <td>{{ $row->petugas?->nama_lengkap ?? $row->periode?->petugas?->nama_lengkap ?? 'Belum ditugaskan' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="b3-kosong">
                        Belum ada pendaftaran B3 @if (request('desa_id') || request('q')) dengan filter ini @endif.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

@if ($pendaftarans->hasPages())
    <div class="b3-pager">{{ $pendaftarans->links('vendor.pagination.b3') }}</div>
@endif
