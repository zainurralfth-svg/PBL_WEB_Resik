@php
    // Get current user info
    $admin = auth()->guard('admin')->user();
    $userInitial = $admin ? strtoupper(substr($admin->email ?? 'A', 0, 1)) : 'A';
    $isSubAdmin = $admin && method_exists($admin, 'isSubAdminDesa') && $admin->isSubAdminDesa();

    // Get notification counts (hanya 3 menu yang butuh badge)
    $laporanCount = \App\Models\Laporan::where('status', 'diproses')->count() ?? 0;
    $penarikanCount = ($isSubAdmin ?? false) ? 0 : (\App\Models\Penarikan::where('status', 'diproses')->count() ?? 0);
    $penjemputanCount = \App\Models\Penjemputan::where('status', 'diproses')->count() ?? 0;
@endphp

<nav class="mobile-navbar">
    <div class="mobile-navbar-brand">
        <img src="{{ asset('assets/logo-dlh.png') }}" alt="Logo" class="mobile-logo">
        <div class="mobile-brand-text">
            <span class="mobile-brand-title">DLH Nganjuk</span>
        </div>
    </div>

    {{-- Hamburger Button --}}
    <button class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Toggle Menu">
        <i class="fas fa-bars"></i>
    </button>

    {{-- Dropdown Menu --}}
    <div class="mobile-menu-dropdown" id="mobileMenuDropdown">
        {{-- User Info Header --}}
        <div class="mobile-menu-header">
            <div class="mobile-menu-user">
                <div class="mobile-menu-avatar">{{ $userInitial }}</div>
                <div class="mobile-menu-user-info">
                    <h4>{{ $isSubAdmin ? 'Sub Admin Desa' : 'Admin' }}</h4>
                    <p>{{ $admin->email ?? 'admin@resik.com' }}</p>
                    @if($isSubAdmin && $admin->desa)
                        <small style="color: #4ade80;">📍 {{ $admin->desa->nama_desa }}</small>
                    @endif
                </div>
            </div>
        </div>

        {{-- Menu Items --}}
        <ul class="mobile-menu-list">
            
            {{-- ✅ BERANDA - UNTUK SEMUA ROLE --}}
            <li class="mobile-menu-item">
                <a href="{{ $isSubAdmin ? route('admin.sub-admin.dashboard') : route('admin.dashboard') }}"
                    class="mobile-menu-link {{ request()->routeIs('admin.dashboard') || request()->routeIs('admin.sub-admin.dashboard') ? 'active' : '' }}">
                    <i class="fas fa-home"></i>
                    <span>{{ $isSubAdmin ? 'Dashboard Bank Sampah' : 'Beranda' }}</span>
                </a>
            </li>

            {{-- ✅ MENU HANYA UNTUK SUPER ADMIN --}}
            @if(!$isSubAdmin)
                {{-- ✅ Laporan Sampah Ilegal (dengan badge) --}}
                <li class="mobile-menu-item" data-menu="laporan">
                    <a href="{{ route('admin.laporan.index') }}"
                        class="mobile-menu-link {{ request()->routeIs('admin.laporan.*') ? 'active' : '' }}">
                        <i class="fas fa-exclamation-triangle"></i>
                        <span>Laporan Sampah Ilegal</span>
                        @if (isset($laporanCount) && $laporanCount > 0)
                            <span class="mobile-menu-badge">{{ $laporanCount }}</span>
                        @endif
                    </a>
                </li>
            @endif

            {{-- ✅ BANK SAMPAH - UNTUK SEMUA ROLE --}}
            <li class="mobile-menu-item">
                <a href="javascript:void(0)" class="mobile-menu-link" data-submenu="bank-sampah">
                    <i class="fas fa-recycle"></i>
                    <span>Bank Sampah</span>
                    <i class="fas fa-chevron-right mobile-submenu-toggle"></i>
                </a>
                <ul class="mobile-submenu">
                    {{-- Data Setor (tanpa badge) --}}
                    <li class="mobile-menu-item">
                        <a href="{{ route('admin.bank-sampah.setor.index') }}" class="mobile-menu-link">
                            <i class="fas fa-upload"></i>
                            <span>Data Setor</span>
                        </a>
                    </li>

                    {{-- ✅ Data Penarikan (dengan badge) --}}
                @if(!$isSubAdmin)
                    <li class="mobile-menu-item" data-menu="penarikan">
                        <a href="{{ route('admin.bank-sampah.penarikan.index') }}" class="mobile-menu-link">
                            <i class="fas fa-money-bill-wave"></i>
                            <span>Data Penarikan</span>
                            @if (isset($penarikanCount) && $penarikanCount > 0)
                                <span class="mobile-menu-badge">{{ $penarikanCount }}</span>
                            @endif
                        </a>
                    </li>

                    {{-- Jenis & Harga Sampah (tanpa badge) --}}
                    <li class="mobile-menu-item">
                        <a href="{{ route('admin.bank-sampah.jenis-sampah.index') }}" class="mobile-menu-link">
                            <i class="fas fa-tags"></i>
                            <span>Jenis & Harga Sampah</span>
                        </a>
                    </li>
                @endif

                    {{-- ✅ Penjemputan (dengan badge) --}}
                    <li class="mobile-menu-item" data-menu="penjemputan">
                        <a href="{{ route('admin.bank-sampah.penjemputan.index') }}" class="mobile-menu-link">
                            <i class="fas fa-truck"></i>
                            <span>Penjemputan</span>
                            @if (isset($penjemputanCount) && $penjemputanCount > 0)
                                <span class="mobile-menu-badge">{{ $penjemputanCount }}</span>
                            @endif
                        </a>
                    </li>
                </ul>
            </li>

            {{-- B3: khusus super admin (sama seperti sidebar desktop) --}}
            @if(!$isSubAdmin)
                <li class="mobile-menu-item">
                    <a href="javascript:void(0)" class="mobile-menu-link" data-submenu="b3">
                        <i class="fas fa-biohazard"></i>
                        <span>B3</span>
                        <i class="fas fa-chevron-right mobile-submenu-toggle {{ request()->routeIs('admin.b3.*') ? 'rotate' : '' }}"></i>
                    </a>
                    <ul class="mobile-submenu {{ request()->routeIs('admin.b3.*') ? 'show' : '' }}">
                        <li class="mobile-menu-item">
                            <a href="{{ route('admin.b3.periode.index') }}" class="mobile-menu-link">
                                <i class="fas fa-calendar-alt"></i>
                                <span>Periode</span>
                            </a>
                        </li>
                        <li class="mobile-menu-item">
                            <a href="{{ route('admin.b3.pendaftaran.index') }}" class="mobile-menu-link">
                                <i class="fas fa-clipboard-list"></i>
                                <span>Pendaftaran</span>
                            </a>
                        </li>
                        <li class="mobile-menu-item">
                            <a href="{{ route('admin.b3.penjemputan.index') }}" class="mobile-menu-link">
                                <i class="fas fa-truck"></i>
                                <span>Data Penjemputan</span>
                            </a>
                        </li>
                        <li class="mobile-menu-item">
                            <a href="{{ route('admin.b3.jenis.index') }}" class="mobile-menu-link">
                                <i class="fas fa-flask"></i>
                                <span>Jenis B3</span>
                            </a>
                        </li>
                    </ul>
                </li>
            @endif

            {{-- ✅ MENU HANYA UNTUK SUPER ADMIN --}}
            @if(!$isSubAdmin)
                {{-- Artikel Edukasi --}}
                <li class="mobile-menu-item">
                    <a href="{{ route('admin.artikel.index') }}"
                        class="mobile-menu-link {{ request()->routeIs('admin.artikel.*') ? 'active' : '' }}">
                        <i class="fas fa-newspaper"></i>
                        <span>Artikel Edukasi</span>
                    </a>
                </li>

                {{-- Informasi TPS --}}
                <li class="mobile-menu-item">
                    <a href="{{ route('admin.tps.index') }}"
                        class="mobile-menu-link {{ request()->routeIs('admin.tps.*') ? 'active' : '' }}">
                        <i class="fas fa-map-marker-alt"></i>
                        <span>Informasi TPS</span>
                    </a>
                </li>

                {{-- Data Pengguna --}}
                <li class="mobile-menu-item">
                    <a href="{{ route('admin.data-pengguna.index') }}"
                        class="mobile-menu-link {{ request()->routeIs('admin.data-pengguna.*') ? 'active' : '' }}">
                        <i class="fas fa-users"></i>
                        <span>Data Pengguna</span>
                    </a>
                </li>

                {{-- Kelola Akun (with Submenu) --}}
                <li class="mobile-menu-item">
                    <a href="javascript:void(0)" class="mobile-menu-link" data-submenu="kelola-akun">
                        <i class="fas fa-user-cog"></i>
                        <span>Kelola Akun</span>
                        <i class="fas fa-chevron-right mobile-submenu-toggle"></i>
                    </a>
                    <ul class="mobile-submenu">
                        {{-- Super Admin & Petugas --}}
                        <li class="mobile-menu-item">
                            <a href="{{ route('admin.akun.index') }}" class="mobile-menu-link">
                                <i class="fas fa-user-shield"></i>
                                <span>Super Admin & Petugas</span>
                            </a>
                        </li>

                        {{-- ✅ Sub Admin Desa - Link aktif (bukan coming soon) --}}
                        <li class="mobile-menu-item">
                            <a href="{{ route('admin.sub-admin.index') }}" class="mobile-menu-link">
                                <i class="fas fa-users-cog"></i>
                                <span>Sub Admin Desa</span>
                            </a>
                        </li>
                    </ul>
                </li>
            @endif

            {{-- Logout - Untuk semua role --}}
            <li class="mobile-menu-item mobile-menu-logout">
                <a href="{{ route('admin.logout') }}" class="mobile-menu-link"
                    onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                    <i class="fas fa-sign-out-alt"></i>
                    <span>Keluar</span>
                </a>
            </li>
        </ul>
    </div>
</nav>

{{-- Logout Form --}}
<form id="logout-form" action="{{ route('admin.logout') }}" method="POST" style="display: none;">
    @csrf
</form>