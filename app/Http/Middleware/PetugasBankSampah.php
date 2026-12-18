<?php

namespace App\Http\Middleware;

use App\Models\Petugas;
use Closure;
use Illuminate\Http\Request;

class PetugasBankSampah
{
    public function handle(Request $request, Closure $next)
    {
        $petugas = $request->user();

        // Aplikasi mengirim id_petugas di URL atau body
        if (! $petugas instanceof Petugas) {
            $id = $request->route('id_petugas')
                ?? $request->input('id_petugas')
                ?? $request->query('id_petugas');
            $petugas = $id ? Petugas::find($id) : null;
        }
        //batasan akses petugas dlh//
        if (! $petugas || ! $petugas->isBankSampah()) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Fitur setoran hanya untuk petugas bank sampah.',
            ], 403);
        }

        return $next($request);
    }
}