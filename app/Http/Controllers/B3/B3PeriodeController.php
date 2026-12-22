<?php

namespace App\Http\Controllers\B3;

use App\Http\Controllers\Controller;
use App\Models\B3Pendaftaran;
use App\Models\B3Periode;
use App\Models\Kecamatan;
use App\Models\Petugas;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use App\Services\NotificationService;

/**
 * Tab "Periode" pada halaman B3: Penjemputan Berperiode.
 * Tab Pendaftaran ada di B3PendaftaranController.
 *
 * Admin DLH (super admin) boleh membuat periode dan menugaskan petugas.
 * Sub-admin desa hanya melihat periode yang mencakup desanya.
 */
class B3PeriodeController extends Controller
{
    public function index(Request $request)
    {
        $desaTerkunci = $this->desaTerkunci();
        $bisaKelola = $this->bisaKelola();

        $query = B3Periode::with(['desa.kecamatan', 'petugas']);

        if ($desaTerkunci) {
            $query->whereHas('desa', fn ($d) => $d->where('desa.id_desa', $desaTerkunci));
        }

        // Kolom pencarian: cocokkan nama desa atau kecamatan dalam rute
        if ($request->filled('q')) {
            $kata = trim($request->query('q'));
            $query->whereHas('desa', function ($d) use ($kata) {
                $d->where('nama_desa', 'like', "%{$kata}%")
                  ->orWhereHas('kecamatan', fn ($k) => $k->where('nama_kecamatan', 'like', "%{$kata}%"));
            });
        }

        $periodes = $query->orderByDesc('tgl_buka')->get();
        $filter = $request->query('tampil') === 'selesai' ? 'selesai' : 'berjalan';
        $periodes = $periodes->filter(
            fn ($p) => $filter === 'selesai'
                ? $p->status === 'Selesai'
                : $p->status !== 'Selesai'
        )->values();
        $terdaftar = $this->hitungTerdaftar($periodes->pluck('id_periode')->all());

        $kecamatans = collect();
        $petugasDlh = collect();
        if ($bisaKelola) {
            $kecamatans = Kecamatan::with(['desas' => fn ($d) => $d->orderBy('nama_desa')])
                ->orderBy('nama_kecamatan')
                ->get();

            $petugasDlh = Petugas::orderBy('nama_lengkap')
                ->get(['id_petugas', 'nama_lengkap']);
        }

        return view('admin.B3.Index', compact(
            'periodes',
            'terdaftar',
            'kecamatans',
            'petugasDlh',
            'bisaKelola'
            ) + ['tab' => 'periode', 'filter' => $filter]);
    }

    /**
     * Simpan periode baru beserta desa-desa dalam rutenya.
     */
    public function store(Request $request)
    {
        $this->pastikanBolehKelola();

        $data = $request->validate([
            'id_desa'    => ['required', 'array', 'min:1'],
            'id_desa.*'  => ['integer', 'exists:desa,id_desa'],
            'tgl_buka'   => ['required', 'date', 'after_or_equal:today'],
            'tgl_tutup'  => ['required', 'date', 'after_or_equal:tgl_buka'],
            'tgl_jemput' => ['required', 'date', 'after_or_equal:tgl_tutup'],
            'berat_min'  => ['required', 'numeric', 'min:0'],
            'berat_max'  => ['required', 'numeric', 'gte:berat_min'],
            'liter_min'  => ['required', 'numeric', 'min:0'],
            'liter_max'  => ['required', 'numeric', 'gte:liter_min'],
            'id_petugas' => [
                'nullable',
                'integer',
                Rule::exists('petugas', 'id_petugas'),
            ],
        ], [
            'id_desa.required'          => 'Pilih minimal satu desa.',
            'tgl_buka.after_or_equal'   => 'Tanggal buka tidak boleh sebelum hari ini.',
            'tgl_tutup.after_or_equal'  => 'Tanggal tutup tidak boleh sebelum tanggal buka.',
            'tgl_jemput.after_or_equal' => 'Tanggal penjemputan tidak boleh sebelum tanggal tutup.',
            'berat_max.gte'             => 'Berat maksimal tidak boleh lebih kecil dari berat minimal.',
            'liter_max.gte'             => 'Volume maksimal tidak boleh lebih kecil dari volume minimal.',
            'id_petugas.exists'         => 'Petugas yang dipilih tidak ditemukan.',
        ]);

        // Satu desa tidak boleh masuk dua periode yang masa pendaftarannya bertumpuk
        $bentrok = B3Periode::whereNull('selesai_at')
            ->where('tgl_buka', '<=', $data['tgl_tutup'])
            ->where('tgl_tutup', '>=', $data['tgl_buka'])
            ->whereHas('desa', fn ($d) => $d->whereIn('desa.id_desa', $data['id_desa']))
            ->with(['desa' => fn ($d) => $d->whereIn('desa.id_desa', $data['id_desa'])])
            ->first();

        if ($bentrok) {
            return back()->withInput()->with(
                'error',
                'Desa ' . $bentrok->desa->pluck('nama_desa')->join(', ')
                . ' sudah masuk periode lain yang masa pendaftarannya bertumpuk.'
            );
        }

        DB::transaction(function () use ($data) {
            $periode = B3Periode::create([
                'tgl_buka'   => $data['tgl_buka'],
                'tgl_tutup'  => $data['tgl_tutup'],
                'tgl_jemput' => $data['tgl_jemput'],
                'berat_min'  => $data['berat_min'],
                'berat_max'  => $data['berat_max'],
                'liter_min'  => $data['liter_min'],
                'liter_max'  => $data['liter_max'],
                'id_petugas' => $data['id_petugas'] ?? null,
            ]);
            $periode->desa()->sync($data['id_desa']);
        });

        return redirect()
            ->route('admin.b3.periode.index')
            ->with('success', 'Periode berhasil dibuat.');
    }

