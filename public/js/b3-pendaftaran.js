/* Tab Periode B3: dialog untuk menugaskan satu petugas ke seluruh periode. */
document.addEventListener('DOMContentLoaded', function () {
    var dialog = document.getElementById('b3-dialog');
    if (!dialog) return;

    var form = document.getElementById('b3-dialog-form');
    var nama = document.getElementById('b3-dialog-nama');
    var info = document.getElementById('b3-dialog-info');
    var pilih = document.getElementById('b3-petugas');

    document.querySelectorAll('.b3-tugaskan').forEach(function (tombol) {
        tombol.addEventListener('click', function () {
            form.action = tombol.dataset.action;
            nama.textContent = tombol.dataset.nama;
            if (info) info.textContent = tombol.dataset.info ? ' \u00b7 ' + tombol.dataset.info : '';
            if (pilih && tombol.dataset.petugas) pilih.value = tombol.dataset.petugas;
            dialog.showModal();
        });
    });

    document.getElementById('b3-dialog-batal').addEventListener('click', function () {
        dialog.close();
    });
});