{{-- Dialog "Buat Periode". Dipakai oleh Tabs/Periode.blade.php.
     Variabel: $kecamatans (dengan relasi desas), $petugasDlh, $rute (dari Tabs/Periode) --}}

@push('styles')
<style>
    .b3-dialog--periode{width:min(440px,94vw);padding:16px 20px 18px}
    .b3-dialog--periode h2{margin-bottom:10px;font-size:1rem}
    .b3-dialog--periode label,.b3-dialog--periode .bp-label{display:block;margin:0 0 3px;font-size:.72rem;font-weight:400;color:#222}
    .b3-dialog--periode select,
    .b3-dialog--periode input[type=date],
    .b3-dialog--periode input[type=number]{width:100%;box-sizing:border-box;padding:5px 8px;font:inherit;font-size:.78rem;color:#222;background:#f4f4f4;border:1px solid #888;border-radius:6px}
    .bp-field{margin-bottom:9px}
    .bp-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px 12px}
    .bp-pesan{margin:0 0 8px;font-size:.75rem;color:#8a1f1a}
    .b3-dialog--periode .b3-dialog__aksi{margin-top:14px}
    .b3-dialog--periode .b3-btn{padding:5px 18px;font-size:.78rem;border-radius:6px}
    .b3-btn--abu{color:#222;background:#c9c9c9;border-color:#c9c9c9}
        /* Dropdown desa berisi daftar centang */
    .bp-multi{position:relative}
    .bp-multi>summary{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:5px 8px;font-size:.78rem;color:#222;background:#f4f4f4;border:1px solid #888;border-radius:6px;cursor:pointer;list-style:none;user-select:none}
    .bp-multi>summary::-webkit-details-marker{display:none}
    .bp-multi>summary::after{content:"";flex:none;width:7px;height:7px;margin:-3px 2px 0 0;border-right:2px solid #555;border-bottom:2px solid #555;transform:rotate(45deg);transition:transform .15s}
    .bp-multi[open]>summary::after{margin-top:3px;transform:rotate(-135deg)}
    .bp-multi>summary:focus-visible{outline:3px solid #1b5e32;outline-offset:2px}
    .bp-ringkas{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .bp-ringkas.is-kosong{color:#777}
    .bp-panel{position:absolute;z-index:5;top:calc(100% + 3px);left:0;right:0;max-height:190px;overflow:auto;padding:4px;background:#fff;border:1px solid #888;border-radius:6px;box-shadow:0 6px 16px rgba(0,0,0,.18)}
    .bp-opsi[hidden]{display:none}
    .b3-dialog--periode .bp-opt{display:flex;align-items:center;gap:8px;margin:0;padding:6px 8px;font-size:.78rem;color:#222;border-radius:4px;cursor:pointer}
    .b3-dialog--periode .bp-opt:hover{background:#eef7f1}
    .bp-opt input{width:15px;height:15px;margin:0;accent-color:#2e8b57}
    .b3-dialog--periode .bp-opt--semua{margin-bottom:2px;font-weight:600;border-bottom:1px solid #ddd;border-radius:4px 4px 0 0}
    @media (max-width:480px){.bp-grid{grid-template-columns:1fr}}
</style>
@endpush

<dialog id="b3-periode-dialog" class="b3-dialog b3-dialog--periode" aria-labelledby="bp-judul"
    data-reopen="{{ old('_form') === 'buat-periode' ? '1' : '0' }}">
    <form method="POST" action="{{ $rute('admin.b3.periode.store') }}" id="bp-form" novalidate>
        @csrf
        <input type="hidden" name="_form" value="buat-periode">
        <h2 id="bp-judul">Buat Periode</h2>

        {{-- Kecamatan menentukan desa mana yang tampil di bawahnya --}}
        <div class="bp-field">
            <label for="bp-kec">Kecamatan</label>
            <select id="bp-kec" name="id_kecamatan">
                @foreach ($kecamatans as $kec)
                    @continue($kec->desas->isEmpty())
                    <option value="{{ $kec->id_kecamatan }}" @selected(old('id_kecamatan') == $kec->id_kecamatan)>
                        {{ $kec->nama_kecamatan }}
                    </option>
                @endforeach
            </select>
        </div>

         <div class="bp-field" role="group" aria-labelledby="bp-desa-label">
            <span class="bp-label" id="bp-desa-label">Desa dalam rute (pilih beberapa)</span>

            <details class="bp-multi" id="bp-desa-multi">
                <summary>
                    <span class="bp-ringkas is-kosong" id="bp-desa-ringkas">Pilih desa</span>
                </summary>
                <div class="bp-panel">
                    <label class="bp-opt bp-opt--semua">
                        <input type="checkbox" id="bp-desa-semua">
                        <span>Pilih semua desa</span>
                    </label>
                    @foreach ($kecamatans as $kec)
                        @continue($kec->desas->isEmpty())
                        <div class="bp-opsi" data-kec="{{ $kec->id_kecamatan }}">
                            @foreach ($kec->desas as $desa)
                                <label class="bp-opt">
                                    <input type="checkbox" name="id_desa[]" value="{{ $desa->id_desa }}"
                                        @checked(in_array($desa->id_desa, (array) old('id_desa', [])))>
                                    <span>{{ $desa->nama_desa }}</span>
                                </label>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </details>

            <p class="bp-pesan" id="bp-pesan" role="alert" hidden>Pilih minimal satu desa.</p>
        </div>

        <div class="bp-grid">
            <div class="bp-field">
                <label for="bp-buka">Buka Daftar</label>
                <input type="date" id="bp-buka" name="tgl_buka" value="{{ old('tgl_buka') }}"
                    min="{{ today()->toDateString() }}" required>
            </div>
            <div class="bp-field">
                <label for="bp-tutup">Tutup Daftar</label>
                <input type="date" id="bp-tutup" name="tgl_tutup" value="{{ old('tgl_tutup') }}" required>
            </div>
            <div class="bp-field">
                <label for="bp-jemput">Tanggal Penjemputan</label>
                <input type="date" id="bp-jemput" name="tgl_jemput" value="{{ old('tgl_jemput') }}" required>
            </div>
            <div class="bp-field">
                <label for="bp-petugas">Petugas DLH (opsional)</label>
                <select id="bp-petugas" name="id_petugas">
                    <option value="">Belum ditugaskan</option>
                    @foreach ($petugasDlh as $petugas)
                        <option value="{{ $petugas->id_petugas }}" @selected(old('id_petugas') == $petugas->id_petugas)>
                            {{ $petugas->nama_lengkap }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="bp-field">
                <label for="bp-min">Minimal Berat (kg)</label>
                <input type="number" id="bp-min" name="berat_min" min="0" step="0.1" value="{{ old('berat_min', 1) }}" required>
            </div>
            <div class="bp-field">
                <label for="bp-max">Maksimal Per Orang (kg)</label>
                <input type="number" id="bp-max" name="berat_max" min="0" step="0.1" value="{{ old('berat_max', 10) }}" required>
            </div>
            <div class="bp-field">
                <label for="bp-liter-min">Minimal Volume (liter)</label>
                <input type="number" id="bp-liter-min" name="liter_min" min="0" step="0.1" value="{{ old('liter_min', 1) }}" required>
            </div>
            <div class="bp-field">
                <label for="bp-liter-max">Maksimal Volume Per Orang (liter)</label>
                <input type="number" id="bp-liter-max" name="liter_max" min="0" step="0.1" value="{{ old('liter_max', 10) }}" required>
            </div>
        </div>

        <div class="b3-dialog__aksi">
            <button type="button" class="b3-btn b3-btn--abu" id="bp-batal">Batal</button>
            <button type="submit" class="b3-btn b3-btn--primer">Simpan Periode</button>
        </div>
    </form>
</dialog>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var dialog = document.getElementById('b3-periode-dialog');
    if (!dialog) return;

    var form = document.getElementById('bp-form');
    var kec = document.getElementById('bp-kec');
    var buka = document.getElementById('bp-buka');
    var pesan = document.getElementById('bp-pesan');
    var multi = document.getElementById('bp-desa-multi');
    var ringkas = document.getElementById('bp-desa-ringkas');
    var semua = document.getElementById('bp-desa-semua');
    var tombolBuka = document.getElementById('b3-periode-buka');

    function grupAktif() { return dialog.querySelector('.bp-opsi:not([hidden])'); }

    function terpilih() {
        var g = grupAktif();
        return g ? Array.prototype.slice.call(g.querySelectorAll('input[name="id_desa[]"]:checked')) : [];
    }

    // Teks pada tombol dropdown dan status kotak "Pilih semua"
    function perbarui() {
        var g = grupAktif();
        var total = g ? g.querySelectorAll('input[name="id_desa[]"]').length : 0;
        var dipilih = terpilih();
        var nama = dipilih.map(function (i) { return i.parentNode.querySelector('span').textContent.trim(); });

        ringkas.textContent = dipilih.length === 0 ? 'Pilih desa'
            : (dipilih.length <= 2 ? nama.join(', ') : dipilih.length + ' desa dipilih');
        ringkas.classList.toggle('is-kosong', dipilih.length === 0);

        semua.checked = total > 0 && dipilih.length === total;
        semua.indeterminate = dipilih.length > 0 && dipilih.length < total;
        if (dipilih.length) pesan.hidden = true;
    }

    // Hanya desa milik kecamatan terpilih yang tampil; pilihan kecamatan lain dibatalkan
    function tampilkanDesa() {
        dialog.querySelectorAll('.bp-opsi').forEach(function (box) {
            var cocok = box.dataset.kec === kec.value;
            box.hidden = !cocok;
            if (!cocok) {
                box.querySelectorAll('input').forEach(function (i) { i.checked = false; });
            }
        });
        pesan.hidden = true;
        perbarui();
    }
    kec.addEventListener('change', tampilkanDesa);
    tampilkanDesa();

    // "Pilih semua desa" pada kecamatan terpilih
    semua.addEventListener('change', function () {
        var g = grupAktif();
        if (!g) return;
        g.querySelectorAll('input[name="id_desa[]"]').forEach(function (i) { i.checked = semua.checked; });
        perbarui();
    });
    dialog.querySelectorAll('.bp-opsi input').forEach(function (i) {
        i.addEventListener('change', perbarui);
    });

    // Panel tertutup saat klik di luarnya; Esc menutup panel dulu, bukan seluruh dialog
    dialog.addEventListener('click', function (e) {
        if (multi.open && !multi.contains(e.target)) multi.open = false;
    });
    multi.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && multi.open) {
            e.preventDefault();
            e.stopPropagation();
            multi.open = false;
        }
    });

    if (tombolBuka) tombolBuka.addEventListener('click', function () { dialog.showModal(); });
    document.getElementById('bp-batal').addEventListener('click', function () { dialog.close(); });

    form.addEventListener('submit', function (e) {
        if (buka.value && buka.value < buka.min) {
            e.preventDefault();
            buka.setCustomValidity('Tanggal buka tidak boleh sebelum hari ini.');
            buka.reportValidity();
            return;
        }
        buka.setCustomValidity('');

        if (terpilih().length === 0) {
            e.preventDefault();
            pesan.hidden = false;
            multi.open = true;
        }
    });
    buka.addEventListener('input', function () { buka.setCustomValidity(''); });

    // Setelah validasi gagal di server, buka lagi dialog dengan isian sebelumnya
    if (dialog.dataset.reopen === '1') dialog.showModal();
});
</script>
@endpush