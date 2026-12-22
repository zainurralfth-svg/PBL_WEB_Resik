{{--
    B3: Penjemputan Berperiode - KERANGKA BERSAMA semua tab.
    Isi tiap tab ada di tabs/{periode,pendaftaran}.blade.php
    Variabel $tab dikirim oleh controller: periode | pendaftaran
--}}
@extends('layouts.admin')

@section('title', 'B3 - Penjemputan')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/jenis-sampah.css?v=' . time()) }}">
    <link rel="stylesheet" href="{{ asset('css/b3.css?v=' . time()) }}">
    <link rel="stylesheet" href="{{ asset('css/b3-pendaftaran.css?v=' . time()) }}">
@endpush

@section('content')
    @php
        $tab = $tab ?? 'pendaftaran';
        $href = fn (string $name) => \Illuminate\Support\Facades\Route::has($name) ? route($name) : '#';

        $adminB3 = auth()->guard('admin')->user();
        $adalahSubDesa = $adminB3 && method_exists($adminB3, 'isSubAdminDesa') && $adminB3->isSubAdminDesa();
        $desaB3 = ($adalahSubDesa && $adminB3->id_desa) ? $adminB3->id_desa : null;
        $jumlahBaru = \App\Models\B3Pendaftaran::jumlahBaru($desaB3);

        $daftarTab = [
            'periode'     => ['Periode',     'admin.b3.periode.index'],
            'pendaftaran' => ['Pendaftaran', 'admin.b3.pendaftaran.index'],
        ];

        // Sub admin desa hanya melihat tab Pendaftaran
        if ($adalahSubDesa) {
            $daftarTab = array_intersect_key($daftarTab, array_flip(['pendaftaran']));
            $tab = 'pendaftaran';
        }

        // Jaga-jaga: nama tab yang tidak dikenal kembali ke Pendaftaran
        if (! array_key_exists($tab, ['periode' => 1, 'pendaftaran' => 1])) {
            $tab = 'pendaftaran';
        }
    @endphp

    <div class="page-container">
        <div class="search-top">
            <form class="search-box" method="GET" action="{{ url()->current() }}" role="search">
                <i class="fas fa-search search-icon"></i>
                <input type="search" name="q" value="{{ request('q') }}" class="search-input"
                    placeholder="Cari data berdasarkan nama atau lokasi" aria-label="Cari data">
            </form>
        </div>

        <div class="content-header">
            <h2 class="page-title">{{ $tab === 'periode' ? 'Periode Penjemputan B3' : 'Pendaftaran B3' }}</h2>
        </div>
        <div class="green-divider"></div>

        @if ($errors->any())
            <div class="b3-alert b3-alert--err" role="alert">{{ $errors->first() }}</div>
        @endif

        @include('admin.b3.tabs.' . $tab)
    </div>
@endsection

@push('scripts')
    @include('admin.b3.partials.success-modal')
@endpush