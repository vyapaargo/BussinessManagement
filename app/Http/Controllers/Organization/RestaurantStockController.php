<?php

namespace App\Http\Controllers\Organization;

use App\Http\Controllers\Controller;
use App\Models\RestaurantIngredient;
use App\Models\RestaurantStockMovement;
use App\Services\LocationManager;
use App\Services\RestaurantStockService;
use Illuminate\Http\Request;

class RestaurantStockController extends Controller
{
    public function index(Request $request)
    {
        $orgId = auth()->user()->organization_id;
        $locationId = LocationManager::getActiveLocationId();

        if (!$locationId) {
            return redirect()->route('dashboard')->with('error', 'Please select a location to manage kitchen stock.');
        }

        $allIngredients = RestaurantIngredient::where('organization_id', $orgId)
            ->where('location_id', $locationId)
            ->get();

        $totalIngredients = $allIngredients->count();
        $lowStockCount = $allIngredients->filter(fn($i) => (float) $i->current_stock > 0 && (float) $i->current_stock <= (float) $i->min_stock_level)->count();
        $outOfStockCount = $allIngredients->filter(fn($i) => (float) $i->current_stock <= 0)->count();
        $totalValuation = $allIngredients->sum(fn($i) => max(0, (float) $i->current_stock) * (float) $i->cost_per_unit);

        $query = RestaurantIngredient::where('organization_id', $orgId)
            ->where('location_id', $locationId);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where('name', 'like', "%{$search}%");
        }

        $statusFilter = $request->get('status', 'all');
        if ($statusFilter === 'low_stock') {
            $query->whereColumn('current_stock', '<=', 'min_stock_level')->where('current_stock', '>', 0);
        } elseif ($statusFilter === 'out_of_stock') {
            $query->where('current_stock', '<=', 0);
        } elseif ($statusFilter === 'healthy') {
            $query->whereColumn('current_stock', '>', 'min_stock_level');
        }

        $ingredients = $query->orderBy('name')->paginate(20)->withQueryString();

        return view('organization.restaurant.stock.index', compact(
            'ingredients',
            'totalIngredients',
            'lowStockCount',
            'outOfStockCount',
            'totalValuation',
            'statusFilter'
        ));
    }

    public function store(Request $request)
    {
        $orgId = auth()->user()->organization_id;
        $locationId = session('active_location_id') ?? LocationManager::getActiveLocationId();

        if (!$locationId) {
            return back()->with('error', 'No active location selected.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'unit' => 'required|in:kg,gm,l,ml,pcs',
            'current_stock' => 'required|numeric|min:0',
            'min_stock_level' => 'nullable|numeric|min:0',
            'cost_per_unit' => 'nullable|numeric|min:0',
        ]);

        $exists = RestaurantIngredient::where('organization_id', $orgId)
            ->where('location_id', $locationId)
            ->whereRaw('LOWER(name) = ?', [strtolower(trim($validated['name']))])
            ->exists();

        if ($exists) {
            return back()->with('error', "Ingredient '{$validated['name']}' already exists in this location.");
        }

        $initialQty = (float) $validated['current_stock'];

        $ingredient = RestaurantIngredient::create([
            'organization_id' => $orgId,
            'location_id' => $locationId,
            'name' => trim($validated['name']),
            'unit' => $validated['unit'],
            'current_stock' => 0,
            'min_stock_level' => (float) ($validated['min_stock_level'] ?? 0),
            'cost_per_unit' => (float) ($validated['cost_per_unit'] ?? 0),
        ]);

        if ($initialQty > 0) {
            RestaurantStockService::adjustStock(
                $ingredient,
                $initialQty,
                'in',
                'Opening stock added',
                'OPENING'
            );
        }

        return back()->with('success', "Stock item '{$ingredient->name}' added successfully.");
    }

    public function update(Request $request, RestaurantIngredient $ingredient)
    {
        abort_if($ingredient->organization_id !== auth()->user()->organization_id, 403);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'unit' => 'required|in:kg,gm,l,ml,pcs',
            'min_stock_level' => 'nullable|numeric|min:0',
            'cost_per_unit' => 'nullable|numeric|min:0',
        ]);

        $ingredient->update([
            'name' => trim($validated['name']),
            'unit' => $validated['unit'],
            'min_stock_level' => (float) ($validated['min_stock_level'] ?? 0),
            'cost_per_unit' => (float) ($validated['cost_per_unit'] ?? 0),
        ]);

        return back()->with('success', "Updated '{$ingredient->name}' details.");
    }

    public function adjust(Request $request, RestaurantIngredient $ingredient)
    {
        abort_if($ingredient->organization_id !== auth()->user()->organization_id, 403);

        $validated = $request->validate([
            'type' => 'required|in:in,out,adjustment',
            'quantity' => 'required|numeric|gt:0',
            'input_unit' => 'nullable|in:kg,gm,l,ml,pcs',
            'notes' => 'nullable|string|max:500',
        ]);

        $inputUnit = $validated['input_unit'] ?? $ingredient->unit;
        $qtyInBaseUnit = RestaurantStockService::convertQuantity((float) $validated['quantity'], $inputUnit, $ingredient->unit);

        if ($validated['type'] === 'out') {
            $delta = -abs($qtyInBaseUnit);
        } elseif ($validated['type'] === 'in') {
            $delta = abs($qtyInBaseUnit);
        } else {
            // adjustment: set exact stock level
            $delta = round($qtyInBaseUnit - (float) $ingredient->current_stock, 3);
            if (abs($delta) < 0.0001) {
                return back()->with('success', 'Stock is already at the specified level.');
            }
        }

        $note = $validated['notes'] ?: match ($validated['type']) {
            'in' => "Stock added (+{$validated['quantity']} {$inputUnit})",
            'out' => "Manual stock deduction (-{$validated['quantity']} {$inputUnit})",
            'adjustment' => "Stock set to {$validated['quantity']} {$inputUnit}",
        };

        RestaurantStockService::adjustStock(
            $ingredient,
            $delta,
            $validated['type'],
            $note,
            strtoupper($validated['type'])
        );

        return back()->with('success', "Stock adjusted for '{$ingredient->name}'.");
    }

    public function destroy(RestaurantIngredient $ingredient)
    {
        abort_if($ingredient->organization_id !== auth()->user()->organization_id, 403);

        $name = $ingredient->name;
        $ingredient->delete();

        return back()->with('success', "Deleted stock item '{$name}'.");
    }

    public function history(Request $request)
    {
        $orgId = auth()->user()->organization_id;
        $locationId = session('active_location_id') ?? LocationManager::getActiveLocationId();

        $query = RestaurantStockMovement::with(['ingredient', 'user', 'order'])
            ->where('organization_id', $orgId)
            ->where('location_id', $locationId);

        if ($request->filled('ingredient_id')) {
            $query->where('restaurant_ingredient_id', $request->ingredient_id);
        }

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        $movements = $query->latest()->paginate(30)->withQueryString();
        $ingredients = RestaurantIngredient::where('organization_id', $orgId)
            ->where('location_id', $locationId)
            ->orderBy('name')
            ->get();

        return view('organization.restaurant.stock.history', compact('movements', 'ingredients'));
    }
}
