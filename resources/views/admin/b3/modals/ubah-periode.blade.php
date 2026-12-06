{{-- Dialog "Ubah tanggal periode". Dipakai oleh Tabs/Periode.blade.php (hanya admin DLH).
     Gaya (.b3-dialog--periode, .bp-field) datang dari Modals/Buat-Periode.blade.php --}}
<dialog id="b3-ubah-dialog" class="b3-dialog b3-dialog--periode" aria-labelledby="ub-judul">
    <form method="POST" id="ub-form" novalidate>
        @csrf
        @method('PUT')
        <h2 id="ub-judul">Ubah Tanggal Periode</h2>
        <p style="margin:0 0 10px;font-size:.78rem">Rute: <strong id="ub-nama"></strong></p>

        <div class="bp-field">
            <label for="ub-buka">Tanggal buka</label>
            <input type="date" id="ub-buka" name="tgl_buka" required>
        </div>
        <div class="bp-field">
            <label for="ub-tutup">Tanggal tutup</label>
            <input type="date" id="ub-tutup" name="tgl_tutup" required>
        </div>
        <div class="bp-field">
            <label for="ub-jemput">Tanggal penjemputan</label>
            <input type="date" id="ub-jemput" name="tgl_jemput" required>
        </div>

        <p class="bp-pesan" id="ub-pesan" hidden></p>
        <p class="b3-dialog__catatan" id="ub-catatan" hidden>
            Tanggal buka tidak bisa diubah karena periode sudah dibuka.
        </p>

        <div class="b3-dialog__aksi">
            <button type="button" class="b3-btn b3-btn--sekunder b3-btn--abu" id="ub-batal">Batal</button>
            <button type="submit" class="b3-btn b3-btn--primer">Simpan</button>
        </div>
    </form>
</dialog>

@push('scripts')
<script>
(function () {
    var dlg = document.getElementById('b3-ubah-dialog');
    if (!dlg) return;
    var form = document.getElementById('ub-form');
    var buka = document.getElementById('ub-buka');
    var tutup = document.getElementById('ub-tutup');
    var jemput = document.getElementById('ub-jemput');
    var pesan = document.getElementById('ub-pesan');
    var catatan = document.getElementById('ub-catatan');

    document.querySelectorAll('.b3-ubah').forEach(function (tombol) {
        tombol.addEventListener('click', function () {
            form.action = tombol.dataset.action;
            document.getElementById('ub-nama').textContent = tombol.dataset.nama || '-';
            buka.value = tombol.dataset.buka;
            tutup.value = tombol.dataset.tutup;
            jemput.value = tombol.dataset.jemput;

            var terkunci = tombol.dataset.mulai === '1';
            buka.readOnly = terkunci;
            catatan.hidden = !terkunci;
            pesan.hidden = true;
            dlg.showModal();
        });
    });

    document.getElementById('ub-batal').addEventListener('click', function () { dlg.close(); });

    form.addEventListener('submit', function (e) {
        var teks = '';
        if (!buka.value || !tutup.value || !jemput.value) {
            teks = 'Semua tanggal wajib diisi.';
        } else if (tutup.value < buka.value) {
            teks = 'Tanggal tutup tidak boleh sebelum tanggal buka.';
        } else if (jemput.value < tutup.value) {
            teks = 'Tanggal penjemputan tidak boleh sebelum tanggal tutup.';
        }
        if (teks) {
            e.preventDefault();
            pesan.textContent = teks;
            pesan.hidden = false;
        }
    });
})();
</script>
@endpush