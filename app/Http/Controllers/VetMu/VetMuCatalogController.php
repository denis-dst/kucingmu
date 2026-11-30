<?php

namespace App\Http\Controllers\VetMu;

use App\Http\Controllers\Controller;
use App\Http\Controllers\VetMu\Concerns\ResolvesVetClinic;
use App\Models\Medicine;
use App\Models\VetMu\VetMedicine;
use App\Models\VetMu\VetService;
use Illuminate\Http\Request;

class VetMuCatalogController extends Controller
{
    use ResolvesVetClinic;

    public function services(Request $request)
    {
        $clinic = $this->clinic($request);
        $services = VetService::where('clinic_id', $clinic->id)
            ->orderBy('category')
            ->orderBy('name')
            ->get();
        $categories = VetService::CATEGORIES;

        return view('vetmu.catalog.services', compact('clinic', 'services', 'categories'));
    }

    public function storeService(Request $request)
    {
        $clinic = $this->clinic($request);

        $data = $request->validate([
            'code' => 'nullable|string|max:40',
            'name' => 'required|string|max:150',
            'category' => 'required|in:' . implode(',', array_keys(VetService::CATEGORIES)),
            'price' => 'required|numeric|min:0',
            'unit' => 'required|string|max:30',
            'description' => 'nullable|string|max:500',
        ]);

        VetService::create([
            'clinic_id' => $clinic->id,
            'code' => $data['code'] ?? null,
            'name' => $data['name'],
            'category' => $data['category'],
            'price' => $data['price'],
            'unit' => $data['unit'],
            'description' => $data['description'] ?? null,
            'is_active' => true,
        ]);

        return redirect()->route('vetmu.services.index')->with('success', "Layanan '{$data['name']}' berhasil ditambahkan.");
    }

