<?php

namespace App\Http\Controllers\B3;

use App\Http\Controllers\Controller;
use App\Models\B3Pendaftaran;
use App\Models\B3Periode;
use App\Models\Desa;
use App\Models\Petugas;
use App\Exports\B3PendaftaranExport;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;


/**
 * Halaman "Data Penjemputan B3" (halaman sendiri, terpisah dari halaman Periode).
 */
class B3PendaftaranController extends Controller
{
    /**
     * Halaman "Data Penjemputan B3" (halaman sendiri).
     */
    public function index(Request $request)
    {
        return $this->tampilkan($request, 'admin.b3.penjemputan.index', [], false);
    }

    /**
     * Halaman "Pendaftaran" B3 (tab Pendaftaran di samping tab Periode).
     */
    public function pendaftaran(Request $request)
    {
        return $this->tampilkan($request, 'admin.B3.Index', ['tab' => 'pendaftaran'], true);
    }

    private function tampilkan(Request $request, string $view, array $extra = [], bool $hanyaBaru = true)
    {
        /** @var \App\Models\Admin|null $admin */
        $admin = Auth::guard('admin')->user();
        $desaTerkunci = ($admin && $admin->isSubAdminDesa() && $admin->id_desa)
            ? $admin->id_desa
            : null;

        $desas = Desa::when($desaTerkunci, fn ($q) => $q->where('id_desa', $desaTerkunci))
            ->orderBy('nama_desa')
            ->get(['id_desa', 'nama_desa']);

        if (! Schema::hasTable('b3_pendaftarans')) {
            return view($view, $extra + [
                'pendaftarans' => new LengthAwarePaginator([], 0, 15),
                'desas' => $desas,
                'petugasDlh' => collect(),
                'periodes' => collect(),
                'petugasPeriode' => null,
                'tabelBelumAda' => true,
            ]);
        }

        $query = B3Pendaftaran::with(['masyarakat', 'pns', 'desa', 'petugas', 'periode.petugas', 'items'])
            ->untukDesa($desaTerkunci);
            
        $belumDijemput = [B3Pendaftaran::TERDAFTAR, B3Pendaftaran::DIJADWALKAN];

        if ($hanyaBaru) {
            $query->whereIn('status', $belumDijemput);
        } else {
            $query->whereNotIn('status', $belumDijemput);
        }

        $idPeriode = (int) ($request->query('periode_id') ?: $request->query('periode'));
        if ($idPeriode) {
            $query->where('id_periode', $idPeriode);
        }

        if ($request->filled('desa_id')) {
            $query->where('id_desa', $request->query('desa_id'));
        }

        if ($request->filled('q')) {
            $kata = trim($request->query('q'));
            $query->where(function ($q) use ($kata) {
                $q->whereHas('masyarakat', fn ($m) => $m->where('nama', 'like', "%{$kata}%"))
                  ->orWhereHas('pns', fn ($m) => $m->where('nama', 'like', "%{$kata}%"))
                  ->orWhereHas('desa', fn ($d) => $d->where('nama_desa', 'like', "%{$kata}%"));
            });
        }

        $pendaftarans = $query
            ->orderByRaw("FIELD(status, 'terdaftar', 'dijadwalkan', 'tidak_ada_di_tempat', 'menunggu_verifikasi', 'tidak_sesuai', 'diverifikasi', 'selesai')")
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $petugasDlh = Petugas::orderBy('nama_lengkap')
            ->get(['id_petugas', 'nama_lengkap']);

        // Daftar periode untuk dropdown filter (sub admin desa hanya periode yang mencakup desanya)
        $periodes = collect();
        if (Schema::hasTable((new B3Periode)->getTable())) {
            $periodes = B3Periode::with('petugas')
                ->when($desaTerkunci, fn ($q) => $q->whereHas('desa', fn ($d) => $d->where('desa.id_desa', $desaTerkunci)))
                ->orderByDesc('tgl_buka')
                ->get();
        }

        // Petugas milik periode yang sedang difilter (dipakai tombol "Tugaskan" agar terisi otomatis)
        $petugasPeriode = $idPeriode
            ? optional($periodes->firstWhere('id_periode', $idPeriode))->petugas
            : null;

        return view($view, $extra + compact('pendaftarans', 'desas', 'petugasDlh', 'periodes', 'petugasPeriode') + [
            'tabelBelumAda' => false,
        ]);
    }

        /**
     * Export Excel. ?daftar=penjemputan -> Data Penjemputan; selain itu -> Pendaftaran.
     * Filter periode_id, desa_id, q mengikuti halaman.
     */
    public function export(Request $request)
    {
        /** @var \App\Models\Admin|null $admin */
        $admin = Auth::guard('admin')->user();
        $desaTerkunci = ($admin && $admin->isSubAdminDesa() && $admin->id_desa)
            ? $admin->id_desa
            : null;

            $belumDijemput = [B3Pendaftaran::TERDAFTAR, B3Pendaftaran::DIJADWALKAN];

        $query = B3Pendaftaran::with(['masyarakat', 'pns', 'desa', 'petugas', 'periode.petugas', 'items'])
            ->untukDesa($desaTerkunci)
            ->whereNotIn('status', $belumDijemput);

        if ($request->filled('periode_id')) {
            $query->where('id_periode', (int) $request->query('periode_id'));
        }
        if ($request->filled('desa_id')) {
            $query->where('id_desa', $request->query('desa_id'));
        }
        if ($request->filled('q')) {
            $kata = trim($request->query('q'));
            $query->where(function ($q) use ($kata) {
                $q->whereHas('masyarakat', fn ($m) => $m->where('nama', 'like', "%{$kata}%"))
                  ->orWhereHas('pns', fn ($m) => $m->where('nama', 'like', "%{$kata}%"))
                  ->orWhereHas('desa', fn ($d) => $d->where('nama_desa', 'like', "%{$kata}%"));
            });
        }

        $nama = 'data-penjemputan-b3-' . now()->format('Ymd-His') . '.xlsx';

        return Excel::download(new B3PendaftaranExport($query->orderByDesc('id')->get()), $nama);
    }
    public function tugaskan(Request $request, $id)
    {
        $data = $request->validate([
            'id_petugas' => [
                'required',
                'integer',
                Rule::exists('petugas', 'id_petugas'),
            ],
        ]);

        /** @var \App\Models\Admin|null $admin */
        $admin = Auth::guard('admin')->user();

        $berhasil = DB::transaction(function () use ($id, $data, $admin) {
            $pendaftaran = B3Pendaftaran::lockForUpdate()->findOrFail($id);

            if ($admin && $admin->isSubAdminDesa() && $admin->id_desa != $pendaftaran->id_desa) {
                abort(403, 'Pendaftaran ini bukan di desa Anda.');
            }

            if ($pendaftaran->status !== B3Pendaftaran::TERDAFTAR) {
                return false;
            }

            $pendaftaran->update([
                'id_petugas' => $data['id_petugas'],
                'status' => B3Pendaftaran::DIJADWALKAN,
            ]);

            return true;
        });

        if (! $berhasil) {
            return back()->with('error', 'Pendaftaran ini sudah ditugaskan sebelumnya.');
        }

        return back()->with('success', 'Petugas berhasil ditugaskan.');
    }
}
