{{-- Tab PERIODE (FRONTEND SAJA). Dipanggil dari B3/Index.blade.php.
     Sekarang memakai DATA CONTOH. Nanti, kalau controller sudah mengirim $periodes,
     $terdaftar, $kecamatans, $petugasDlh, dan $bisaKelola, blok "MODE CONTOH" di bawah
     otomatis tidak dipakai dan tampilan memakai data asli. --}}

@php
    // Rute dipakai kalau sudah didaftarkan; kalau belum, tombol aman (tidak error).
    $rute = fn (string $nama, $param = null) => \Illuminate\Support\Facades\Route::has($nama) ? route($nama, $param) : '#';

    // ===== MODE CONTOH: hanya aktif selama controller belum mengirim $periodes =====
    if (! isset($periodes)) {
        $bisaKelola = true;
        $buatDesa = fn ($id, $nama, $kec) => (object) [
            'id_desa' => $id, 'nama_desa' => $nama,
            'kecamatan' => (object) ['nama_kecamatan' => $kec],
        ];
        $nganjuk = collect([[1, 'Payaman'], [2, 'Cangkrimar'], [3, 'Begadung'], [4, 'Sawahan'], [5, 'Gebangayu']])
            ->map(fn ($d) => $buatDesa($d[0], $d[1], 'Nganjuk'));
        $pace = collect([[6, 'Pace 1'], [7, 'Pace 2']])
            ->map(fn ($d) => $buatDesa($d[0], $d[1], 'Pace'));

        $periodes = collect([
            (object) ['id_periode' => 1, 'desa' => $nganjuk->whereIn('id_desa', [1, 2, 3])->values(),
                'tgl_buka' => \Carbon\Carbon::create(2026, 10, 1), 'tgl_tutup' => \Carbon\Carbon::create(2026, 10, 12),
                'tgl_jemput' => \Carbon\Carbon::create(2026, 10, 15), 'berat_min' => 1, 'berat_max' => 10,
                'liter_min' => 1, 'liter_max' => 10,
                'petugas' => null, 'status' => 'Dibuka'],
            (object) ['id_periode' => 2, 'desa' => $nganjuk->whereIn('id_desa', [4, 5])->values(),
                'tgl_buka' => \Carbon\Carbon::create(2026, 10, 1), 'tgl_tutup' => \Carbon\Carbon::create(2026, 10, 12),
                'tgl_jemput' => \Carbon\Carbon::create(2026, 10, 16), 'berat_min' => 1, 'berat_max' => 10,
                'liter_min' => 1, 'liter_max' => 10,
                'petugas' => (object) ['nama_lengkap' => 'Dika'], 'status' => 'Dibuka'],
            (object) ['id_periode' => 3, 'desa' => $pace,
                'tgl_buka' => \Carbon\Carbon::create(2026, 10, 15), 'tgl_tutup' => \Carbon\Carbon::create(2026, 11, 5),
                'tgl_jemput' => \Carbon\Carbon::create(2026, 11, 18), 'berat_min' => 1, 'berat_max' => 10,
                'liter_min' => 1, 'liter_max' => 10,
                'petugas' => null, 'status' => 'Dijadwalkan'],
        ]);
        // [id_periode => [id_desa => jumlah warga]]
        $terdaftar = [1 => [1 => 3, 2 => 1, 3 => 1], 2 => [4 => 1, 5 => 1], 3 => [6 => 0, 7 => 0]];

        $kecamatans = collect([
            (object) ['id_kecamatan' => 1, 'nama_kecamatan' => 'Nganjuk', 'desas' => $nganjuk],
            (object) ['id_kecamatan' => 2, 'nama_kecamatan' => 'Pace', 'desas' => $pace],
        ]);
        $petugasDlh = collect([
            (object) ['id_petugas' => 1, 'nama_lengkap' => 'Dika'],
            (object) ['id_petugas' => 2, 'nama_lengkap' => 'Rofik'],
        ]);
    }
@endphp

