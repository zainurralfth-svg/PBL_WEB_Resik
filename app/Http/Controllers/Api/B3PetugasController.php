<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\B3Pendaftaran;
use App\Models\B3Periode;
use App\Models\Petugas;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * API aplikasi petugas untuk penjemputan B3.
 *
 * Pemetaan status DB -> aplikasi:
 *   terdaftar / dijadwalkan            -> 'pending'  (belum dijemput)
 *   menunggu_verifikasi / diverifikasi / selesai -> 'selesai'  (sudah dijemput)
 *
 * Petugas menyelesaikan pendaftaran saat penjemputan tanpa verifikasi saldo.
 */
class B3PetugasController extends Controller
{
    private const SUDAH_DITANGANI = [
        B3Pendaftaran::MENUNGGU_VERIFIKASI,
        B3Pendaftaran::DIVERIFIKASI,
        B3Pendaftaran::SELESAI,
        B3Pendaftaran::TIDAK_ADA_DI_TEMPAT,
    ];

    // ───────────────────────── helper ─────────────────────────

    /**
     * Petugas yang sedang login. Prioritas: token Sanctum (kalau ada),
     * lalu parameter id_petugas (sama seperti route petugas lain di api.php).
     */
    private function idPetugas(Request $request): ?int
    {
        $user = $request->user('sanctum');
        if ($user instanceof Petugas) {
            return (int) $user->id_petugas;
        }

        $id = $request->input('id_petugas');

        return is_numeric($id) ? (int) $id : null;
    }

