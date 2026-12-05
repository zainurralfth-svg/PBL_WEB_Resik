{{--
    Halaman DATA PENJEMPUTAN B3 (halaman sendiri, tidak lagi digabung dengan Periode).
    Dipanggil dari B3PendaftaranController@index.
    Variabel: $pendaftarans, $desas, $petugasDlh, $periodes, $petugasPeriode, $tabelBelumAda
--}}
@extends('layouts.admin')

@section('title', 'Data Penjemputan B3')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/b3.css?v=' . time()) }}">
    <link rel="stylesheet" href="{{ asset('css/b3-pendaftaran.css?v=' . time()) }}">
@endpush

@section('content')
    @php
        $periodes = $periodes ?? collect();
        $petugasPeriode = $petugasPeriode ?? null;
        $ruteTugaskanSemua = \Illuminate\Support\Facades\Route::has('admin.bank-sampah.b3.pendaftaran.tugaskan-semua')
            ? route('admin.bank-sampah.b3.pendaftaran.tugaskan-semua') : '';
    @endphp

    {{-- Kolom pencarian --}}
    <div class="b3-top">
        <form class="b3-search" method="GET" action="{{ route('admin.b3.penjemputan.index') }}" role="search">
            @if (request('periode_id')) <input type="hidden" name="periode_id" value="{{ request('periode_id') }}"> @endif
            @if (request('desa_id')) <input type="hidden" name="desa_id" value="{{ request('desa_id') }}"> @endif
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Cari data berdasarkan nama atau desa" aria-label="Cari data">
            <button type="submit" aria-label="Cari"><img src="{{ asset('assets/icons/search.png') }}" alt=""></button>
        </form>
    </div>

    <div class="b3-card">
        <h1 class="b3-title">Data Penjemputan B3</h1>

        @if (session('success'))
            <div class="b3-alert b3-alert--ok" role="status">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="b3-alert b3-alert--err" role="alert">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="b3-alert b3-alert--err" role="alert">{{ $errors->first() }}</div>
        @endif

        @if (! empty($tabelBelumAda))
            <div class="b3-alert b3-alert--err" role="status">
                Tabel B3 belum dibuat di database, jadi daftar masih kosong.
            </div>
        @endif

        {{-- Filter periode + desa --}}
        <form method="GET" action="{{ route('admin.b3.penjemputan.index') }}" class="b3-filter b3-filter--bar">
            @if (request('q')) <input type="hidden" name="q" value="{{ request('q') }}"> @endif

            <label for="b3-periode" style="position:absolute;left:-9999px">Filter periode</label>
            <select id="b3-periode" name="periode_id" class="b3-select" onchange="this.form.submit()">
                <option value="">Semua periode</option>
                @foreach ($periodes as $p)
                    <option value="{{ $p->id_periode }}" @selected(request('periode_id') == $p->id_periode)>
                        Periode {{ $p->tgl_jemput->locale('id')->translatedFormat('j M Y') }}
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

            <button type="button" class="b3-tugaskan-semua" id="b3-tugaskan-semua"
                data-action="{{ $ruteTugaskanSemua }}">
                Tugaskan semua ke {{ $petugasPeriode->nama_lengkap ?? 'petugas periode' }}
            </button>
        </form>
        @if ($ruteTugaskanSemua)
            <form method="POST" action="{{ $ruteTugaskanSemua }}" id="b3-tugaskan-semua-form" style="display:none">
                @csrf
                <input type="hidden" name="periode_id" value="{{ request('periode_id') }}">
                <input type="hidden" name="desa_id" value="{{ request('desa_id') }}">
            </form>
        @endif

        {{-- Tabel --}}
        <div class="b3-tablewrap">
            <table class="b3-table">
                <thead>
                    <tr>
                        <th>Nama</th>
                        <th>Gambar</th>
                        <th>Desa</th>
                        <th>B3 Didaftarkan</th>
                        <th>Est. berat</th>
                        <th>Jumlah Aktual</th>
                        <th>Status</th>
                        <th>Petugas DLH</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($pendaftarans as $row)
                        <tr>
                            <td>{{ $row->nama_pendaftar }}</td>
                            <td>
                                @if ($row->foto_bukti)
                                    @php $urlFoto = \App\Http\Controllers\Controller::uploadUrl($row->foto_bukti); @endphp
                                    <a href="{{ $urlFoto }}" target="_blank" rel="noopener">
                                        <img src="{{ $urlFoto }}" alt="Foto bukti"
                                             style="width:56px;height:56px;object-fit:cover;border-radius:8px;display:block">
                                    </a>
                                @else
                                    <span style="font-size:12px;color:#999">Tidak ada foto</span>
                                @endif
                            </td>
                            <td>{{ $row->desa->nama_desa ?? '-' }}</td>
                            <td>{{ $row->items_text ?: '-' }}</td>
                            <td>{{ $row->est_berat_label }}</td>
                            <td>{{ $row->items_dibawa_petugas_text }}</td>
                            <td><span class="b3-pill b3-pill--{{ $row->status }}">{{ $row->status_label }}</span></td>
                            <td>
                                @if ($row->status === 'terdaftar')
                                    <button type="button" class="b3-tugaskan"
                                        data-action="{{ route('admin.b3.pendaftaran.tugaskan', $row->id) }}"
                                        data-nama="{{ $row->nama_pendaftar }}"
                                        data-info="Desa {{ $row->desa->nama_desa ?? '-' }}"
                                        data-petugas="{{ $petugasPeriode->id_petugas ?? '' }}">Tugaskan</button>
                                @else
                                    {{ $row->petugas->nama_lengkap ?? '-' }}
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="b3-kosong">
                                Belum ada data penjemputan B3 @if (request('desa_id') || request('periode_id') || request('q')) dengan filter ini @endif.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($pendaftarans->hasPages())
            <div class="b3-pager">{{ $pendaftarans->links('vendor.pagination.b3') }}</div>
        @endif
    </div>

    @include('admin.B3.Modals.Tugaskan-Petugas')
@endsection

@push('scripts')
    <script src="{{ asset('js/b3-pendaftaran.js?v=' . time()) }}"></script>
@endpush