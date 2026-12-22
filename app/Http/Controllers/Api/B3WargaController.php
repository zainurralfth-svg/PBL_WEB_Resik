<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\B3Pendaftaran;
use App\Models\B3Periode;
use App\Models\Masyarakat;
use App\Models\Pns;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use App\Models\JenisSampah;

/**
 * API B3 untuk warga (aplikasi mobile).
 * Bentuk JSON mengikuti kontrak di repo mobile: lib/models/b3_model.dart
 */
class B3WargaController extends Controller
{
    /**
     * GET /api/b3/periode-aktif?id_desa=..
     *
     * Periode yang dibuat admin di web (tab Periode) untuk desa warga:
     * yang sedang dibuka, atau yang akan dibuka paling dekat.
     * Periode yang pendaftarannya sudah ditutup atau sudah selesai tidak dikirim.
     *
     * data = null berarti belum ada periode -> mobile menampilkan "Belum ada periode B3".
     */
    public function periodeAktif(Request $request) // ini adalah backend nampilin di id card 
    {
        $idDesa = (int) $request->query('id_desa');

        if ($idDesa <= 0) {
            return $this->kirim(null);
        }

        $periode = B3Periode::with('desa.kecamatan')
            ->whereNull('selesai_at')
            ->whereDate('tgl_tutup', '>=', Carbon::today())
            ->whereHas('desa', fn ($d) => $d->where('desa.id_desa', $idDesa))
            ->orderBy('tgl_buka')
            ->first();

        if (! $periode) {
            return $this->kirim(null); // akn nampilin halamn ga ada periode jika id ga sesuai
        }

        return $this->kirim([ // ini isi dari dari database dikirim ke mobile dan di tampilkan di id card 
            'id_periode' => $periode->id_periode,
            'kecamatan'  => $periode->desa->pluck('kecamatan.nama_kecamatan')
                ->filter()->unique()->values()->join(', '),
            'desa'       => $periode->desa->pluck('nama_desa')->values(),
            'tgl_buka'   => $periode->tgl_buka->toDateString(),
            'tgl_tutup'  => $periode->tgl_tutup->toDateString(),
            'tgl_jemput' => $periode->tgl_jemput->toDateString(),
            'berat_min'  => (float) $periode->berat_min,
            'berat_max'  => (float) $periode->berat_max,
            'liter_min'  => (float) $periode->liter_min,
            'liter_max'  => (float) $periode->liter_max,
            'status'     => $periode->status, // Dijadwalkan | Dibuka
        ]);
    }

    /**
     * GET /api/b3/riwayat?id_masyarakat=1   (atau ?id_pns=1)
     * Dipakai layar "Riwayat B3".
     */
    public function riwayat(Request $request)
    {
        $idMasyarakat = (int) $request->query('id_masyarakat');
        $idPns = (int) $request->query('id_pns');

        // Kontrak B3Service (mobile): ?user_id=..&tipe=masyarakat|pns|petugas
        $userId = (int) $request->query('user_id');
        if ($userId > 0) {
            $tipe = $request->query('tipe') ?: 'masyarakat';

            if ($tipe === 'petugas') {
                return $this->kirim([]); // petugas tidak punya pendaftaran B3
            }

            if ($tipe === 'pns') {
                $idPns = $userId;
            } else {
                $idMasyarakat = $userId;
            }
        }

        if ($idMasyarakat <= 0 && $idPns <= 0) {
            return $this->gagal('user_id (atau id_masyarakat / id_pns) wajib diisi', 422);
        }

        $rows = B3Pendaftaran::with(['periode', 'items'])
            ->when(
                $idMasyarakat > 0,
                fn ($q) => $q->where('id_masyarakat', $idMasyarakat),
                fn ($q) => $q->where('id_pns', $idPns)
            )
            ->orderByDesc('id')
            ->get()
            ->sortByDesc(fn ($b) => $this->tanggalJemput($b)->timestamp)
            ->values();

        return $this->kirim($rows->map(fn ($b) => $this->formatRiwayat($b))->values());
    }