@push('styles')
<style>
    /* Khusus tab Periode (melengkapi b3.css dan b3-pendaftaran.css) */
    .b3-toolbar{display:flex;justify-content:flex-end;margin:6px 0 16px}
    .b3-table--periode{min-width:900px}
    .b3-table--periode th:nth-child(1){width:21%}
    .b3-table--periode th:nth-child(2){width:12%}
    .b3-table--periode th:nth-child(3){width:8%}
    .b3-table--periode th:nth-child(4){width:10%}
    .b3-table--periode th:nth-child(5){width:17%}
    .b3-table--periode th:nth-child(6){width:10%}
    .b3-table--periode th:nth-child(7){width:10%}
    .b3-table--periode th:nth-child(8){width:12%}
    .b3-table--periode th:nth-child(n+2),
    .b3-table--periode td:nth-child(n+2){text-align:center}
    .b3-table--periode tbody td{height:auto;padding:9px 14px;line-height:1.3}
    .b3-sub{display:block;margin-top:2px;font-size:.68rem;color:#3a3a3a}
    .b3-pill--dibuka{background:#8fdc9b;border:1px solid #2e9d45;color:#14532d}
    .b3-pill--ditutup{background:#fbeeb0;border:1px solid #b8a64a}
    .b3-pill--selesai{background:#e0e0e0;border:1px solid #888}
    .b3-pill{min-width:84px}
    .b3-filter{display:inline-flex;gap:4px;padding:4px;margin-bottom:12px;background:#f1f3f5;border-radius:999px}
    .b3-filter__btn{padding:6px 20px;font-size:.8rem;font-weight:600;color:#555;text-decoration:none;border-radius:999px;transition:background .15s,color .15s}
    .b3-filter__btn:hover{color:#14532d}
    .b3-filter__btn.is-active{background:#139a24;color:#fff;box-shadow:0 1px 3px rgba(0,0,0,.15)}
    .b3-ubah{padding:3px 12px;font-size:.72rem;cursor:pointer;background:#fff;border:1px solid #555;border-radius:6px}
</style>
@endpush

@if ($bisaKelola)
    <div class="b3-toolbar">
        <button type="button" class="b3-btn b3-btn--primer" id="b3-periode-buka">+ Buat Periode</button>
    </div>
@endif

@php
    // 1 -> "1", 10 -> "10", 2.5 -> "2,5"
    $formatKuota = fn ($v) => rtrim(rtrim(number_format((float) $v, 1, ',', ''), '0'), ',');
@endphp

<div class="b3-filter">
        <a href="{{ route('admin.b3.periode.index', array_merge(request()->except('tampil'), ['tampil' => 'berjalan'])) }}"
           class="b3-filter__btn {{ ($filter ?? 'berjalan') === 'berjalan' ? 'is-active' : '' }}">Berjalan</a>
        <a href="{{ route('admin.b3.periode.index', array_merge(request()->except('tampil'), ['tampil' => 'selesai'])) }}"
           class="b3-filter__btn {{ ($filter ?? 'berjalan') === 'selesai' ? 'is-active' : '' }}">Selesai</a>
</div>

<div class="table-container b3-tablewrap">
    <table class="b3-table b3-table--periode">
        <thead>
            <tr>
                <th>Wilayah (rute desa)</th>
                <th>Buka - tutup</th>
                <th>Tgl Jemput</th>
                <th>Kuota/orang</th>
                <th>Terdaftar</th>
                <th>Petugas DLH</th>
                <th>Status</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($periodes as $p)
                @php
                    $perDesa = $terdaftar[$p->id_periode] ?? [];
                    $wilayah = $p->desa->pluck('kecamatan.nama_kecamatan')->filter()->unique()
                        ->map(fn ($k) => 'Kec. ' . $k)->join(', ');
                    $format = fn ($tgl) => $tgl->locale('id')->translatedFormat('j M');
                @endphp
                <tr>
                    <td>
                        {{ $wilayah ?: '-' }}
                        <span class="b3-sub">{{ $p->desa->pluck('nama_desa')->join(', ') }}</span>
                    </td>
                    <td>{{ $format($p->tgl_buka) }} - {{ $format($p->tgl_tutup) }}</td>
                    <td>{{ $format($p->tgl_jemput) }}</td>
                    <td>
                        {{ $formatKuota($p->berat_min) }} - {{ $formatKuota($p->berat_max) }} kg
                        <span class="b3-sub">{{ $formatKuota($p->liter_min) }} - {{ $formatKuota($p->liter_max) }} liter</span>
                    </td>
                    <td>
                        {{ array_sum($perDesa) }} warga
                        <span class="b3-sub">
                            {{ $p->desa->map(fn ($d) => $d->nama_desa . ' ' . ($perDesa[$d->id_desa] ?? 0))->join(', ') }}
                        </span>
                    </td>
                    <td>
                        @if ($p->petugas)
                            {{ $p->petugas->nama_lengkap }}
                        @elseif ($bisaKelola)
                            <button type="button" class="b3-tugaskan"
                                data-action="{{ $rute('admin.b3.periode.tugaskan', $p->id_periode) }}"
                                data-nama="{{ $wilayah }}">Tugaskan</button>
                        @else
                            -
                        @endif
                    </td>
                    <td><span class="b3-pill b3-pill--{{ strtolower($p->status) }}">{{ $p->status }}</span></td>
                    <td>
                        @if ($bisaKelola && in_array($p->status, ['Dijadwalkan', 'Dibuka'], true))
                            <button type="button" class="b3-ubah"
                                data-action="{{ $rute('admin.b3.periode.update', $p->id_periode) }}"
                                data-nama="{{ $wilayah }}"
                                data-buka="{{ $p->tgl_buka->toDateString() }}"
                                data-tutup="{{ $p->tgl_tutup->toDateString() }}"
                                data-jemput="{{ $p->tgl_jemput->toDateString() }}"
                                data-mulai="{{ $p->tgl_buka->lte(today()) ? '1' : '0' }}">Ubah tanggal</button>
                        @else
                            -
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="b3-kosong">
                        Belum ada periode @if (request('q')) yang cocok dengan pencarian @endif.
                        @if ($bisaKelola) Klik "Buat Periode" untuk memulai. @endif
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="b3-info">
    Status periode dihitung otomatis dari tanggal: <strong>Dijadwalkan</strong> (belum buka) &rarr;
    <strong>Dibuka</strong> &rarr; <strong>Ditutup</strong> (pendaftaran tutup, penugasan &amp; penjemputan)
    &rarr; <strong>Selesai</strong> (petugas menyelesaikan rute).
</div>

@if ($bisaKelola)
    @include('admin.b3.modals.buat-periode')
    @include('admin.b3.modals.ubah-periode')
    @include('admin.b3.modals.tugaskan-petugas')

    @push('scripts')
        <script src="{{ asset('js/b3-pendaftaran.js?v=' . time()) }}"></script>
    @endpush
@endif