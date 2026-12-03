<?php

namespace App\Http\Controllers\B3;

use App\Http\Controllers\Controller;
use App\Models\B3Pendaftaran;
use App\Models\B3Periode;
use App\Models\Desa;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

/**
 * Tab "Pendaftaran" pada halaman B3: Penjemputan Berperiode.
 */
class B3PendaftaranController extends Controller
{
    public function index(Request $request)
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
            return view('admin.B3.Index', [
                'tab' => 'pendaftaran',
                'pendaftarans' => new LengthAwarePaginator([], 0, 15),
                'desas' => $desas,
                'periodes' => collect(),
                'tabelBelumAda' => true,
            ]);
        }

        $query = B3Pendaftaran::with(['masyarakat', 'pns', 'desa', 'petugas', 'periode.petugas', 'items'])
            ->untukDesa($desaTerkunci);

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

        // Yang perlu ditindaklanjuti tampil paling atas (semua status disebut supaya urutannya pasti)
        $pendaftarans = $query
            ->orderByRaw("FIELD(status, 'terdaftar', 'dijadwalkan', 'tidak_ada_di_tempat', 'menunggu_verifikasi', 'tidak_sesuai', 'diverifikasi', 'selesai')")
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $periodes = Schema::hasTable('b3_periode')
            ? B3Periode::with('petugas')
                ->when($desaTerkunci, fn ($q) => $q->whereHas(
                    'desa',
                    fn ($d) => $d->where('desa.id_desa', $desaTerkunci)
                ))
                ->orderByDesc('tgl_buka')
                ->get()
            : collect();

        return view('admin.B3.Index', compact('pendaftarans', 'desas', 'periodes') + [
            'tab' => 'pendaftaran',
            'tabelBelumAda' => false,
        ]);
    }
}