    /**
     * GET /api/b3/{id}   (opsional: ?id_masyarakat=1 atau ?id_pns=1 untuk cek kepemilikan)
     * Dipakai layar "Detail Pendaftaran".
     */
    public function show(Request $request, int $id)
    {
        $b = B3Pendaftaran::with([
            'periode.petugas',
            'items',
            'petugas',
            'masyarakat',
            'pns',
        ])->find($id);

        if (! $b) {
            return $this->gagal('Data tidak ditemukan', 404);
        }

        $idMasyarakat = (int) $request->query('id_masyarakat');
        $idPns = (int) $request->query('id_pns');

        if (($idMasyarakat > 0 && (int) $b->id_masyarakat !== $idMasyarakat)
            || ($idPns > 0 && (int) $b->id_pns !== $idPns)) {
            return $this->gagal('Data tidak ditemukan', 404);
        }

        return $this->kirim($this->formatDetail($b));
    }
        /**
     * GET /api/b3/jenis
     * Jenis B3 yang aktif, untuk pilihan di form pendaftaran warga.
     */
    public function jenis()
    {
        $data = JenisSampah::b3()
            ->where('aktif', true)
            ->orderBy('jenis')
            ->get()
            ->map(fn ($j) => [
                'id'     => $j->id_jenis_sampah,
                'nama'   => $j->jenis,
                'satuan' => $j->satuan,
            ])
            ->values();

        return response()->json(['success' => true, 'status' => 'success', 'data' => $data]);
    }
    public function store(Request $request)
    {
        $v = Validator::make($request->all(), [
            'id_periode'         => 'required|integer',
            'id_masyarakat'      => 'required_without:id_pns|nullable|integer',
            'id_pns'             => 'required_without:id_masyarakat|nullable|integer',
            'est_berat'          => 'nullable|numeric|min:0|max:99999',
            'est_liter'          => 'nullable|numeric|min:0|max:99999',
            'items'              => 'required|array|min:1',
            'items.*.jenis_b3'   => 'required|string|max:100',
        ], [
            'items.required' => 'Pilih minimal satu jenis B3.',
            'items.min'      => 'Pilih minimal satu jenis B3.',
        ]);

        if ($v->fails()) {
            return $this->gagal('Validasi gagal', 422, $v->errors());
        }

        // Jenis B3 aktif di tabel Jenis & Harga: nama kecil => [nama asli, satuan]
        $master = [];
        foreach (JenisSampah::b3()->where('aktif', true)->get() as $j) {
            $master[mb_strtolower(trim($j->jenis))] = ['nama' => $j->jenis, 'satuan' => $j->satuan];
        }

        $itemsFix = [];
        $perluKg = false;
        $perluLiter = false;
        $sudah = [];

        foreach ($request->items as $item) {
            $kunci = mb_strtolower(trim($item['jenis_b3']));

            if (! isset($master[$kunci])) {
                return $this->gagal('Jenis B3 "' . $item['jenis_b3'] . '" tidak tersedia', 422);
            }
            if (isset($sudah[$kunci])) {
                return $this->gagal('Jenis B3 "' . $item['jenis_b3'] . '" dipilih dua kali', 422);
            }
            $sudah[$kunci] = true;

            $satuan = $master[$kunci]['satuan'];
            $jenisUkur = $this->jenisUkur($satuan);
            $perluKg    = $perluKg || $jenisUkur === 'kg';
            $perluLiter = $perluLiter || $jenisUkur === 'liter';

            $itemsFix[] = [
                'jenis_b3' => $master[$kunci]['nama'],
                'satuan'   => $satuan,
                'jumlah'   => 0, // diisi petugas saat penjemputan
            ];
        }

        // Perkiraan wajib hanya untuk satuan yang relevan; selain itu dipaksa 0
        $berat = $perluKg ? (float) $request->est_berat : 0.0;
        $liter = $perluLiter ? (float) $request->est_liter : 0.0;

        $errors = [];
        if ($perluKg && $berat < 0.1) {
            $errors['est_berat'] = ['Perkiraan berat (kg) wajib diisi, minimal 0,1.'];
        }
        if ($perluLiter && $liter < 0.1) {
            $errors['est_liter'] = ['Perkiraan volume (liter) wajib diisi, minimal 0,1.'];
        }
        if ($errors) {
            return $this->gagal('Validasi gagal', 422, $errors);
        }

        $pemilik = $request->filled('id_masyarakat')
            ? Masyarakat::find($request->id_masyarakat)
            : Pns::find($request->id_pns);

        if (! $pemilik) {
            return $this->gagal('Pengguna tidak ditemukan', 404);
        }

        $idDesa = (int) $pemilik->id_desa;
        $hariIni = Carbon::today();

        $periode = B3Periode::whereNull('selesai_at')
            ->whereDate('tgl_buka', '<=', $hariIni)
            ->whereDate('tgl_tutup', '>=', $hariIni)
            ->whereHas('desa', fn ($d) => $d->where('desa.id_desa', $idDesa))
            ->where('id_periode', $request->id_periode)
            ->first();

        if (! $periode) {
            return $this->gagal('Periode B3 tidak ditemukan atau pendaftaran sudah ditutup', 422);
        }

        // Batas berat periode hanya berlaku untuk perkiraan kg
        if ($perluKg && ($berat < (float) $periode->berat_min || $berat > (float) $periode->berat_max)) {
            return $this->gagal(
                'Perkiraan berat harus antara ' . (float) $periode->berat_min
                . ' dan ' . (float) $periode->berat_max . ' kg',
                422,
                ['est_berat' => ['Berat harus antara ' . (float) $periode->berat_min . ' dan ' . (float) $periode->berat_max . ' kg.']]
            );
        }

        if ($perluLiter && ($liter < (float) $periode->liter_min || $liter > (float) $periode->liter_max)) {
            return $this->gagal(
                'Perkiraan volume harus antara ' . (float) $periode->liter_min
                . ' dan ' . (float) $periode->liter_max . ' liter',
                422,
                ['est_liter' => ['Volume harus antara ' . (float) $periode->liter_min . ' dan ' . (float) $periode->liter_max . ' liter.']]
            );
        }

        $pendaftaran = DB::transaction(function () use ($request, $periode, $idDesa, $berat, $liter, $itemsFix) {
            $p = B3Pendaftaran::create([
                'id_periode'    => $periode->id_periode,
                'id_masyarakat' => $request->filled('id_masyarakat') ? $request->id_masyarakat : null,
                'id_pns'        => $request->filled('id_pns') ? $request->id_pns : null,
                'id_desa'       => $idDesa ?: null,
                'est_berat'     => $berat,
                'est_liter'     => $liter,
                'status'        => $periode->id_petugas
                    ? B3Pendaftaran::DIJADWALKAN
                    : B3Pendaftaran::TERDAFTAR,
                'tgl_dijadwalkan' => $periode->id_petugas ? now() : null,
            ]);

            foreach ($itemsFix as $row) {
                $p->items()->create($row);
            }

            return $p;
        });

        $pendaftaran->load([
            'periode.petugas',
            'items',
            'petugas',
            'masyarakat',
            'pns',
        ]);

                $dijadwalkan = $pendaftaran->status === B3Pendaftaran::DIJADWALKAN;

        app(\App\Services\NotificationService::class)->sendB3(
            $pemilik,
            $dijadwalkan ? '📅 Penjemputan B3 Dijadwalkan' : '📝 Pendaftaran B3 Diterima',
            $dijadwalkan
                ? 'Pendaftaran limbah B3 Anda berhasil dan sudah dijadwalkan untuk dijemput petugas.'
                : 'Pendaftaran limbah B3 Anda berhasil dikirim. Kami akan memberi tahu saat jadwal penjemputan ditentukan.',
            $dijadwalkan ? 'b3_dijadwalkan' : 'b3_terdaftar',
            $pendaftaran->id
        );

        return response()->json([
            'success' => true,
            'status'  => 'success',
            'message' => 'Pendaftaran B3 berhasil',
            'data'    => $this->formatDetail($pendaftaran),
        ], 201);
    }

