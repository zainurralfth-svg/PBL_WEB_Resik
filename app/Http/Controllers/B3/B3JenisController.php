<?php

namespace App\Http\Controllers\B3;

use App\Http\Controllers\Controller;
use App\Models\JenisSampah;

/**
 * Jenis B3 (khusus super admin). Tahap 1: hanya tampilan.
 * store / update / destroy menyusul.
 */
class B3JenisController extends Controller
{
    public function index()
    {
        $jenisB3 = JenisSampah::b3()->orderBy('jenis')->get();

        return view('admin.B3.Jenis.Index', compact('jenisB3'));
    }

    public function create()
    {
        return view('admin.B3.Jenis.Form', ['jenis' => null]);
    }

    public function edit($id)
    {
        $jenis = JenisSampah::b3()->findOrFail($id);

        return view('admin.B3.Jenis.Form', compact('jenis'));
    }
}