    /**
     * Ubah tanggal periode (buka, tutup, jemput). Data lain tidak berubah.
     */
    public function update(Request $request, $id)
    {
        $this->pastikanBolehKelola();

        $periode = B3Periode::with('desa')->findOrFail($id);

        if ($periode->selesai_at) {
            return back()->with('error', 'Periode yang sudah selesai tidak bisa diubah.');
        }
        if (in_array($periode->status, ['Ditutup', 'Selesai'], true)) {
            return back()->with('error', 'Periode yang sudah ditutup tidak bisa diubah.');
        }

        $validator = Validator::make($request->all(), [
            'tgl_buka'   => ['required', 'date'],
            'tgl_tutup'  => ['required', 'date', 'after_or_equal:tgl_buka'],
            'tgl_jemput' => ['required', 'date', 'after_or_equal:tgl_tutup'],
        ], [
            'tgl_buka.required'         => 'Tanggal buka wajib diisi.',
            'tgl_tutup.required'        => 'Tanggal tutup wajib diisi.',
            'tgl_jemput.required'       => 'Tanggal penjemputan wajib diisi.',
            'tgl_tutup.after_or_equal'  => 'Tanggal tutup tidak boleh sebelum tanggal buka.',
            'tgl_jemput.after_or_equal' => 'Tanggal penjemputan tidak boleh sebelum tanggal tutup.',
        ]);

        if ($validator->fails()) {
            return back()->with('error', $validator->errors()->first());
        }

        $baru = [
            'tgl_buka'   => Carbon::parse($request->input('tgl_buka'))->toDateString(),
            'tgl_tutup'  => Carbon::parse($request->input('tgl_tutup'))->toDateString(),
            'tgl_jemput' => Carbon::parse($request->input('tgl_jemput'))->toDateString(),
        ];
        $lama = [
            'tgl_buka'   => $periode->tgl_buka->toDateString(),
            'tgl_tutup'  => $periode->tgl_tutup->toDateString(),
            'tgl_jemput' => $periode->tgl_jemput->toDateString(),
        ];
        $hariIni = now()->toDateString();

        if ($baru === $lama) {
            return back()->with('error', 'Tidak ada tanggal yang diubah.');
        }

        // Pendaftaran sudah berjalan: tanggal buka tidak boleh digeser
        if ($lama['tgl_buka'] <= $hariIni && $baru['tgl_buka'] !== $lama['tgl_buka']) {
            return back()->with('error', 'Tanggal buka tidak bisa diubah karena periode sudah dibuka.');
        }

        // Tanggal yang diubah tidak boleh mundur ke masa lalu
        foreach (['tgl_buka', 'tgl_tutup', 'tgl_jemput'] as $kolom) {
            if ($baru[$kolom] !== $lama[$kolom] && $baru[$kolom] < $hariIni) {
                return back()->with('error', 'Tanggal baru tidak boleh sebelum hari ini.');
            }
        }

        // Desa yang sama tidak boleh masuk dua periode dengan masa pendaftaran bertumpuk
        $idDesa = $periode->desa->pluck('id_desa')->all();
        $bentrok = B3Periode::whereNull('selesai_at')
            ->where('id_periode', '!=', $periode->id_periode)
            ->where('tgl_buka', '<', $baru['tgl_tutup'])
            ->where('tgl_tutup', '>', $baru['tgl_buka'])
            ->whereHas('desa', fn ($d) => $d->whereIn('desa.id_desa', $idDesa))
            ->with(['desa' => fn ($d) => $d->whereIn('desa.id_desa', $idDesa)])
            ->first();

        if ($bentrok) {
            return back()->with(
                'error',
                'Desa ' . $bentrok->desa->pluck('nama_desa')->join(', ')
                . ' sudah masuk periode lain yang masa pendaftarannya bertumpuk.'
            );
        }

        $periode->update($baru);

        // TODO: beri tahu warga terdaftar dan petugas kalau tanggal jemput berubah.

        return back()->with('success', 'Tanggal periode berhasil diubah.');
    }