    /** Satuan jenis -> 'kg' | 'liter' | 'lain' (Pcs dan sejenisnya: tanpa perkiraan) */
    private function jenisUkur(?string $satuan): string
    {
        $s = mb_strtolower(trim((string) $satuan));

        if (in_array($s, ['kg', 'kilogram', 'kilo'], true)) {
            return 'kg';
        }
        if (in_array($s, ['lt', 'l', 'liter', 'litre'], true)) {
            return 'liter';
        }

        return 'lain';
    }
    // ==================== FORMAT RESPONS (cocok dengan layar Flutter) ====================

    private function formatRiwayat(B3Pendaftaran $b): array
    {
        $tgl = $this->tanggalJemput($b);
        $status = $this->statusApi($b);

        return [
            // --- dipakai layar Riwayat B3 ---
            'id'                  => $b->id,
            'tanggal'             => $tgl->toDateString(),
            'periode'             => $tgl->copy()->locale('id')->isoFormat('MMMM'), // "Oktober"
            'jenis'               => $this->jenisText($b),
            'estimasi_berat'      => $this->angka($b->est_berat),
            'estimasi_liter'      => $this->angka($b->est_liter),
            'berat_terverifikasi' => $this->angka($b->berat_verifikasi),
            'alasan'              => $this->alasanTeks($b, $status),

            // --- dipakai B3Service / "Pendaftaran Saya" (lib/models/B3_model.dart) ---
            'id_pendaftaran'      => $b->id,
            'jenis_teks'          => $this->jenisText($b),
            'estimasi_kg'         => $this->angka($b->est_berat),
            'berat_verifikasi_kg' => $this->angka($b->berat_verifikasi),
            'tgl_jemput'          => $tgl->toDateString(),
            'tgl_verifikasi'      => $b->tgl_verifikasi
                ? Carbon::parse($b->tgl_verifikasi)->toDateString()
                : null,

            // Label ("Dijadwalkan", "Tidak sesuai", ...) sesuai kontrak B3Service;
            // kode lowercase ada di status_kode.
            'status'              => $this->labelStatus($status),
            'status_kode'         => $status,
        ];
    }