    private function tanpaPetugas(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'id_petugas wajib dikirim.',
        ], 422);
    }

    /**
     * Semua pendaftaran yang menjadi tugas petugas ini pada periode yang belum selesai:
     *  - ditugaskan langsung ke petugas (b3_pendaftarans.id_petugas), atau
     *  - belum ditugaskan per orang, tapi periodenya ditugaskan ke petugas (b3_periode.id_petugas).
     */
    private function tugasQuery(int $idPetugas)
    {
        return B3Pendaftaran::query()
            ->whereHas('periode', fn ($p) => $p->whereNull('selesai_at'))
            ->where(function ($q) use ($idPetugas) {
                $q->where('id_petugas', $idPetugas)
                  ->orWhere(function ($x) use ($idPetugas) {
                      $x->whereNull('id_petugas')
                        ->whereHas('periode', fn ($p) => $p->where('id_petugas', $idPetugas));
                  });
            });
    }

    private function statusApp(string $statusDb): string
    {
    if ($statusDb === B3Pendaftaran::TIDAK_ADA_DI_TEMPAT) {
        return 'tidak_ada';
    }

    return in_array($statusDb, self::SUDAH_DITANGANI, true) ? 'selesai' : 'pending';
    }

    private function namaWilayah($tugas): string
    {
        $kecamatan = $tugas
            ->map(fn ($t) => $t->desa?->kecamatan?->nama_kecamatan)
            ->filter()
            ->unique()
            ->values();

        return $kecamatan->isEmpty() ? 'Belum ada rute' : 'Kec. ' . $kecamatan->join(', ');
    }

    private function formatTugas(B3Pendaftaran $t): array
    {
        $warga = $t->masyarakat ?? $t->pns;

        return [
            'id'                 => $t->id,
            'status'             => $this->statusApp($t->status),
            'status_db'          => $t->status,
            // dipertahankan agar layar Flutter lama (masyarakat.name) tetap jalan
            'masyarakat'         => ['name' => $t->nama_pendaftar],
            'no_telepon'         => $warga->no_telepon ?? null,
            'alamat'             => $warga->alamat ?? null,
            'id_desa'            => $t->id_desa,
            'nama_desa'          => $t->nama_desa,
            'est_berat'          => (float) $t->est_berat,
            'est_liter'          => (float) $t->est_liter,
            'berat_dijemput'     => $t->berat_dijemput !== null ? (float) $t->berat_dijemput : null,
            'liter_dijemput'     => $t->liter_dijemput !== null ? (float) $t->liter_dijemput : null,
            'catatan_verifikasi' => $t->catatan_verifikasi,
            'bisa_dijemput'      => (bool) $t->periode?->bisaDijemput(),
            'mulai_jemput'       => $t->periode?->tgl_tutup?->copy()->addDay()->format('d-m-Y'),
            'foto_bukti'         => $t->foto_bukti,
            'tgl_dijemput'       => $t->tgl_dijemput?->toIso8601String(),
            'alasan_tidak_ada'   => $t->alasan_tidak_ada,
            'alasan_tidak_ada_label' => $t->alasan_tidak_ada,
            'catatan_tidak_ada'  => $t->catatan_tidak_ada,
            'tgl_tidak_ada'      => $t->tgl_tidak_ada?->toIso8601String(),
            'items'              => $t->items
                ->map(fn ($i) => [
                    'id'             => $i->id,
                    'jenis_b3'       => $i->jenis_b3,
                    'satuan'         => $i->satuan,
                    'jumlah'         => (float) $i->jumlah,
                    'jumlah_petugas' => $i->jumlah_petugas !== null ? (float) $i->jumlah_petugas : null,
                ])
                ->values(),
        ];
    }

    // ───────────────────────── endpoint ─────────────────────────

    /** GET /petugas/b3-tasks?id_petugas=..&id_desa=.. */
    public function index(Request $request)
    {
        $idPetugas = $this->idPetugas($request);
        if (! $idPetugas) {
            return $this->tanpaPetugas();
        }

        $query = $this->tugasQuery($idPetugas)->with(['items', 'masyarakat', 'pns', 'desa']);

        if ($request->filled('id_desa')) {
            $query->where('id_desa', (int) $request->query('id_desa'));
        }

        $tasks = $query->orderBy('id')->get()
            ->map(fn ($t) => $this->formatTugas($t))
            ->sortBy(fn ($t) => ['pending' => 0, 'tidak_ada' => 1, 'selesai' => 2][$t['status']] ?? 0)
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Berhasil mengambil data tugas B3',
            'data'    => $tasks,
        ], 200);
    }

    /** GET /petugas/b3-ringkasan?id_petugas=.. (kartu "Penjemputan B3 Hari Ini") */
    public function getRingkasanB3(Request $request)
    {
        $idPetugas = $this->idPetugas($request);
        if (! $idPetugas) {
            return $this->tanpaPetugas();
        }

        $tugas = $this->tugasQuery($idPetugas)->with('desa.kecamatan')->get();

        return response()->json([
            'success' => true,
            'data'    => [
                'dijemput'    => $tugas->whereIn('status', self::SUDAH_DITANGANI)->count(),
                'tidak_ada' => $tugas->where('status', B3Pendaftaran::TIDAK_ADA_DI_TEMPAT)->count(),
                'total_warga' => $tugas->count(),
                'total_berat' => round((float) $tugas->sum('est_berat'), 1),
                'wilayah'     => $this->namaWilayah($tugas),
            ],
        ], 200);
    }

    /** GET /petugas/b3-rute?id_petugas=.. */
    public function getRuteDesa(Request $request)
    {
        $idPetugas = $this->idPetugas($request);
        if (! $idPetugas) {
            return $this->tanpaPetugas();
        }

        $tugas = $this->tugasQuery($idPetugas)->with(['desa.kecamatan', 'periode'])->get();

        $listDesa = $tugas->groupBy('id_desa')->map(function ($grup) {
            $total    = $grup->count();
            $dijemput = $grup->whereIn('status', self::SUDAH_DITANGANI)->count();
            $tidakAda = $grup->where('status', B3Pendaftaran::TIDAK_ADA_DI_TEMPAT)->count();

            return [
                'id_desa'          => $grup->first()->id_desa,
                'nama_desa'        => $grup->first()->nama_desa,
                'total_warga_desa' => $total,
                'dijemput_desa'    => $dijemput,
                'tidak_ada_desa'   => $tidakAda,
                'est_berat_desa'   => round((float) $grup->sum('est_berat'), 1),
                'est_liter_desa'   => round((float) $grup->sum('est_liter'), 1),
                'status_rute' => ($total > 0 && ($dijemput + $tidakAda) >= $total) ? 'Selesai' : 'Dijadwalkan',
            ];
        })->sortBy('nama_desa')->values();

        return response()->json([
            'success' => true,
            'data'    => [
                'wilayah'     => $this->namaWilayah($tugas),
                'total_warga' => $tugas->count(),
                'total_berat' => round((float) $tugas->sum('est_berat'), 1),
                'total_liter' => round((float) $tugas->sum('est_liter'), 1),
                'dijemput'    => $tugas->whereIn('status', self::SUDAH_DITANGANI)->count(),
                'bisa_dijemput' => $tugas->contains(fn ($t) => (bool) $t->periode?->bisaDijemput()),
                'mulai_jemput'  => $tugas->map(fn ($t) => $t->periode?->tgl_tutup?->copy()->addDay())
                    ->filter()
                    ->min()
                    ?->format('d-m-Y'),
                'jadwal_jemput' => $tugas->map(fn ($t) => $t->periode?->tgl_jemput?->toDateString())->filter()->min(),
                // true jika minimal satu periode di rute ini sudah ditutup
                'bisa_dijemput' => $tugas->contains(fn ($t) => (bool) $t->periode?->bisaDijemput()),
                // sehari setelah tanggal tutup paling awal
                'mulai_jemput'  => $tugas->map(fn ($t) => $t->periode?->tgl_tutup?->copy()->addDay())
                    ->filter()
                    ->min()
                    ?->format('d-m-Y'),
                'list_desa'   => $listDesa,
            ],
        ], 200);
    }

    /**
     * PUT|POST /petugas/b3-tasks/{id}/status
     * Body (JSON atau multipart/form-data):
     *   id_petugas, status=selesai, berat_dijemput (atau est_berat, kompatibilitas), catatan_verifikasi,
     *   items = [{id, jumlah}, ...]  jumlah aktual per jenis (di multipart dikirim sebagai string JSON),
     *   foto  = file gambar bukti penjemputan (opsional di API; diwajibkan di aplikasi).
     * Hasil: status -> selesai. B3 tidak melalui verifikasi saldo bank sampah.
     * Rute POST disediakan karena PHP tidak membaca multipart pada method PUT.
     */
    public function updateStatus(Request $request, $id)
    {
        $idPetugas = $this->idPetugas($request);
        if (! $idPetugas) {
            return $this->tanpaPetugas();
        }

        $items = $request->input('items');
        if (is_string($items)) {
            $decoded = json_decode($items, true);
            $items = is_array($decoded) ? $decoded : $items; // string rusak -> gagal validasi 'array'
        }

        $input = [
            'status'  => $request->input('status', 'selesai'),
            // Flutter lama mengirim berat aktual lewat field est_berat
            'berat'   => $request->input('berat_dijemput', $request->input('est_berat')),
            'liter'   => $request->input('liter_dijemput'),
            'catatan' => $request->input('catatan_verifikasi'),
            'items'   => $items,
            'foto'    => $request->file('foto'),
        ];

        $validator = Validator::make($input, [
            'status'         => ['in:selesai'],
            'berat'          => ['nullable', 'numeric', 'gte:0', 'max:99999'],
            'liter'          => ['nullable', 'numeric', 'gte:0', 'max:99999'],
            'catatan'        => ['nullable', 'string', 'max:500'],
            'items'          => ['nullable', 'array'],
            'items.*.id'     => ['required', 'integer'],
            'items.*.jumlah' => ['required', 'numeric', 'min:0', 'max:99999'],
            'foto'           => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'status.in'          => 'Status tidak valid.',
            'berat.required'     => 'Berat aktual wajib diisi.',
            'berat.numeric'      => 'Berat aktual harus berupa angka.',
            'berat.gt'           => 'Berat aktual harus lebih dari 0.',
            'catatan.max'        => 'Catatan maksimal 500 karakter.',
            'items.array'        => 'Format jumlah per jenis tidak valid.',
            'items.required'     => 'Jumlah aktual per jenis wajib diisi.',
            'items.*.jumlah.*'   => 'Jumlah per jenis harus bilangan bulat 0 atau lebih.',
            'items.*.jumlah.*'   => 'Jumlah per jenis harus berupa angka 0 atau lebih.',
            'foto.image'         => 'File bukti harus berupa gambar.',
            'foto.mimes'         => 'Foto bukti harus berformat jpg, jpeg, png, atau webp.',
            'foto.max'           => 'Ukuran foto bukti maksimal 5 MB.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        $hasil = DB::transaction(function () use ($id, $idPetugas, $input, $request) {
            $p = B3Pendaftaran::lockForUpdate()->find($id);

            if (! $p || ! $this->tugasQuery($idPetugas)->whereKey($p->id)->exists()) {
                return ['kode' => 404, 'pesan' => 'Data penjemputan tidak ditemukan.'];
            }

            if (! $p->periode->bisaDijemput()) {
                $mulai = $p->periode->tgl_tutup->copy()->addDay()->format('d-m-Y');

                return [
                    'kode'  => 409,
                    'pesan' => "Periode pendaftaran belum ditutup. Penjemputan bisa dilakukan mulai {$mulai}.",
                ];
            }

            if (in_array($p->status, [B3Pendaftaran::DIVERIFIKASI, B3Pendaftaran::SELESAI], true)) {
                return ['kode' => 409, 'pesan' => 'Data penjemputan sudah selesai dan tidak bisa diubah lagi.'];
            }

            // Jumlah aktual per jenis -> b3_pendaftaran_items.jumlah_petugas
            $baris = collect($input['items'] ?? []);
            if ($baris->isNotEmpty()) {
                $idItem = $baris->pluck('id')->map(fn ($v) => (int) $v)->unique();
                if ($p->items()->whereIn('id', $idItem)->count() !== $idItem->count()) {
                    return ['kode' => 422, 'pesan' => 'Ada jenis barang yang bukan milik pendaftaran ini.'];
                }
                if ($baris->sum(fn ($r) => (float) $r['jumlah']) <= 0) {
                    return ['kode' => 422, 'pesan' => 'Isi jumlah aktual minimal satu jenis.'];
                }
                foreach ($baris as $row) {
                    $p->items()->where('id', (int) $row['id'])->update([
                        'jumlah_petugas' => round((float) $row['jumlah'], 2),
                        'updated_at'     => now(),
                    ]);
                }
            }
            $beratTotal = $input['berat'];
            if ($beratTotal === null || $beratTotal === '') {
                $beratTotal = $p->items()->get()
                    ->where('ukur', 'kg')
                    ->sum(fn ($i) => (float) $i->jumlah_petugas);
            }
            $beratTotal = (float) $beratTotal;
            $literTotal = (float) ($input['liter'] ?? 0);

            $semuaItem  = $p->items()->get();
            $perluKg    = $semuaItem->contains('ukur', 'kg');
            $perluLiter = $semuaItem->contains('ukur', 'liter');
            if (! $perluKg && $perluLiter) {
                $beratTotal = 0.0;
            }
            if (! $perluLiter && $perluKg) {
                $literTotal = 0.0;
            }

            if ($perluKg && $beratTotal <= 0) {
                return ['kode' => 422, 'pesan' => 'Berat aktual (kg) wajib diisi.'];
            }
            if ($perluLiter && $literTotal <= 0) {
                return ['kode' => 422, 'pesan' => 'Volume aktual (liter) wajib diisi.'];
            }
            // Data lama tanpa satuan: cukup salah satu terisi
            if (! $perluKg && ! $perluLiter && $beratTotal <= 0 && $literTotal <= 0) {
                return ['kode' => 422, 'pesan' => 'Isi berat (kg) atau volume (liter) aktual.'];
            }

            // Foto bukti -> public/uploads/b3 (sama seperti folder uploads lain; URL lewat ApiConfig.imageUrl)
            $fotoPath = $p->foto_bukti;
            if ($foto = $request->file('foto')) {
                $nama = 'b3_' . $p->id . '_' . now()->format('YmdHis') . '.' . ($foto->guessExtension() ?: 'jpg');
                $foto->move($this->uploadDir('b3'), $nama);
                if ($p->foto_bukti) {
                    @unlink($this->uploadDir($p->foto_bukti));
                }
                $fotoPath = 'b3/' . $nama;
            }

            // forceFill: tidak bergantung pada $fillable model
            $p->forceFill([
                'status'             => B3Pendaftaran::SELESAI,
                'id_petugas'         => $idPetugas,
                'berat_dijemput'     => $beratTotal,
                'liter_dijemput'     => $literTotal > 0 ? $literTotal : null,
                'tgl_dijemput'       => now(),
                'catatan_verifikasi' => $input['catatan'],
                'foto_bukti'         => $fotoPath,
                'alasan_tidak_ada'  => null,
                'catatan_tidak_ada' => null,
                'tgl_tidak_ada'     => null,
            ])->save();

            return ['kode' => 200, 'data' => $p->fresh(['items', 'masyarakat', 'pns', 'desa'])];
        });

        if ($hasil['kode'] !== 200) {
            return response()->json(['success' => false, 'message' => $hasil['pesan']], $hasil['kode']);
        }
        
        $pend = $hasil['data'];
        app(\App\Services\NotificationService::class)->sendB3(
            $pend->masyarakat ?? $pend->pns,
            '📦 Limbah B3 Sudah Dijemput',
            'Limbah B3 Anda sudah dijemput petugas. Pendaftaran B3 telah selesai.',
            'b3_dijemput',
            $pend->id
        );

        return response()->json([
            'success' => true,
            'message' => 'Status penjemputan berhasil diperbarui',
            'data'    => $this->formatTugas($hasil['data']),
        ], 200);
    }

    /**
     * GET /petugas/b3-riwayat?id_petugas=..
     * Semua penjemputan yang pernah dikerjakan petugas ini (termasuk periode yang sudah selesai),
     * terbaru di atas. Dipakai layar Riwayat.
     */
    /**
 * POST /petugas/b3-tasks/{id}/tidak-ada
 * Body: id_petugas, alasan, catatan (wajib bila alasan = lainnya), foto (opsional)
 */
