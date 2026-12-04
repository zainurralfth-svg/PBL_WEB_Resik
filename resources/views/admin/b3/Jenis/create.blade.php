@extends('layouts.admin')

@section('title', 'Tambah Jenis B3 - RESIK')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/jenis-sampah.css?v=' . time()) }}">
@endpush

@section('content')
    <div class="form-container">
        <div class="form-header">
            <h2><i class="fas fa-plus"></i> Tambah Jenis B3</h2>
        </div>

        <form action="{{ route('admin.b3.jenis.store') }}" method="POST" enctype="multipart/form-data">
            @csrf

            <div class="form-group full-width">
                <label>Upload Foto Jenis B3</label>
                <div class="image-upload" onclick="document.getElementById('gambar').click()" style="cursor: pointer;">
                    <i class="fas fa-cloud-upload-alt"></i>
                    <p id="upload-text">Klik untuk upload foto</p>
                    <small>Format: JPG, PNG. Max: 10MB</small>
                    <div class="image-preview" id="imagePreview"></div>
                </div>
                <input type="file" id="gambar" name="gambar" accept="image/*" style="display: none;">
                @error('gambar')
                    <span class="invalid-feedback">{{ $message }}</span>
                @enderror
            </div>

            <div class="form-group full-width">
                <label>Jenis B3 <span class="required">*</span></label>
                <input type="text" name="jenis" value="{{ old('jenis') }}"
                    placeholder="Contoh: Baterai, Lampu, Aerosol" required>
                @error('jenis')
                    <span class="invalid-feedback">{{ $message }}</span>
                @enderror
            </div>

            <div class="form-group full-width">
                <label>Satuan <span class="required">*</span></label>
                <select name="satuan" required>
                    <option value="">Pilih Satuan</option>
                    @foreach (['Kg' => 'Kg (warga isi perkiraan berat)', 'Lt' => 'Lt (warga isi perkiraan volume)', 'Pcs' => 'Pcs (tanpa perkiraan)', 'Pack' => 'Pack (tanpa perkiraan)', 'Lusin' => 'Lusin (tanpa perkiraan)'] as $val => $label)
                        <option value="{{ $val }}" {{ old('satuan') == $val ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
                @error('satuan')
                    <span class="invalid-feedback">{{ $message }}</span>
                @enderror
                <small style="color:#6b7280">Jenis B3 tidak memakai harga dan saldo.</small>
            </div>

            <div class="form-actions">
                <a href="{{ route('admin.b3.jenis.index') }}" class="btn btn-cancel">Batal</a>
                <button type="submit" class="btn btn-submit"><i class="fas fa-plus"></i> Tambah</button>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
    <script>
        document.getElementById('gambar').addEventListener('change', function () {
            const preview = document.getElementById('imagePreview');
            if (this.files && this.files[0]) {
                const reader = new FileReader();
                reader.onload = function (e) {
                    preview.innerHTML = '<img src="' + e.target.result +
                        '" alt="Preview" style="max-width:100%;height:auto;border-radius:8px;">';
                    preview.style.display = 'block';
                    document.getElementById('upload-text').textContent = 'Klik untuk ganti foto';
                };
                reader.readAsDataURL(this.files[0]);
            }
        });
    </script>
@endpush