    private function formatDetail(B3Pendaftaran $b): array
    {
        $status = $this->statusApi($b);
        $pemilik = $b->masyarakat ?? $b->pns;

        return [
            'id'                  => $b->id,
            'no_pendaftaran'      => sprintf('#B3-%05d', $b->id),
            'jenis'               => $this->jenisText($b),
            'estimasi_berat'      => $this->angka($b->est_berat),
            'estimasi_liter'      => $this->angka($b->est_liter),
            'berat_dijemput'      => $this->angka($b->berat_dijemput),
            'berat_terverifikasi' => $this->angka($b->berat_verifikasi),
            'alamat'              => $pemilik->alamat ?? null,
            'jadwal_jemput'       => $this->fmt($this->tanggalJemput($b), 'dddd, D MMM YYYY'),
            'petugas'             => $b->petugas?->nama_lengkap
                ?? $b->periode?->petugas?->nama_lengkap,
            'tanggal_daftar'      => $this->fmt($b->created_at, 'D MMM YYYY · HH:mm'),
            'tanggal_dijadwalkan' => $this->fmt($b->tgl_dijadwalkan, 'D MMM YYYY'),
            'tanggal_dijemput'    => $this->fmt($b->tgl_dijemput, 'D MMM YYYY'),
            'tanggal_diperiksa'   => $this->fmt($b->tgl_verifikasi, 'D MMM YYYY'),
            'tanggal_tidak_ada'   => $this->fmt($b->tgl_tidak_ada, 'D MMM YYYY'),
            'status'              => $status,
            'alasan'              => $this->alasanTeks($b, $status),
            'total_imbalan'       => null,
            'rincian_saldo'       => null,
        ];
    }