    public function updateService(Request $request, VetService $service)
    {
        $clinic = $this->clinic($request);
        if ((int) $service->clinic_id !== (int) $clinic->id) {
            abort(403);
        }

        $data = $request->validate([
            'code' => 'nullable|string|max:40',
            'name' => 'required|string|max:150',
            'category' => 'required|in:' . implode(',', array_keys(VetService::CATEGORIES)),
            'price' => 'required|numeric|min:0',
            'unit' => 'required|string|max:30',
            'description' => 'nullable|string|max:500',
            'is_active' => 'nullable|boolean',
        ]);

        $service->update([
            'code' => $data['code'] ?? null,
            'name' => $data['name'],
            'category' => $data['category'],
            'price' => $data['price'],
            'unit' => $data['unit'],
            'description' => $data['description'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('vetmu.services.index')->with('success', "Tarif layanan '{$service->name}' diperbarui.");
    }

    public function destroyService(Request $request, VetService $service)
    {
        $clinic = $this->clinic($request);
        if ((int) $service->clinic_id !== (int) $clinic->id) {
            abort(403);
        }

        $name = $service->name;
        $service->delete();

        return redirect()->route('vetmu.services.index')->with('success', "Layanan '{$name}' dihapus.");
    }

    public function medicines(Request $request)
    {
        $clinic = $this->clinic($request);
        $medicines = VetMedicine::where('clinic_id', $clinic->id)
            ->orderBy('name')
            ->get();

        $importedBaseIds = $medicines->pluck('base_medicine_id')->filter()->all();
        $baseMedicines = Medicine::active()
            ->whereNotIn('id', $importedBaseIds)
            ->orderBy('name')
            ->get();

        return view('vetmu.catalog.medicines', compact('clinic', 'medicines', 'baseMedicines'));
    }

    public function storeMedicine(Request $request)
    {
        $clinic = $this->clinic($request);

        $data = $request->validate([
            'name' => 'required|string|max:150',
            'active_ingredient' => 'nullable|string|max:150',
            'dosage_form' => 'required|string|max:50',
            'concentration_value' => 'nullable|numeric|min:0',
            'concentration_unit' => 'nullable|string|max:30',
            'unit' => 'required|string|max:30',
            'sell_price' => 'required|numeric|min:0',
            'compounding_fee' => 'nullable|numeric|min:0',
            'stock_qty' => 'nullable|numeric|min:0',
            'min_stock' => 'nullable|numeric|min:0',
            'track_stock' => 'nullable|boolean',
            'description' => 'nullable|string|max:500',
        ]);

        VetMedicine::create([
            'clinic_id' => $clinic->id,
            'name' => $data['name'],
            'active_ingredient' => $data['active_ingredient'] ?? null,
            'dosage_form' => $data['dosage_form'],
            'concentration_value' => $data['concentration_value'] ?? null,
            'concentration_unit' => $data['concentration_unit'] ?? null,
            'unit' => $data['unit'],
            'sell_price' => $data['sell_price'],
            'compounding_fee' => $data['compounding_fee'] ?? 0,
            'stock_qty' => $data['stock_qty'] ?? 0,
            'min_stock' => $data['min_stock'] ?? 0,
            'track_stock' => $request->boolean('track_stock'),
            'is_active' => true,
            'description' => $data['description'] ?? null,
        ]);

        return redirect()->route('vetmu.medicines.index')->with('success', "Obat '{$data['name']}' berhasil ditambahkan ke master klinik.");
    }

    public function importBaseMedicine(Request $request)
    {
        $clinic = $this->clinic($request);

        $data = $request->validate([
            'base_medicine_id' => 'required|exists:medicines,id',
            'sell_price' => 'required|numeric|min:0',
            'compounding_fee' => 'nullable|numeric|min:0',
            'unit' => 'nullable|string|max:30',
        ]);

        $base = Medicine::findOrFail($data['base_medicine_id']);

        VetMedicine::updateOrCreate(
            ['clinic_id' => $clinic->id, 'base_medicine_id' => $base->id],
            [
                'name' => $base->name,
                'active_ingredient' => $base->active_ingredient,
                'dosage_form' => $base->dosage_form ?: 'tablet',
                'concentration_value' => $base->concentration_value,
                'concentration_unit' => $base->concentration_unit,
                'unit' => !empty($data['unit']) ? $data['unit'] : ($base->dosage_form ?: 'tablet'),
                'sell_price' => $data['sell_price'],
                'compounding_fee' => $data['compounding_fee'] ?? 0,
                'is_active' => true,
                'description' => $base->description,
            ]
        );

        return redirect()->route('vetmu.medicines.index')->with('success', "Obat '{$base->name}' berhasil disalin dari katalog referensi.");
    }

    public function updateMedicine(Request $request, VetMedicine $medicine)
    {
        $clinic = $this->clinic($request);
        if ((int) $medicine->clinic_id !== (int) $clinic->id) {
            abort(403);
        }

        $data = $request->validate([
            'name' => 'required|string|max:150',
            'active_ingredient' => 'nullable|string|max:150',
            'dosage_form' => 'required|string|max:50',
            'unit' => 'required|string|max:30',
            'sell_price' => 'required|numeric|min:0',
            'compounding_fee' => 'nullable|numeric|min:0',
            'stock_qty' => 'nullable|numeric|min:0',
            'min_stock' => 'nullable|numeric|min:0',
            'track_stock' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);

        $medicine->update([
            'name' => $data['name'],
            'active_ingredient' => $data['active_ingredient'] ?? null,
            'dosage_form' => $data['dosage_form'],
            'unit' => $data['unit'],
            'sell_price' => $data['sell_price'],
            'compounding_fee' => $data['compounding_fee'] ?? 0,
            'stock_qty' => $data['stock_qty'] ?? $medicine->stock_qty,
            'min_stock' => $data['min_stock'] ?? $medicine->min_stock,
            'track_stock' => $request->boolean('track_stock'),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('vetmu.medicines.index')->with('success', "Data obat '{$medicine->name}' berhasil diperbarui.");
    }

    public function destroyMedicine(Request $request, VetMedicine $medicine)
    {
        $clinic = $this->clinic($request);
        if ((int) $medicine->clinic_id !== (int) $clinic->id) {
            abort(403);
        }

        $name = $medicine->name;
        $medicine->delete();

        return redirect()->route('vetmu.medicines.index')->with('success', "Obat '{$name}' dihapus dari daftar klinik.");
    }
}
