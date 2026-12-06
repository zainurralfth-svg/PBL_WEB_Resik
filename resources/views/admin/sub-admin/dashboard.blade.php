@extends('layouts.admin')

@section('title', 'Dashboard Bank Sampah')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin-dashboard.css') }}">
@endpush

@section('content')
    <div class="dashboard-container">

        <!-- Header -->
        <div class="dashboard-header">
            <div>
                <h1 class="page-title">Dashboard Bank Sampah</h1>
                <p class="page-subtitle">
                    {{ $adminUser->desa->nama_desa ?? '-' }},
                    {{ $adminUser->kecamatan->nama_kecamatan ?? '-' }}
                </p>
            </div>

            {{-- PROFIL SUB ADMIN DENGAN NAMA & WILAYAH KERJA --}}
            <div class="admin-profile">
                <div class="admin-avatar">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                    </svg>
                </div>
                <div class="admin-info">
                    <span class="admin-name">{{ $adminUser->nama ?? 'Sub Admin' }}</span>
                    <span class="admin-role">
                        {{ $adminUser->desa->nama_desa ?? '-' }},
                        {{ $adminUser->kecamatan->nama_kecamatan ?? '-' }}
                    </span>
                </div>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="stats-grid">
            <!-- Total Setor -->
            <div class="stat-card card-setor">
                <div class="stat-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12" />
                    </svg>
                </div>
                <div class="stat-content">
                    <span class="stat-label">Total Setor</span>
                    <span class="stat-value">{{ number_format($totalSetor) }}</span>
                </div>
            </div>

            <!-- Total Jenis Sampah -->
            <div class="stat-card card-artikel">
                <div class="stat-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z" />
                    </svg>
                </div>
                <div class="stat-content">
                    <span class="stat-label">Jenis Sampah</span>
                    <span class="stat-value">{{ number_format($totalJenisSampah) }}</span>
                </div>
            </div>
        </div>

        <!-- Chart -->
        <div class="chart-card">
            <div class="card-header">
                <h3>📊 Grafik Setor Sampah</h3>
                <div class="chart-filters">
                    <form method="GET" class="filter-form-inline" style="display: flex; gap: 8px; align-items: center;">
                        <select name="tahun" class="filter-select-small" onchange="this.form.submit()">
                            @foreach ($tahunOptions as $thn)
                                <option value="{{ $thn }}" {{ $thn == $selectedTahun ? 'selected' : '' }}>
                                    {{ $thn }}</option>
                            @endforeach
                        </select>
                        <select name="bulan" class="filter-select-small" onchange="this.form.submit()">
                            @foreach ($bulanList as $num => $nama)
                                <option value="{{ $num }}" {{ $num == $selectedBulan ? 'selected' : '' }}>
                                    {{ $nama }}</option>
                            @endforeach
                        </select>
                    </form>
                    <span class="card-period">{{ $bulanList[$selectedBulan] }} {{ $selectedTahun }}</span>
                </div>
            </div>
            <div class="chart-wrapper">
                <div class="chart-container">
                    <canvas id="setorChart"></canvas>
                </div>
            </div>
        </div>

    </div>

    {{-- Chart.js CDN --}}
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <script>
        const ctx = document.getElementById('setorChart').getContext('2d');
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: @json($chartLabels),
                datasets: [{
                    label: 'Jumlah Setor',
                    data: @json($chartData),
                    borderColor: '#22c55e',
                    backgroundColor: 'rgba(34, 197, 94, 0.1)',
                    borderWidth: 3,
                    fill: true,
                    tension: 0.4,
                    pointBackgroundColor: '#fff',
                    pointBorderColor: '#22c55e',
                    pointBorderWidth: 2,
                    pointRadius: 5
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        enabled: true,
                        mode: 'index',
                        intersect: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        suggestedMax: Math.max(...@json($chartData), 10),
                        ticks: {
                            precision: 0,
                            callback: function(value) {
                                return value;
                            }
                        },
                        grid: {
                            color: 'rgba(0,0,0,0.05)'
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        },
                        ticks: {
                            font: {
                                size: 11
                            }
                        }
                    }
                },
                interaction: {
                    mode: 'index',
                    intersect: false
                }
            }
        });
    </script>
@endsection