    /**
     * Tugaskan petugas DLH ke satu periode (tombol "Tugaskan" pada tabel).
     */
    public function tugaskan(Request $request, $id)
    {
        $this->pastikanBolehKelola();

        $data = $request->validate([
            'id_petugas' => [
                'required',
                'integer',
                Rule::exists('petugas', 'id_petugas'),
            ],
        ]);

        $berhasil = DB::transaction(function () use ($id, $data) {
            $periode = B3Periode::lockForUpdate()->findOrFail($id);
            if ($periode->id_petugas) {
                return false;
            }

            $periode->update(['id_petugas' => $data['id_petugas']]);

            B3Pendaftaran::where('id_periode', $periode->id_periode)
                ->whereIn('status', [B3Pendaftaran::TERDAFTAR, B3Pendaftaran::DIJADWALKAN])
                ->update([
                    'id_petugas' => null,
                    'status' => B3Pendaftaran::DIJADWALKAN,
                    'tgl_dijadwalkan' => now(),
                ]);

            return true;
        });

        if (! $berhasil) {
            return back()->with('error', 'Periode ini sudah punya petugas.');
        }

                $notif = app(NotificationService::class);
        $periode = B3Periode::find($id);
        $tgl = $periode && $periode->tgl_jemput
            ? $periode->tgl_jemput->locale('id')->translatedFormat('j F Y')
            : 'jadwal yang ditentukan';

        // 1) Petugas yang ditugaskan
        $jumlah = B3Pendaftaran::where('id_periode', $id)
            ->where('status', B3Pendaftaran::DIJADWALKAN)->count();

        $notif->sendB3(
            Petugas::find($data['id_petugas']),
            '🚛 Tugas Penjemputan B3 Baru',
            'Anda ditugaskan menjemput limbah B3 pada ' . $tgl . ' (' . $jumlah . ' pendaftaran). Buka menu B3 untuk melihat rute.',
            'b3_ditugaskan'
        );

        // 2) Setiap warga yang sudah mendaftar di periode ini
        B3Pendaftaran::with(['masyarakat', 'pns'])
            ->where('id_periode', $id)
            ->where('status', B3Pendaftaran::DIJADWALKAN)
            ->get()
            ->each(function ($p) use ($notif, $tgl) {
                $notif->sendB3(
                    $p->masyarakat ?? $p->pns,
                    '📅 Penjemputan B3 Dijadwalkan',
                    'Limbah B3 Anda dijadwalkan dijemput pada ' . $tgl . '. Mohon siapkan limbah di lokasi.',
                    'b3_dijadwalkan',
                    $p->id
                );
            });

        return back()->with('success', 'Petugas berhasil ditugaskan.');
    }

    // ---------------------------------------------------------------- helper

    /** id_desa milik sub-admin desa; null untuk admin DLH (melihat semua desa). */
    private function desaTerkunci()
    {
        /** @var \App\Models\Admin|null $admin */
        $admin = Auth::guard('admin')->user();

        return ($admin && $admin->isSubAdminDesa() && $admin->id_desa) ? $admin->id_desa : null;
    }

    /** Hanya admin DLH yang boleh membuat periode / menugaskan petugas. */
    private function bisaKelola(): bool
    {
        /** @var \App\Models\Admin|null $admin */
        $admin = Auth::guard('admin')->user();

        return ! ($admin && $admin->isSubAdminDesa());
    }

    private function pastikanBolehKelola(): void
    {
        abort_unless($this->bisaKelola(), 403, 'Hanya admin DLH yang dapat mengelola periode.');
    }

    /**
     * Jumlah pendaftar per periode per desa: [id_periode => [id_desa => jumlah]].
     * Dijaga Schema::hasTable supaya halaman tetap terbuka walau tabel pendaftaran belum dimigrasi.
     */
    private function hitungTerdaftar(array $idPeriode): array
    {
        $tabel = (new B3Pendaftaran)->getTable();

        if (empty($idPeriode) || ! Schema::hasTable($tabel)) {
            return [];
        }

        $hasil = [];
        $rows = B3Pendaftaran::query()
            ->selectRaw('id_periode, id_desa, COUNT(*) as jumlah')
            ->whereIn('id_periode', $idPeriode)
            ->groupBy('id_periode', 'id_desa')
            ->get();

        foreach ($rows as $r) {
            $hasil[$r->id_periode][$r->id_desa] = (int) $r->jumlah;
        }

        return $hasil;
    }
}