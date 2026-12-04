@extends('layouts.admin')

@section('title', (isset($jenis) && $jenis ? 'Edit' : 'Tambah') . ' Jenis B3 - RESIK')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/jenis-sampah.css?v=' . time()) }}">
    <link rel="stylesheet" href="{{ asset('css/b3-jenis.css?v=' . time()) }}">
@endpush

@section('content')
    @php
        $href = fn (string $nama, $param = []) => \Illuminate\Support\Facades\Route::has($nama) ? route($nama, $param) : '#';
        $edit = isset($jenis) && $jenis;

        $opsiSatuan = [
            'Kg'  => ['label' => 'Kg (Kilogram)', 'isian' => 'Warga mengisi perkiraan berat (kg)'],
            'Lt'  => ['label' => 'Lt (Liter)',    'isian' => 'Warga mengisi perkiraan volume (liter)'],
            'Pcs' => ['label' => 'Pcs (Buah)',    'isian' => 'Tanpa perkiraan, jumlah dicatat petugas'],
        ];

        // Samakan huruf besar/kecil dengan data lama (misal "kg" jadi "Kg"); satuan lain tetap ditampilkan
        $satuanAktif = (string) old('satuan', $jenis->satuan ?? '');
        foreach (array_keys($opsiSatuan) as $kunci) {
            if (strcasecmp($kunci, $satuanAktif) === 0) { $satuanAktif = $kunci; }
        }
        if ($satuanAktif !== '' && ! isset($opsiSatuan[$satuanAktif])) {
            $opsiSatuan[$satuanAktif] = ['label' => $satuanAktif, 'isian' => 'Tanpa perkiraan, jumlah dicatat petugas'];
        }

        $aktifSekarang = (int) old('aktif', $edit ? (int) $jenis->aktif : 1);
        $gambarUrl = ($edit && $jenis->gambar)
            ? asset('uploads/' . ltrim(preg_replace('#^(storage|uploads)/#', '', $jenis->gambar), '/'))
            : '';
    @endphp

    <div class="form-container">
        <div class="form-header">
            <h2><i class="fas fa-{{ $edit ? 'edit' : 'plus' }}"></i> {{ $edit ? 'Edit' : 'Tambah' }} Jenis B3</h2>
        </div>

        <form action="{{ $edit ? $href('admin.b3.jenis.update', $jenis->id_jenis_sampah) : $href('admin.b3.jenis.store') }}"
            method="POST" enctype="multipart/form-data">
            @csrf
            @if ($edit)
                @method('PUT')
            @endif

            @if ($errors->any())
                <div class="b3j-alert b3j-alert--err" role="alert" style="margin:0 0 14px">
                    @foreach ($errors->all() as $e)
                        <div>{{ $e }}</div>
                    @endforeach
                </div>
            @endif

            {{-- Foto --}}
            <div class="form-group full-width">
                <label>Foto Jenis B3 <small style="font-weight:400;color:#888">(opsional)</small></label>
                <div class="image-upload" id="b3jUpload" style="cursor:pointer; position:relative;">
                    <i class="fas fa-cloud-upload-alt"></i>
                    <p id="b3jUploadTeks">{{ $gambarUrl ? 'Klik untuk ganti foto' : 'Klik untuk upload foto' }}</p>
                    <small>Format: JPG, PNG. Max: 10MB</small>

                    <div class="b3j-foto {{ $gambarUrl ? 'is-on' : '' }}" id="b3jFoto">
                        <div class="b3j-foto__wrap">
                            <img id="b3jFotoImg" src="{{ $gambarUrl }}" alt="Foto jenis B3"
                                onerror="this.style.display='none';document.getElementById('b3jFotoGagal').style.display='block'">
                            <button type="button" class="b3j-foto__hapus" id="b3jFotoHapus" title="Hapus foto">&times;</button>
                        </div>
                        <div class="b3j-foto__gagal" id="b3jFotoGagal">Foto lama tidak dapat dimuat. Upload foto baru untuk menggantinya.</div>
                    </div>

                    <input type="file" id="b3jFile" name="gambar" accept="image/*" style="display:none;">
                    <input type="hidden" id="b3jHapusFoto" name="remove_current_image" value="0">
                </div>
                @error('gambar') <span class="invalid-feedback">{{ $message }}</span> @enderror
            </div>

            {{-- Nama --}}
            <div class="form-group full-width">
                <label>Nama Jenis B3 <span class="required">*</span></label>
                <input type="text" name="jenis" value="{{ old('jenis', $jenis->jenis ?? '') }}"
                    placeholder="Contoh: Baterai, Lampu, Oli Bekas" maxlength="100" required>
                @error('jenis') <span class="invalid-feedback">{{ $message }}</span> @enderror
            </div>

            {{-- Satuan --}}
            <div class="form-group full-width">
                <label>Satuan <span class="required">*</span></label>
                <div class="b3j-satuan" role="radiogroup" aria-label="Satuan">
                    @foreach ($opsiSatuan as $nilai => $o)
                        <label class="b3j-satuan__item">
                            <input type="radio" name="satuan" value="{{ $nilai }}" data-isian="{{ $o['isian'] }}"
                                {{ $satuanAktif === $nilai ? 'checked' : '' }} required>
                            <span class="b3j-satuan__box">
                                <strong>{{ $o['label'] }}</strong>
                                <small>{{ $o['isian'] }}</small>
                            </span>
                        </label>
                    @endforeach
                </div>
                <div class="b3j-hasil" id="b3jHasil">
                    <i class="fas fa-mobile-alt"></i>
                    <span id="b3jHasilTeks">Pilih satuan untuk melihat isian yang muncul di aplikasi warga.</span>
                </div>
                @error('satuan') <span class="invalid-feedback">{{ $message }}</span> @enderror
            </div>

            {{-- Status --}}
            <div class="form-group full-width">
                <label>Status</label>
                <select name="aktif">
                    <option value="1" {{ $aktifSekarang === 1 ? 'selected' : '' }}>Aktif (muncul di form warga)</option>
                    <option value="0" {{ $aktifSekarang === 0 ? 'selected' : '' }}>Nonaktif (disembunyikan dari warga)</option>
                </select>
            </div>

            <div class="form-actions">
                <a href="{{ $href('admin.b3.jenis.index') }}" class="btn btn-cancel">Batal</a>
                <button type="submit" class="btn btn-submit">
                    <i class="fas fa-{{ $edit ? 'edit' : 'save' }}"></i> {{ $edit ? 'Update' : 'Simpan' }}
                </button>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            // ---- Pratinjau isian warga berdasarkan satuan ----
            var hasilTeks = document.getElementById('b3jHasilTeks');
            function tampilkanIsian() {
                var dipilih = document.querySelector('input[name="satuan"]:checked');
                if (dipilih) hasilTeks.textContent = dipilih.dataset.isian;
            }
            document.querySelectorAll('input[name="satuan"]').forEach(function (r) {
                r.addEventListener('change', tampilkanIsian);
            });
            tampilkanIsian();

            // ---- Upload foto: klik area, pratinjau, hapus ----
            var area = document.getElementById('b3jUpload');
            var file = document.getElementById('b3jFile');
            var box = document.getElementById('b3jFoto');
            var img = document.getElementById('b3jFotoImg');
            var gagal = document.getElementById('b3jFotoGagal');
            var hapus = document.getElementById('b3jFotoHapus');
            var flag = document.getElementById('b3jHapusFoto');
            var teks = document.getElementById('b3jUploadTeks');

            area.addEventListener('click', function (e) {
                if (e.target === hapus) return;
                file.click();
            });

            file.addEventListener('change', function () {
                if (!this.files || !this.files[0]) return;
                var fr = new FileReader();
                fr.onload = function (e) {
                    img.onerror = null;              // foto baru tidak boleh ikut tersembunyi
                    img.style.display = '';
                    gagal.style.display = 'none';
                    img.src = e.target.result;
                    box.classList.add('is-on');
                    flag.value = '0';
                    teks.textContent = 'Klik untuk ganti foto';
                };
                fr.readAsDataURL(this.files[0]);
            });

            hapus.addEventListener('click', function (e) {
                e.stopPropagation();
                file.value = '';
                img.removeAttribute('src');
                box.classList.remove('is-on');
                flag.value = '1';                    // minta server menghapus foto lama
                teks.textContent = 'Klik untuk upload foto';
            });
        })();
    </script>
@endpush