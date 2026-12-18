<?php

namespace App\Http\Controllers\BankSampah;

use App\Services\FirebaseService;
use App\Models\Admin;
use App\Http\Controllers\Controller;
use App\Models\Penarikan;
use App\Models\Masyarakat;
use App\Models\Pns;
use App\Models\Kecamatan;
use App\Models\Desa;
use App\Models\Dinas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\PenarikanExport;
use App\Events\NewWithdrawalRequest;
use Illuminate\Support\Facades\Log;

class PenarikanController extends Controller
{
    /**
     * Tampilkan daftar penarikan (Admin)
     */

    public function index(Request $request)  // ✅ Pastikan ada $request
    {
        // ✅ TAMBAHKAN 'pns.desa.kecamatan' agar bisa ambil nama desa/kecamatan PNS
        $query = Penarikan::with(['masyarakat.desa.kecamatan', 'pns.dinas', 'pns.desa.kecamatan']);

        // ✅ FILTER OTOMATIS UNTUK SUB ADMIN DESA (null = super admin, melihat semua)
        $admin = $this->subAdminDesa();
        if ($admin) {
            $query->where(function ($q) use ($admin) {
                $q->whereHas('masyarakat.desa', function ($sub) use ($admin) {
                    $sub->where('id_desa', $admin->id_desa);
                })
                    ->orWhereHas('pns.desa', function ($sub) use ($admin) {
                        $sub->where('id_desa', $admin->id_desa);
                    });
            });
        }

        // ✅ LANGKAH 2: ➕ TAMBAH FILTER DI SINI (setelah $query, sebelum paginate)
        if ($request->filled('bulan')) {
            $query->whereMonth('tanggal_penarikan', $request->bulan);
        }
        if ($request->filled('tahun')) {
            $query->whereYear('tanggal_penarikan', $request->tahun);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Filter Kecamatan
        if ($request->filled('kecamatan_id')) {
            $query->where(function ($q) use ($request) {
                $q->whereHas('masyarakat.desa', function ($sub) use ($request) {
                    $sub->where('id_kecamatan', $request->kecamatan_id);
                })->orWhereHas('pns.desa', function ($sub) use ($request) {
                    $sub->where('id_kecamatan', $request->kecamatan_id);
                });
            });
        }

        // Filter Desa
        if ($request->filled('desa_id')) {
            $query->where(function ($q) use ($request) {
                $q->whereHas('masyarakat.desa', function ($sub) use ($request) {
                    $sub->where('id_desa', $request->desa_id);
                })->orWhereHas('pns.desa', function ($sub) use ($request) {
                    $sub->where('id_desa', $request->desa_id);
                });
            });
        }

        // Filter Dinas (untuk PNS)
        if ($request->filled('dinas_id')) {
            $query->whereHas('pns', function ($q) use ($request) {
                $q->where('id_dinas', $request->dinas_id);
            });
        }

        // ✅ LANGKAH 3: Baru paginate setelah filter
        $penarikans = $query->orderBy('tanggal_penarikan', 'desc')->paginate(15)->withQueryString();

        // ✅ LANGKAH 4: ➕ Ambil tahun list (sebelum return)
        $tahunList = collect(range(date('Y') - 5, date('Y') + 5));

        // Data untuk filter wilayah
        $kecamatans = Kecamatan::orderBy('nama_kecamatan')->get();
        $desas = collect();
        if ($request->filled('kecamatan_id')) {
            $desas = Desa::where('id_kecamatan', $request->kecamatan_id)
                ->orderBy('nama_desa')
                ->get();
        }

        // Data untuk filter dinas
        $dinasList = Dinas::orderBy('nama_dinas')->get();

        // ✅(UNTUK NAMA USER DAN PEKERJAAN)
        foreach ($penarikans as $penarikan) {
            if ($penarikan->id_masyarakat) {
                $penarikan->nama_user = $penarikan->masyarakat->nama ?? 'Unknown';
                // Ambil kecamatan dan desa
                $penarikan->kecamatan = $penarikan->masyarakat->desa->kecamatan->nama_kecamatan ?? '-';
                $penarikan->desa = $penarikan->masyarakat->desa->nama_desa ?? '-';
                $penarikan->dinas = null;
            } else {
                $penarikan->nama_user = $penarikan->pns->nama ?? 'Unknown';
                // Ambil dinas
                $penarikan->dinas = $penarikan->pns->dinas->nama_dinas ?? 'ASN/PNS';

                // AMBIL JUGA KECAMATAN DAN DESA UNTUK PNS (karena sekarang PNS punya id_desa)
                $penarikan->kecamatan = $penarikan->pns->desa->kecamatan->nama_kecamatan ?? '-';
                $penarikan->desa = $penarikan->pns->desa->nama_desa ?? '-';
            }

            // TAMBAHKAN NAMA PENERIMA
            $penarikan->nama_penerima = $penarikan->nama_penerima ?? '-';
        }

        // ✅ LANGKAH 5: ➕ Tambah 'tahunList' di compact
        // Info untuk tampilan: sub admin hanya melihat wilayahnya sendiri
        $isSubAdmin = (bool) $admin;
        $namaWilayah = $admin ? $admin->nama_wilayah : null;

        return view('admin.bank-sampah.penarikan.index', compact('penarikans', 'tahunList', 'kecamatans', 'desas', 'dinasList', 'isSubAdmin', 'namaWilayah'));
    }

    /**
     * User ajukan penarikan (Masyarakat/PNS)
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'jumlah_uang'   => 'required|numeric|min:1000',
            'jenis_ewallet' => 'required|string|max:50',
            'nomor_ewallet' => 'required|string|max:50',
        ]);

        // Deteksi user yang login
        $user = Auth::guard('masyarakat')->user() ?? Auth::guard('pns')->user();
        $guard = Auth::guard('masyarakat')->check() ? 'masyarakat' : 'pns';

        $jumlah = $validated['jumlah_uang'];

        // Cek saldo
        if ($user->saldo < $jumlah) {
            return redirect()->back()->with('error', '❌ Saldo tidak mencukupi. Saldo Anda: Rp ' . number_format($user->saldo, 0, ',', '.'));
        }

        DB::beginTransaction();
        try {
            // 1. Potong saldo
            $saldoBaru = $user->saldo - $jumlah;

            if ($guard === 'masyarakat') {
                Masyarakat::where('id_masyarakat', $user->id_masyarakat)->update(['saldo' => $saldoBaru]);
                $idMasyarakat = $user->id_masyarakat;
                $idPns = null;
            } else {
                Pns::where('id_pns', $user->id_pns)->update(['saldo' => $saldoBaru]);
                $idMasyarakat = null;
                $idPns = $user->id_pns;
            }

            // 2. ✅ BUAT PENARIKAN & SIMPAN KE VARIABLE $penarikan
            $penarikan = Penarikan::create([
                'id_masyarakat'     => $idMasyarakat,
                'id_pns'            => $idPns,
                'jumlah_uang'       => $jumlah,
                'jenis_ewallet'     => $validated['jenis_ewallet'],
                'nomor_ewallet'     => $validated['nomor_ewallet'],
                'status'            => 'diproses',
                'tanggal_penarikan' => now(),
            ]);

            Log::info('Penarikan created:', ['id' => $penarikan->id_penarikan]);

            DB::commit();

            $firebase = new FirebaseService();

            $admins = Admin::whereNotNull('fcm_token')->get();

            foreach ($admins as $admin) {

                $firebase->sendNotification(

                    $admin->fcm_token,

                    "Pengajuan Penarikan Baru",

                    $user->nama . " mengajukan penarikan saldo.",

                    [
                        "id" => (string)$penarikan->id_penarikan,
                        "type" => "withdrawal"
                    ]

                );
            }

            Log::info('About to broadcast event...');

            // 3. ✅ BROADCAST EVENT (setelah commit agar data pasti tersimpan)
            event(new NewWithdrawalRequest($penarikan));

            Log::info('Event broadcasted!');

            return redirect()->back()->with('success', '✅ Penarikan berhasil diajukan! Saldo terpotong Rp ' . number_format($jumlah, 0, ',', '.'));
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', '❌ Gagal mengajukan penarikan: ' . $e->getMessage());
        }
    }

    /**
     * Detail penarikan (AJAX)
     */
    public function show($id)
    {
        // TAMBAHKAN 'pns.desa.kecamatan' DI SINI AGAR DATA DIKIRIM KE JS
        $penarikan = Penarikan::with([
            'masyarakat.desa.kecamatan',
            'pns.dinas',
            'pns.desa.kecamatan'
        ])->findOrFail($id);

        // Sub admin hanya boleh melihat penarikan di desanya sendiri
        $this->pastikanDalamWilayah($penarikan);

        $userName = $penarikan->masyarakat->nama ?? $penarikan->pns->nama ?? 'Unknown';

        return response()->json(
            array_merge($penarikan->toArray(), [
                'nama_user' => $userName,
                'id_masyarakat' => $penarikan->id_masyarakat,
                'id_pns' => $penarikan->id_pns,
                'masyarakat' => $penarikan->masyarakat,
                'bukti_transfer_url' => static::uploadUrl($penarikan->bukti_transfer),
                'pns' => $penarikan->pns // Sekarang ini berisi data desa & kecamatan
            ])
        );
    }

    /**
     * Admin update status
     */
    public function updateStatus(Request $request, $id)
    {
        $request->validate([
            'alasan_penolakan' => 'nullable|string|max:255',
            'status' => 'required|in:diproses,berhasil,ditolak',
            'bukti_transfer' => 'nullable|image|mimes:jpg,jpeg,png|max:5120',
        ], [
            'bukti_transfer.image' => 'Bukti transfer harus berupa gambar.',
            'bukti_transfer.mimes' => 'Bukti transfer harus berformat JPG atau PNG.',
            'bukti_transfer.max' => 'Ukuran bukti transfer maksimal 5MB.',
        ]);

        $penarikan = Penarikan::findOrFail($id);

        // Sub admin hanya boleh memproses penarikan di desanya sendiri
        $this->pastikanDalamWilayah($penarikan);
        abort_if(
            $this->subAdminDesa() && ! $this->subAdminBolehUbahStatus(),
            403,
            'Sub admin tidak dapat mengubah status penarikan.'
        );

        $statusBaru = $request->status;

        if ($statusBaru === 'ditolak' && empty($request->alasan_penolakan)) {
            return response()->json([
                'success' => false,
                'message' => '❌ Alasan penolakan wajib diisi!'
            ], 422);
        }

        // Penarikan hanya boleh disetujui jika admin sudah mentransfer dana
        // dan melampirkan bukti transfernya.
        if ($statusBaru === 'berhasil' && ! $request->hasFile('bukti_transfer')) {
            return response()->json([
                'success' => false,
                'message' => '❌ Bukti transfer wajib diunggah sebelum menyetujui penarikan!'
            ], 422);
        }

        $buktiPath = null;   // path file yang disimpan (untuk dibersihkan jika gagal)
        $committed = false;  // true setelah transaksi DB benar-benar sukses

        try {
            $result = DB::transaction(function () use ($id, $statusBaru, $request, &$buktiPath) {
                $penarikan = Penarikan::where('id_penarikan', $id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($penarikan->status === 'ditolak') {
                    return [
                        'success' => false,
                        'message' => 'Penarikan sudah ditolak dan tidak bisa diubah',
                        'code' => 422,
                    ];
                }

                if ($penarikan->status === 'berhasil') {
                    return [
                        'success' => false,
                        'message' => 'Penarikan sudah disetujui dan tidak bisa diubah',
                        'code' => 422,
                    ];
                }

                $message = '🔄 Status diupdate.';

                if ($statusBaru === 'berhasil' && !$penarikan->saldo_dipotong) {
                    if ($penarikan->id_masyarakat) {
                        $model = Masyarakat::class;
                        $ownerColumn = 'id_masyarakat';
                        $ownerId = $penarikan->id_masyarakat;
                    } elseif ($penarikan->id_pns) {
                        $model = Pns::class;
                        $ownerColumn = 'id_pns';
                        $ownerId = $penarikan->id_pns;
                    } else {
                        return [
                            'success' => false,
                            'message' => 'Pemilik penarikan tidak ditemukan',
                            'code' => 422,
                        ];
                    }

                    $user = $model::where($ownerColumn, $ownerId)
                        ->lockForUpdate()
                        ->first();

                    if (!$user) {
                        return [
                            'success' => false,
                            'message' => 'Pengguna penarikan tidak ditemukan',
                            'code' => 404,
                        ];
                    }

                    $pendingAmount = Penarikan::where($ownerColumn, $ownerId)
                        ->where('status', 'diproses')
                        ->where('saldo_dipotong', false)
                        ->where('id_penarikan', '!=', $penarikan->id_penarikan)
                        ->sum('jumlah_uang');
                    $saldoTersedia = (float) $user->saldo - (float) $pendingAmount;

                    if ($saldoTersedia < (float) $penarikan->jumlah_uang) {
                        return [
                            'success' => false,
                            'message' => 'Saldo tidak mencukupi untuk menyetujui penarikan ini',
                            'code' => 422,
                        ];
                    }

                    $user->decrement('saldo', $penarikan->jumlah_uang);
                    $penarikan->saldo_dipotong = true;
                    $message = '✅ Penarikan disetujui, saldo telah dipotong, dan bukti transfer tersimpan.';
                } elseif ($statusBaru === 'ditolak') {
                    if ($penarikan->saldo_dipotong) {
                        if ($penarikan->id_masyarakat) {
                            Masyarakat::where('id_masyarakat', $penarikan->id_masyarakat)
                                ->increment('saldo', $penarikan->jumlah_uang);
                        } elseif ($penarikan->id_pns) {
                            Pns::where('id_pns', $penarikan->id_pns)
                                ->increment('saldo', $penarikan->jumlah_uang);
                        }
                        $penarikan->saldo_dipotong = false;
                        $message = '❌ Penarikan ditolak. Saldo yang sebelumnya dipotong telah dikembalikan.';
                    } else {
                        $message = '❌ Penarikan ditolak. Saldo tidak berubah.';
                    }
                }

                if ($statusBaru === 'berhasil') {
                    $file = $request->file('bukti_transfer');
                    $destination = $this->uploadDir('penarikan/bukti');

                    if (!is_dir($destination)) {
                        mkdir($destination, 0755, true);
                    }

                    $filename = time() . '_bukti_' . $penarikan->id_penarikan
                        . '.' . ($file->guessExtension() ?: 'jpg');
                    $file->move($destination, $filename);

                    $buktiPath = 'penarikan/bukti/' . $filename;
                    $penarikan->bukti_transfer = $buktiPath;
                }

                $penarikan->status = $statusBaru;
                $penarikan->alasan_penolakan = $request->alasan_penolakan;
                $penarikan->updated_by = Auth::id();
                $penarikan->tanggal_disetujui = now();
                $penarikan->save();

                return [
                    'success' => true,
                    'message' => $message,
                    'status_baru' => $statusBaru,
                    'penarikan' => $penarikan,
                ];
            });

            if (!$result['success']) {
                return response()->json([
                    'success' => false,
                    'message' => $result['message'],
                ], $result['code']);
            }

            $committed = true;

            $penarikan = $result['penarikan'];

            $user = $penarikan->masyarakat ?? $penarikan->pns;

            $notification = new \App\Services\NotificationService();

            $tipeUser = $penarikan->id_masyarakat ? 'masyarakat' : 'pns';
            $userId = $penarikan->id_masyarakat ?? $penarikan->id_pns;

            $notification->sendWithdrawalResult(
                $user?->fcm_token,
                $statusBaru,
                $penarikan->jumlah_uang,
                $userId,
                $tipeUser,
                $penarikan->id_penarikan
            );

            return response()->json([
                'success' => true,
                'message' => $result['message'],
                'status_baru' => $result['status_baru']
            ]);
        } catch (\Exception $e) {
            // Transaksi gagal/rollback: jangan tinggalkan file bukti yatim.
            if ($buktiPath && ! $committed) {
                $file = $this->uploadDir('penarikan/bukti') . '/' . basename($buktiPath);
                if (is_file($file)) {
                    @unlink($file);
                }
            }

            Log::error('Gagal update status penarikan', [
                'id_penarikan' => $id,
                'error' => $e->getMessage(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Gagal update status: ' . $e->getMessage()
            ], 500);
        }
    } // ← ✅ updateStatus() DITUTUP DI SINI

    /**
     * ✅ Export to Excel - METHOD TERPISAH
     */
    public function export(Request $request)
    {
        $filter = [];

        if ($request->filled('bulan')) {
            $filter['bulan'] = $request->bulan;
        }
        if ($request->filled('tahun')) {
            $filter['tahun'] = $request->tahun;
        }
        if ($request->filled('status')) {
            $filter['status'] = $request->status;
        }
        if ($request->filled('tipe_filter')) {
            $filter['tipe_filter'] = $request->tipe_filter; // wilayah/dinas
        }
        if ($request->filled('kecamatan_id')) {
            $filter['kecamatan_id'] = $request->kecamatan_id;
        }
        if ($request->filled('desa_id')) {
            $filter['desa_id'] = $request->desa_id;
        }
        if ($request->filled('dinas_id')) {
            $filter['dinas_id'] = $request->dinas_id;
        }
        if ($request->filled('tipe_pengguna')) {
            $filter['tipe_pengguna'] = $request->tipe_pengguna; // semua/masyarakat/pns
        }

        $filename = 'Data_Penarikan_' . date('Y-m-d_His') . '.xlsx';

        return Excel::download(new PenarikanExport($filter), $filename);
    }

    // ───────────────────────── helper wilayah sub admin ─────────────────────────

    /**
     * Sub admin desa yang sedang login. Null untuk super admin.
     * Akun sub admin yang belum punya desa ditolak supaya tidak melihat data semua desa.
     */
    private function subAdminDesa()
    {
        /** @var \App\Models\Admin|null $admin */
        $admin = Auth::guard('admin')->user();

        if ($admin && $admin->isSubAdminDesa()) {
            abort_unless($admin->id_desa, 403, 'Akun sub admin belum dikonfigurasi (desa kosong).');
            return $admin;
        }

        return null;
    }

    /** Tolak (403) kalau penarikan ini bukan milik warga/PNS di desa sub admin. */
    private function pastikanDalamWilayah(Penarikan $penarikan): void
    {
        $subAdmin = $this->subAdminDesa();
        if (! $subAdmin) {
            return;
        }

        $idDesaPemilik = $penarikan->id_masyarakat
            ? optional($penarikan->masyarakat)->id_desa
            : optional($penarikan->pns)->id_desa;

        abort_unless($idDesaPemilik == $subAdmin->id_desa, 403, 'Penarikan ini bukan di wilayah Anda.');
    }

    /** Ubah ke false kalau sub admin hanya boleh MELIHAT (tidak boleh setujui/tolak). */
    private function subAdminBolehUbahStatus(): bool
    {
        return true;
    }
}