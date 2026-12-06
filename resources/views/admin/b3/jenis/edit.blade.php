@extends('layouts.admin')

@section('title', 'Edit Jenis B3 - RESIK')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/jenis-sampah.css?v=' . time()) }}">
@endpush

@section('content')
    <div class="form-container">
        <div class="form-header">
            <h2><i class="fas fa-edit"></i> Edit Jenis B3</h2>
        </div>

        <form action="{{ route('admin.b3.jenis.update', $jenisSampah->id_jenis_sampah) }}" method="POST"
            enctype="multipart/form-data">
            @csrf
            @method('PUT')

            <div class="form-group full-width">
                <label>Upload Foto Jenis B3</label>
                <div class="image-upload" id="upload-area" style="cursor: pointer; position: relative;">
                    <i class="fas fa-cloud-upload-alt"></i>
                    <p id="upload-text">{{ $jenisSampah->gambar ? 'Klik untuk ganti foto' : 'Klik untuk upload foto' }}</p>
                    <small>Format: JPG, PNG. Max: 10MB</small>

                    <div id="image-preview" style="margin-top: 15px; text-align: center;">
                        @if ($jenisSampah->gambar)
                            @php
                                $gambarUrl = asset('uploads/' . ltrim(preg_replace('#^(storage|uploads)/#', '', $jenisSampah->gambar), '/'));
                            @endphp
                            <div id="image-wrap" style="display: inline-block; position: relative;">
                                <img src="{{ $gambarUrl }}" alt="{{ $jenisSampah->jenis }}" id="current-image"
                                    onerror="this.onerror=null;this.style.visibility='hidden'"
                                    style="max-width: 180px; height: auto; border-radius: 8px; border: 2px solid #e5e7eb;">
                                <button type="button" id="remove-image-btn" title="Hapus foto"
                                    style="position:absolute;top:-8px;right:-8px;background:#dc3545;color:#fff;border:2px solid #fff;border-radius:50%;width:26px;height:26px;cursor:pointer;font-size:18px;line-height:1;">&times;</button>
                            </div>
                        @endif
                    </div>
                </div>
                <input type="file" id="gambar" name="gambar" accept="image/*" style="display: none;">
                <input type="hidden" id="remove-current-image" name="remove_current_image" value="0">
                @error('gambar')
                    <span class="invalid-feedback">{{ $message }}</span>
                @enderror
            </div>

            <div class="form-group full-width">
                <label>Jenis B3 <span class="required">*</span></label>
                <input type="text" name="jenis" value="{{ old('jenis', $jenisSampah->jenis) }}" required>
                @error('jenis')
                    <span class="invalid-feedback">{{ $message }}</span>
                @enderror
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Satuan <span class="required">*</span></label>
                    <select name="satuan" required>
                        <option value="" disabled @selected(! in_array(old('satuan', $jenisSampah->satuan), ['Kg', 'Lt'], true))>Pilih Satuan</option>
                        @foreach (['Kg' => 'Kg (perkiraan berat)', 'Lt' => 'Lt (perkiraan volume)'] as $val => $label)
                            <option value="{{ $val }}" {{ old('satuan', $jenisSampah->satuan) == $val ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('satuan')
                        <span class="invalid-feedback">{{ $message }}</span>
                    @enderror
                </div>

                <div class="form-group">
                    <label>Status</label>
                    <select name="aktif">
                        <option value="1" {{ old('aktif', (int) $jenisSampah->aktif) == 1 ? 'selected' : '' }}>Aktif (muncul di form warga)</option>
                        <option value="0" {{ old('aktif', (int) $jenisSampah->aktif) == 0 ? 'selected' : '' }}>Nonaktif</option>
                    </select>
                </div>
            </div>

            <div class="form-actions">
                <a href="{{ route('admin.b3.jenis.index') }}" class="btn btn-cancel">Batal</a>
                <button type="submit" class="btn btn-submit"><i class="fas fa-edit"></i> Update</button>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
    <script>
        const fileInput = document.getElementById('gambar');
        const uploadText = document.getElementById('upload-text');
        const removeInput = document.getElementById('remove-current-image');

        document.getElementById('upload-area').addEventListener('click', function (e) {
            if (!e.target.closest('#remove-image-btn')) fileInput.click();
        });

        document.addEventListener('click', function (e) {
            const btn = e.target.closest('#remove-image-btn');
            if (!btn) return;
            e.stopPropagation();
            document.getElementById('image-wrap').style.display = 'none';
            removeInput.value = '1';
            fileInput.value = '';
            uploadText.textContent = 'Klik untuk upload foto';
        }, true);

        fileInput.addEventListener('change', function () {
            if (!(this.files && this.files[0])) return;
            const reader = new FileReader();
            reader.onload = function (e) {
                removeInput.value = '0';
                document.getElementById('image-preview').innerHTML =
                    '<img src="' + e.target.result +
                    '" alt="Preview" style="max-width:180px;height:auto;border-radius:8px;border:2px solid #e5e7eb;">';
                uploadText.textContent = 'Klik untuk ganti foto';
            };
            reader.readAsDataURL(this.files[0]);
        });
    </script>
@endpush