public function tidakAda(Request $request, $id)
{
    $idPetugas = $this->idPetugas($request);
    if (! $idPetugas) {
        return $this->tanpaPetugas();
    }

    $validator = Validator::make($request->all(), [
        'alasan'  => ['required', 'string', 'in:' . implode(',', array_keys(B3Pendaftaran::ALASAN_TIDAK_ADA))],
        'catatan' => ['nullable', 'string', 'max:500', 'required_if:alasan,lainnya'],
        'foto'    => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
    ], [
        'alasan.required'     => 'Alasan wajib dipilih.',
        'alasan.in'           => 'Alasan tidak valid.',
        'catatan.required_if' => 'Catatan wajib diisi jika alasannya "Lainnya".',
        'catatan.max'         => 'Catatan maksimal 500 karakter.',
        'foto.image'          => 'File bukti harus berupa gambar.',
        'foto.mimes'          => 'Foto bukti harus berformat jpg, jpeg, png, atau webp.',
        'foto.max'            => 'Ukuran foto bukti maksimal 5 MB.',
    ]);

    if ($validator->fails()) {
        return response()->json([
            'success' => false,
            'message' => $validator->errors()->first(),
            'errors'  => $validator->errors(),
        ], 422);
    }

    $hasil = DB::transaction(function () use ($id, $idPetugas, $request) {
        $p = B3Pendaftaran::lockForUpdate()->find($id);

        if (! $p || ! $this->tugasQuery($idPetugas)->whereKey($p->id)->exists()) {
            return ['kode' => 404, 'pesan' => 'Data penjemputan tidak ditemukan.'];
        }

        $boleh = [
            B3Pendaftaran::TERDAFTAR,
            B3Pendaftaran::DIJADWALKAN,
            B3Pendaftaran::TIDAK_ADA_DI_TEMPAT,
        ];
        if (! in_array($p->status, $boleh, true)) {
            return ['kode' => 409, 'pesan' => 'Data sudah dijemput atau diproses admin, tidak bisa ditandai tidak ada.'];
        }

        $fotoPath = $p->foto_bukti;
        if ($foto = $request->file('foto')) {
            $nama = 'b3_' . $p->id . '_tidakada_' . now()->format('YmdHis') . '.' . ($foto->guessExtension() ?: 'jpg');
            $foto->move($this->uploadDir('b3'), $nama);
            if ($p->foto_bukti) {
                @unlink($this->uploadDir($p->foto_bukti));
            }
            $fotoPath = 'b3/' . $nama;
        }

        $p->forceFill([
            'status'            => B3Pendaftaran::TIDAK_ADA_DI_TEMPAT,
            'id_petugas'        => $idPetugas,
            'alasan_tidak_ada'  => $request->input('alasan'),
            'catatan_tidak_ada' => $request->filled('catatan') ? trim($request->input('catatan')) : null,
            'tgl_tidak_ada'     => now(),
            'foto_bukti'        => $fotoPath,
        ])->save();

        return ['kode' => 200, 'data' => $p->fresh(['items', 'masyarakat', 'pns', 'desa'])];
    });

    if ($hasil['kode'] !== 200) {
        return response()->json(['success' => false, 'message' => $hasil['pesan']], $hasil['kode']);
    }

    $pend = $hasil['data'];
    app(\App\Services\NotificationService::class)->sendB3(
        $pend->masyarakat ?? $pend->pns,
        '⚠️ Petugas Tidak Menemukan Anda',
        'Petugas tidak menemukan Anda di lokasi (' . $pend->alasan_tidak_ada . '). Hubungi admin desa untuk penjadwalan ulang.',
        'b3_tidak_ada',
        $pend->id
    );

    return response()->json([
        'success' => true,
        'message' => 'Berhasil ditandai tidak ada di tempat',
        'data'    => $this->formatTugas($hasil['data']),
    ], 200);
    }
    public function riwayat(Request $request)
    {
        $idPetugas = $this->idPetugas($request);
        if (! $idPetugas) {
            return $this->tanpaPetugas();
        }

        $data = B3Pendaftaran::query()
            ->where('id_petugas', $idPetugas)
            ->whereIn('status', self::SUDAH_DITANGANI)
            ->with(['items', 'masyarakat', 'pns', 'desa'])
            ->orderByDesc('tgl_dijemput')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn ($t) => $this->formatTugas($t))
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Berhasil mengambil riwayat penjemputan B3',
            'data'    => $data,
        ], 200);
    }

    /**
     * GET /petugas/b3-muatan?id_petugas=.. (layar Ringkasan Muatan)
     * Hanya menghitung pendaftaran yang sudah ditangani, termasuk total berat dan volume aktual.
     */
    public function getMuatan(Request $request)
    {
        $idPetugas = $this->idPetugas($request);
        if (! $idPetugas) {
            return $this->tanpaPetugas();
        }

        $tugas   = $this->tugasQuery($idPetugas)->with('items')->get();
        $selesai = $tugas->whereIn('status', self::SUDAH_DITANGANI);

        $perJenis = $selesai
            ->flatMap(fn ($t) => $t->items->map(fn ($i) => [
                'jenis'  => $i->jenis_b3,
                'id'     => $t->id,
                'jumlah' => (float) ($i->jumlah_petugas ?? $i->jumlah),
            ]))
            ->groupBy('jenis')
            ->map(fn ($g, $jenis) => [
                'jenis'  => $jenis,
                'warga'  => $g->pluck('id')->unique()->count(),
                'jumlah' => $g->sum('jumlah'),
            ])
            ->values();

        return response()->json([
            'success' => true,
            'data'    => [
                'dijemput'     => $selesai->count(),
                'total_warga'  => $tugas->count(),
                'berat_aktual' => round((float) $selesai->sum(fn ($t) => (float) $t->berat_dijemput), 1),
                'liter_aktual' => round((float) $selesai->sum(fn ($t) => (float) $t->liter_dijemput), 1),
                'muatan'       => $perJenis,
            ],
        ], 200);
    }

    /**
     * POST /petugas/b3-rute/selesai  (tombol "Selesaikan Rute")
     * Ditolak selama masih ada warga yang belum dijemput. Periode ditandai selesai
     * (selesai_at) hanya jika tidak ada lagi pendaftaran terdaftar/dijadwalkan di periode itu
     * dan masa pendaftarannya sudah ditutup. Periode kosong tetap bisa diselesaikan oleh
     * petugas yang ditugaskan setelah masa pendaftaran ditutup.
     */
    public function selesaikanRute(Request $request)
    {
        $idPetugas = $this->idPetugas($request);
        if (! $idPetugas) {
            return $this->tanpaPetugas();
        }

        $tugas = $this->tugasQuery($idPetugas)->get();
        $today = Carbon::today()->toDateString();
        $periodeKosong = B3Periode::query()
            ->where('id_petugas', $idPetugas)
            ->whereNull('selesai_at')
            ->whereDate('tgl_tutup', '<=', $today)
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('b3_pendaftarans')
                    ->whereColumn('b3_pendaftarans.id_periode', 'b3_periode.id_periode');
            })
            ->pluck('id_periode');

        if ($tugas->isEmpty() && $periodeKosong->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'Tidak ada rute aktif.'], 422);
        }

        $sisa = $tugas->whereNotIn('status', self::SUDAH_DITANGANI)->count();
        if ($sisa > 0) {
            return response()->json([
                'success' => false,
                'message' => "Masih ada {$sisa} warga yang belum dijemput atau ditandai tidak ada.",
            ], 409);
        }

        $idPeriodeList = $tugas->pluck('id_periode')->merge($periodeKosong)->unique();
        foreach ($idPeriodeList as $idPeriode) {
            $masihAda = B3Pendaftaran::where('id_periode', $idPeriode)
                ->whereIn('status', [B3Pendaftaran::TERDAFTAR, B3Pendaftaran::DIJADWALKAN])
                ->exists();

            if (! $masihAda) {
                B3Periode::where('id_periode', $idPeriode)
                    ->whereNull('selesai_at')
                    ->whereDate('tgl_tutup', '<=', $today)
                    ->update(['selesai_at' => now()]);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Rute berhasil diselesaikan.',
        ], 200);
    }
}