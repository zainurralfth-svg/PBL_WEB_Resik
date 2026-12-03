<?php

namespace App\Http\Controllers\B3;

use App\Http\Controllers\Controller;
use App\Models\B3PendaftaranItem;
use App\Models\JenisSampah;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * CRUD Jenis B3 (tabel jenis_sampah, kategori = 'b3').
 * Akses dibatasi middleware role:super_admin di routes/web.php.
 * B3 tidak memakai harga, jadi kolom harga diisi 0.
 */
class B3JenisController extends Controller
{
    private const SATUAN = ['Kg', 'Lt', 'Pcs', 'Pack', 'Lusin'];

    public function index()
    {
        $jenisB3 = JenisSampah::where('kategori', 'b3')
            ->orderBy('id_jenis_sampah')
            ->get();

        return view('admin.b3.jenis.index', compact('jenisB3'));
    }

    public function create()
    {
        return view('admin.b3.jenis.create');
    }

    public function store(Request $request)
    {
        $request->merge(['jenis' => trim((string) $request->input('jenis'))]);

        $data = $request->validate([
            'gambar' => 'nullable|image|mimes:jpg,jpeg,png|max:10240',
            'jenis'  => ['required', 'string', 'max:100',
                Rule::unique('jenis_sampah', 'jenis')->where('kategori', 'b3')],
            'satuan' => ['required', Rule::in(self::SATUAN)],
        ], [
            'jenis.required' => 'Nama jenis B3 wajib diisi.',
            'jenis.unique'   => 'Jenis B3 sudah ada.',
            'satuan.required' => 'Satuan wajib dipilih.',
            'satuan.in'      => 'Satuan tidak valid.',
            'gambar.image'   => 'File harus berupa gambar.',
            'gambar.mimes'   => 'Gambar harus berformat JPG, JPEG, atau PNG.',
            'gambar.max'     => 'Ukuran gambar maksimal 10 MB.',
        ]);

        $data['kategori'] = 'b3';
        $data['harga'] = 0;
        $data['aktif'] = 1;

        if ($request->hasFile('gambar')) {
            $data['gambar'] = $this->simpanGambar($request->file('gambar'));
        }

        JenisSampah::create($data);

        return redirect()->route('admin.b3.jenis.index')
            ->with('success', 'Jenis B3 berhasil ditambahkan!');
    }

    public function edit($id)
    {
        $jenisSampah = JenisSampah::where('kategori', 'b3')->findOrFail($id);

        return view('admin.b3.jenis.edit', compact('jenisSampah'));
    }

    public function update(Request $request, $id)
    {
        $item = JenisSampah::where('kategori', 'b3')->findOrFail($id);

        $request->merge(['jenis' => trim((string) $request->input('jenis'))]);

        $data = $request->validate([
            'gambar' => 'nullable|image|mimes:jpg,jpeg,png|max:10240',
            'jenis'  => ['required', 'string', 'max:100',
                Rule::unique('jenis_sampah', 'jenis')
                    ->where('kategori', 'b3')
                    ->ignore($item->id_jenis_sampah, 'id_jenis_sampah')],
            'satuan' => ['required', Rule::in(self::SATUAN)],
            'aktif'  => 'required|in:0,1',
        ], [
            'jenis.required' => 'Nama jenis B3 wajib diisi.',
            'jenis.unique'   => 'Jenis B3 sudah ada.',
            'satuan.in'      => 'Satuan tidak valid.',
        ]);

        if ($request->input('remove_current_image') == '1') {
            $this->hapusGambar($item->gambar);
            $data['gambar'] = null;
        }

        if ($request->hasFile('gambar')) {
            $this->hapusGambar($item->gambar);
            $data['gambar'] = $this->simpanGambar($request->file('gambar'));
        } elseif (!array_key_exists('gambar', $data)) {
            unset($data['gambar']); // jangan menimpa gambar lama dengan null
        }

        $item->update($data);

        return redirect()->route('admin.b3.jenis.index')
            ->with('success', 'Jenis B3 berhasil diperbarui!');
    }

    public function destroy($id)
    {
        $item = JenisSampah::where('kategori', 'b3')->findOrFail($id);

        // Cek dulu sebelum menghapus file gambar apa pun
        if (B3PendaftaranItem::where('jenis_b3', $item->jenis)->exists()) {
            return redirect()->route('admin.b3.jenis.index')
                ->with('error', 'Jenis B3 ini sudah dipakai pendaftaran. Nonaktifkan saja, jangan dihapus.');
        }

        $this->hapusGambar($item->gambar);
        $item->delete();

        return redirect()->route('admin.b3.jenis.index')
            ->with('success', 'Jenis B3 berhasil dihapus!');
    }

    private function simpanGambar($file): string
    {
        $nama = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
        $tujuan = $this->uploadDir('jenis-sampah');

        if (!file_exists($tujuan)) {
            mkdir($tujuan, 0755, true);
        }

        $file->move($tujuan, $nama);

        return 'jenis-sampah/' . $nama;
    }

    private function hapusGambar(?string $path): void
    {
        if (!$path) {
            return;
        }

        $file = $this->uploadDir($path);

        if (file_exists($file)) {
            @unlink($file);
        }
    }
}