    /**
     * Status untuk mobile = status di database (terdaftar | dijadwalkan |
     * menunggu_verifikasi | diverifikasi | selesai | tidak_sesuai | tidak_ada_di_tempat).
     * Data lama yang ditandai tidak sesuai sebelum status itu ada (punya alasan,
     * masih 'menunggu_verifikasi') tetap dibaca sebagai tidak_sesuai.
     */
    private function statusApi(B3Pendaftaran $b): string
    {
        if ($b->status === B3Pendaftaran::MENUNGGU_VERIFIKASI && ! empty($b->alasan_tidak_sesuai)) {
            return 'tidak_sesuai';
        }

        return $b->status;
    }

    /** Teks alasan untuk warga: Tidak sesuai (dari admin) atau Tidak ada di tempat (dari petugas). */
    private function alasanTeks(B3Pendaftaran $b, string $status): ?string
    {
        if ($status === 'tidak_sesuai') {
            return $b->alasan_tidak_sesuai;
        }

        if ($status === 'tidak_ada_di_tempat') {
            $teks = $b->alasan_tidak_ada_label ?: 'Warga tidak ada di tempat';
            if (! empty($b->catatan_tidak_ada)) {
                $teks .= '. ' . $b->catatan_tidak_ada;
            }

            return $teks;
        }

        return null;
    }

    private function labelStatus(string $kode): string
    {
        return [
            'terdaftar'           => 'Terdaftar',
            'dijadwalkan'         => 'Dijadwalkan',
            'menunggu_verifikasi' => 'Menunggu verifikasi',
            'diverifikasi'        => 'Diverifikasi',
            'selesai'             => 'Selesai',
            'tidak_sesuai'        => 'Tidak sesuai',
            'tidak_ada_di_tempat' => 'Tidak ada di tempat',
        ][$kode] ?? ucfirst(str_replace('_', ' ', $kode));
    }

    /** Tanggal jemput dari periode; jika periode tidak ada, pakai tanggal daftar. */
    private function tanggalJemput(B3Pendaftaran $b): Carbon
    {
        return Carbon::parse($b->periode->tgl_jemput ?? $b->created_at);
    }

    /** "Baterai bekas, Lampu neon" */
    private function jenisText(B3Pendaftaran $b): string
    {
        $teks = $b->items->map(function ($i) {
            return $i->satuan
                ? $i->jenis_b3 . ($i->jumlah_label ? ' ' . $i->jumlah_label : '')
                : $i->jenis_b3; // data lama: jumlahnya dulu hanya angka bawaan
        })->filter()->unique()->implode(', ');

        return $teks !== '' ? $teks : '-';
    }

    /** 4.00 -> 4, 1.50 -> 1.5, null -> null (agar tampil "4 kg" di aplikasi) */
    private function angka($v)
    {
        if ($v === null) {
            return null;
        }

        $f = (float) $v;

        return floor($f) == $f ? (int) $f : $f;
    }

    /** Format tanggal bahasa Indonesia, mis. "Kamis, 29 Okt 2026" */
    private function fmt($date, string $format): ?string
    {
        return $date ? Carbon::parse($date)->locale('id')->isoFormat($format) : null;
    }

    /** `success` dipakai B3Service, `status` dipakai layar B3 lain yang sudah ada. */
    private function kirim($data)
    {
        return response()->json([
            'success' => true,
            'status'  => 'success',
            'data'    => $data,
        ]);
    }

    private function gagal(string $pesan, int $kode, $errors = null)
    {
        $body = ['success' => false, 'status' => 'error', 'message' => $pesan];
        if ($errors) {
            $body['errors'] = $errors;
        }

        return response()->json($body, $kode);
    }
}