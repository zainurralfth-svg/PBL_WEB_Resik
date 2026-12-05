@if (session('success') || session('error'))
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var isSuccess = @json((bool) session('success'));
            Swal.fire({
                icon: isSuccess ? 'success' : 'error',
                title: isSuccess ? 'Berhasil!' : 'Gagal!',
                text: @json(session('success') ?: session('error')),
                timer: 3000,
                showConfirmButton: false,
                position: 'center'
            });
        });
    </script>
@endif
