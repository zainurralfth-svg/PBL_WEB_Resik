@extends('layouts.admin')

@section('title', 'B3 - Jenis B3')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/jenis-sampah.css?v=' . time()) }}">
    <link rel="stylesheet" href="{{ asset('css/b3-jenis.css?v=' . time()) }}">
@endpush

@section('content')
    @php
        // Aman dipakai walau rute simpan/ubah/hapus belum dibuat: jatuh ke '#'
        $href = fn (string $nama, $param = []) => \Illuminate\Support\Facades\Route::has($nama) ? route($nama, $param) : '#';
        $urlGambar = fn ($g) => asset('uploads/' . ltrim(preg_replace('#^(storage|uploads)/#', '', (string) $g), '/'));
        $ukur = function ($satuan): string {
            $s = mb_strtolower(trim((string) $satuan));
            if (in_array($s, ['kg', 'kilogram', 'kilo'], true)) return 'kg';
            if (in_array($s, ['lt', 'l', 'liter', 'litre'], true)) return 'lt';
            return 'lain';
        };
        $teksIsian = [
            'kg'   => 'Perkiraan berat (kg)',
            'lt'   => 'Perkiraan volume (liter)',
            'lain' => 'Tanpa perkiraan',
        ];
    @endphp

    <div class="page-container">

        <div class="search-top">
            <div class="search-box">
                <i class="fas fa-search search-icon"></i>
                <input type="text" id="b3jCari" class="search-input" placeholder="Cari jenis B3...">
            </div>
        </div>

        <div class="content-header">
            <h2 class="page-title">Daftar Jenis B3</h2>
            <a href="{{ $href('admin.b3.jenis.create') }}" class="btn-add">
                <i class="fas fa-plus"></i> Tambah
            </a>
        </div>

        <div class="green-divider"></div>

        @if (session('success'))
            <div class="b3j-alert b3j-alert--ok" role="status">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="b3j-alert b3j-alert--err" role="alert">{{ session('error') }}</div>
        @endif

        <div class="b3j-info">
            <i class="fas fa-info-circle"></i>
            <div>
                <strong>Satuan menentukan isian di form warga.</strong>
                Kg: warga mengisi perkiraan berat (kg). Lt: warga mengisi perkiraan volume (liter).
                Satuan lain: tanpa perkiraan. Kalau warga memilih jenis Kg dan Lt sekaligus,
                kedua isian muncul. Jenis B3 tidak memakai harga dan saldo.
            </div>
        </div>

        <div class="table-container">
            <table id="b3jTabel">
                <thead>
                    <tr>
                        <th style="width: 6%;">No</th>
                        <th style="width: 14%;">Gambar</th>
                        <th>Jenis B3</th>
                        <th style="width: 14%;">Satuan</th>
                        <th style="width: 22%;">Isian di form warga</th>
                        <th style="width: 12%;">Status</th>
                        <th style="width: 12%; text-align: center;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($jenisB3 as $item)
                        @php $u = $ukur($item->satuan); @endphp
                        <tr data-nama="{{ mb_strtolower($item->jenis) }}">
                            <td>{{ $loop->iteration }}</td>
                            <td>
                                @if ($item->gambar)
                                    <img src="{{ $urlGambar($item->gambar) }}" alt="{{ $item->jenis }}" class="table-img"
                                        onerror="this.onerror=null;this.style.visibility='hidden'">
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>
                            <td><strong>{{ $item->jenis }}</strong></td>
                            <td><span class="b3j-badge b3j-badge--{{ $u }}">{{ $item->satuan }}</span></td>
                            <td class="b3j-isian">{{ $teksIsian[$u] }}</td>
                            <td>
                                @if ($item->aktif)
                                    <span class="b3j-badge b3j-badge--aktif">Aktif</span>
                                @else
                                    <span class="b3j-badge b3j-badge--off">Nonaktif</span>
                                @endif
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <a href="{{ $href('admin.b3.jenis.edit', $item->id_jenis_sampah) }}"
                                        class="btn-icon btn-edit" title="Edit">
                                        <img src="{{ asset('assets/icons/edit.png') }}" alt="Edit"
                                            style="width: 1.2em; height: 1.2em; object-fit: contain; vertical-align: middle;">
                                    </a>
                                    <button type="button" class="btn-icon btn-delete b3j-hapus" title="Hapus"
                                        data-nama="{{ $item->jenis }}"
                                        data-url="{{ $href('admin.b3.jenis.destroy', $item->id_jenis_sampah) }}">
                                        <img src="{{ asset('assets/icons/delete.png') }}" alt="Hapus"
                                            style="width: 1.2em; height: 1.2em; object-fit: contain; vertical-align: middle;">
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-4">
                                <div class="empty-state">
                                    <i class="fas fa-biohazard"></i>
                                    <p>Belum ada jenis B3. Klik Tambah untuk membuat yang pertama.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                    <tr id="b3jKosong" style="display:none">
                        <td colspan="7" class="text-center py-4"><p class="text-muted">Tidak ada jenis B3 yang cocok.</p></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    {{-- Konfirmasi hapus --}}
    <div id="deleteModal" class="modal-overlay">
        <div class="modal-card modal-sm">
            <div class="modal-header">
                <h3>Konfirmasi Hapus</h3>
                <button type="button" class="close-btn" id="b3jBatalX">&times;</button>
            </div>
            <div class="modal-body text-center">
                <i class="fas fa-exclamation-triangle" style="font-size: 48px; color: #f59e0b; margin-bottom: 15px;"></i>
                <p>Apakah Anda yakin ingin menghapus <strong id="deleteName"></strong>?</p>
                <p class="text-muted" style="font-size: 13px;">Jenis yang sudah dipakai pendaftaran tidak bisa dihapus, nonaktifkan saja.</p>
            </div>
            <div class="modal-footer" style="justify-content: center; gap: 10px;">
                <button type="button" class="btn-secondary" id="b3jBatal" style="background: #6c757d;">Batal</button>
                <form id="deleteForm" method="POST" action="#" style="display: inline;">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn-danger" style="background: #dc3545;">Hapus</button>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            // Pencarian di halaman (jenis B3 sedikit, tidak perlu ke server)
            var cari = document.getElementById('b3jCari');
            var baris = document.querySelectorAll('#b3jTabel tbody tr[data-nama]');
            var kosong = document.getElementById('b3jKosong');
            if (cari) {
                cari.addEventListener('input', function () {
                    var k = cari.value.trim().toLowerCase(), ada = 0;
                    baris.forEach(function (tr) {
                        var cocok = tr.dataset.nama.indexOf(k) !== -1;
                        tr.style.display = cocok ? '' : 'none';
                        if (cocok) ada++;
                    });
                    if (kosong) kosong.style.display = (baris.length && !ada) ? '' : 'none';
                });
            }

            // Modal hapus
            var modal = document.getElementById('deleteModal');
            var form = document.getElementById('deleteForm');
            var nama = document.getElementById('deleteName');
            function tutup() { modal.classList.remove('active'); }
            document.querySelectorAll('.b3j-hapus').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    nama.textContent = btn.dataset.nama;
                    form.action = btn.dataset.url;
                    modal.classList.add('active');
                });
            });
            document.getElementById('b3jBatal').addEventListener('click', tutup);
            document.getElementById('b3jBatalX').addEventListener('click', tutup);
            modal.addEventListener('click', function (e) { if (e.target === modal) tutup(); });
        })();
    </script>
@endpush