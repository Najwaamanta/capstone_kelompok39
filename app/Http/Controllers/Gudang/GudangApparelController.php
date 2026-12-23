<?php

namespace App\Http\Controllers\Gudang;

use App\Http\Controllers\Controller;
use App\Models\Apparel;
use App\Models\Material;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class GudangApparelController extends Controller
{
    public function index(): Response
    {
        $apparels = Apparel::with('material')->orderBy('kode')->get();
        $materials = Material::orderBy('nama')->get(['id', 'nama', 'satuan', 'stok']);

        return Inertia::render('Gudang/Apparel', [
            'apparels' => $apparels,
            'materials' => $materials,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'kode' => ['required', 'string', 'max:100', 'unique:apparels,kode'],
            'nama' => ['required', 'string', 'max:255'],
            'material_id' => ['required', 'exists:materials,id'],
            'kebutuhan_per_pcs' => ['required', 'numeric', 'min:0.01'],
        ]);

        $material = Material::findOrFail($validated['material_id']);

        Apparel::create([
            'kode' => strtoupper(trim($validated['kode'])),
            'nama' => $validated['nama'],
            'material_id' => $material->id,
            'bahan' => $material->nama,
            'kebutuhan_per_pcs' => $validated['kebutuhan_per_pcs'],
            'satuan' => $material->satuan,
        ]);

        return redirect()->back()->with('success', 'Data master apparel berhasil ditambahkan.');
    }

    public function update(Request $request, Apparel $apparel)
    {
        $validated = $request->validate([
            'kode' => ['required', 'string', 'max:100', Rule::unique('apparels', 'kode')->ignore($apparel->id)],
            'nama' => ['required', 'string', 'max:255'],
            'material_id' => ['required', 'exists:materials,id'],
            'kebutuhan_per_pcs' => ['required', 'numeric', 'min:0.01'],
        ]);

        $material = Material::findOrFail($validated['material_id']);

        $apparel->update([
            'kode' => strtoupper(trim($validated['kode'])),
            'nama' => $validated['nama'],
            'material_id' => $material->id,
            'bahan' => $material->nama,
            'kebutuhan_per_pcs' => $validated['kebutuhan_per_pcs'],
            'satuan' => $material->satuan,
        ]);

        return redirect()->back()->with('success', 'Data master apparel berhasil diperbarui.');
    }

    public function destroy(Apparel $apparel)
    {
        $apparel->delete();

        return redirect()->back()->with('success', 'Data apparel berhasil dihapus.');
    }
}

