@extends('layouts.sme')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <div class="flex items-center gap-2 text-xs font-semibold text-slate-500 mb-1">
                <span>Restaurant Management</span>
                <span>/</span>
                <span class="text-slate-900 font-bold">Kitchen Stock</span>
            </div>
            <h1 class="text-2xl font-black text-slate-950 tracking-tight">Kitchen & Raw Material Stock</h1>
            <p class="text-xs text-slate-600 mt-0.5">Track raw ingredients (kg, gm, litre, ml, pcs) with automatic dish recipe deduction.</p>
        </div>

        <div class="flex items-center gap-2.5 flex-wrap">
            <button type="button" onclick="document.getElementById('add-stock-modal').classList.remove('hidden')"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-amber-500 hover:bg-amber-600 text-slate-950 font-extrabold text-xs rounded-xl shadow-xs transition cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                <span>+ Add Raw Material</span>
            </button>

            <a href="{{ route('organization.menu.stock.history') }}"
               class="inline-flex items-center gap-2 px-4 py-2.5 bg-slate-950 hover:bg-slate-900 text-white font-bold text-xs rounded-xl shadow-xs transition">
                <svg class="w-4 h-4 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span>Stock Movement History</span>
            </a>
        </div>
    </div>

    <!-- KPI Strip -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white p-5 rounded-2xl border border-slate-200/90 shadow-2xs">
            <div class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Total Raw Materials</div>
            <div class="text-2xl font-black text-slate-950 mt-2">{{ number_format($totalIngredients) }}</div>
            <p class="text-[11px] font-semibold text-slate-500 mt-1">Tracked kitchen ingredients</p>
        </div>

        <div class="bg-white p-5 rounded-2xl border border-slate-200/90 shadow-2xs">
            <div class="text-[11px] font-extrabold uppercase tracking-wider text-amber-700">Low Stock</div>
            <div class="text-2xl font-black text-slate-950 mt-2">{{ number_format($lowStockCount) }}</div>
            <p class="text-[11px] font-semibold text-amber-700 mt-1">Below minimum threshold</p>
        </div>

        <div class="bg-white p-5 rounded-2xl border border-slate-200/90 shadow-2xs">
            <div class="text-[11px] font-extrabold uppercase tracking-wider text-rose-700">Out of Stock</div>
            <div class="text-2xl font-black text-slate-950 mt-2">{{ number_format($outOfStockCount) }}</div>
            <p class="text-[11px] font-semibold text-rose-700 mt-1">Needs immediate restock</p>
        </div>

        <div class="bg-white p-5 rounded-2xl border border-slate-200/90 shadow-2xs">
            <div class="text-[11px] font-extrabold uppercase tracking-wider text-emerald-700">Est. Stock Value</div>
            <div class="text-2xl font-black text-slate-950 mt-2">₹{{ number_format($totalValuation, 2) }}</div>
            <p class="text-[11px] font-semibold text-emerald-700 mt-1">Based on cost per unit</p>
        </div>
    </div>

    <!-- Search & Filter -->
    <form method="GET" action="{{ route('organization.menu.stock.index') }}" class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs p-4 flex flex-col sm:flex-row items-center justify-between gap-3">
        <div class="flex items-center gap-2 w-full sm:max-w-md">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Search ingredient (e.g. Rice, Paneer, Butter)..."
                   class="w-full px-4 py-2 border border-slate-300 rounded-xl text-xs font-bold text-slate-900 focus:border-amber-500 focus:ring-1 focus:ring-amber-500">
            <button type="submit" class="px-4 py-2 bg-slate-950 text-white rounded-xl text-xs font-bold cursor-pointer">Search</button>
        </div>

        <div class="flex items-center gap-2 text-xs font-bold">
            @foreach(['all' => 'All', 'healthy' => 'Healthy', 'low_stock' => 'Low Stock', 'out_of_stock' => 'Out of Stock'] as $key => $label)
                <a href="{{ route('organization.menu.stock.index', ['status' => $key, 'search' => request('search')]) }}"
                   class="px-3 py-1.5 rounded-lg text-[11px] transition {{ $statusFilter === $key ? 'bg-slate-950 text-white font-extrabold' : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}">
                    {{ $label }}
                </a>
            @endforeach
        </div>
    </form>

    <!-- Ingredients Table -->
    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="px-5 py-3.5 text-left text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Ingredient</th>
                        <th class="px-5 py-3.5 text-left text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Available Stock</th>
                        <th class="px-5 py-3.5 text-left text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Min Alert Level</th>
                        <th class="px-5 py-3.5 text-left text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Cost / Unit</th>
                        <th class="px-5 py-3.5 text-left text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Status</th>
                        <th class="px-5 py-3.5 text-right text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse($ingredients as $ing)
                        @php
                            $qty = (float) $ing->current_stock;
                            $min = (float) $ing->min_stock_level;
                            $displayQty = rtrim(rtrim(number_format($qty, 3, '.', ''), '0'), '.');
                            $displayMin = rtrim(rtrim(number_format($min, 3, '.', ''), '0'), '.');
                        @endphp
                        <tr class="hover:bg-slate-50/70 transition">
                            <td class="px-5 py-4">
                                <div class="font-extrabold text-sm text-slate-950">{{ $ing->name }}</div>
                                <div class="text-[11px] font-semibold text-slate-400">Unit: {{ strtoupper($ing->unit) }}</div>
                            </td>
                            <td class="px-5 py-4">
                                <span class="text-sm font-black {{ $qty <= 0 ? 'text-rose-600' : ($qty <= $min ? 'text-amber-600' : 'text-slate-950') }}">
                                    {{ $displayQty === '' ? '0' : $displayQty }} {{ $ing->unit }}
                                </span>
                            </td>
                            <td class="px-5 py-4 text-xs font-bold text-slate-600">
                                {{ $displayMin === '' ? '0' : $displayMin }} {{ $ing->unit }}
                            </td>
                            <td class="px-5 py-4 text-xs font-bold text-slate-700">
                                ₹{{ number_format((float)$ing->cost_per_unit, 2) }} / {{ $ing->unit }}
                            </td>
                            <td class="px-5 py-4">
                                @if($qty <= 0)
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-black bg-rose-100 text-rose-700">Out of Stock</span>
                                @elseif($qty <= $min)
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-black bg-amber-100 text-amber-800">Low Stock</span>
                                @else
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-700">In Stock</span>
                                @endif
                            </td>
                            <td class="px-5 py-4 text-right space-x-1.5 whitespace-nowrap">
                                <button type="button"
                                        onclick="openAdjustModal({{ $ing->id }}, '{{ addslashes($ing->name) }}', '{{ $ing->unit }}', {{ $qty }})"
                                        class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-extrabold cursor-pointer">
                                    ± Adjust / Add
                                </button>
                                <button type="button"
                                        onclick="openEditStockModal({{ $ing->id }}, '{{ addslashes($ing->name) }}', '{{ $ing->unit }}', {{ $min }}, {{ (float)$ing->cost_per_unit }})"
                                        class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-[11px] font-bold cursor-pointer">
                                    Edit
                                </button>
                                <form method="POST" action="{{ route('organization.menu.stock.destroy', $ing) }}" class="inline" onsubmit="return confirm('Delete {{ addslashes($ing->name) }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-bold cursor-pointer">
                                        Delete
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-12 text-center text-xs font-bold text-slate-400">
                                No raw materials added yet. Click "+ Add Raw Material" to start tracking kitchen stock (e.g., 20 kg Rice, 5 kg Paneer).
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($ingredients->hasPages())
            <div class="px-5 py-4 border-t border-slate-100">{{ $ingredients->links() }}</div>
        @endif
    </div>
</div>

<!-- Add Stock Modal -->
<div id="add-stock-modal" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-200">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-lg font-black text-slate-950">Add Raw Material / Stock</h3>
            <button type="button" onclick="document.getElementById('add-stock-modal').classList.add('hidden')" class="w-8 h-8 rounded-full bg-slate-100 text-slate-600 font-bold cursor-pointer">&times;</button>
        </div>
        <form method="POST" action="{{ route('organization.menu.stock.store') }}" class="space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-extrabold text-slate-700 mb-1">Ingredient Name *</label>
                <input type="text" name="name" required placeholder="e.g. Rice, Paneer, Butter, Tomato" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs font-bold">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-extrabold text-slate-700 mb-1">Initial Quantity *</label>
                    <input type="number" step="0.001" min="0" name="current_stock" required placeholder="e.g. 20" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs font-bold">
                </div>
                <div>
                    <label class="block text-xs font-extrabold text-slate-700 mb-1">Unit *</label>
                    <select name="unit" required class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs font-bold bg-white">
                        <option value="kg">Kilogram (kg)</option>
                        <option value="gm">Gram (gm)</option>
                        <option value="l">Litre (l)</option>
                        <option value="ml">Millilitre (ml)</option>
                        <option value="pcs">Pieces (pcs)</option>
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-extrabold text-slate-700 mb-1">Min Alert Level</label>
                    <input type="number" step="0.001" min="0" name="min_stock_level" value="0" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs font-bold">
                </div>
                <div>
                    <label class="block text-xs font-extrabold text-slate-700 mb-1">Cost per Unit (₹)</label>
                    <input type="number" step="0.01" min="0" name="cost_per_unit" value="0" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs font-bold">
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('add-stock-modal').classList.add('hidden')" class="px-4 py-2 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 cursor-pointer">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-black cursor-pointer">Save Ingredient</button>
            </div>
        </form>
    </div>
</div>

<!-- Adjust Stock Modal -->
<div id="adjust-stock-modal" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-200">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h3 class="text-lg font-black text-slate-950" id="adjust-modal-title">Adjust Stock</h3>
                <p class="text-xs font-semibold text-slate-500" id="adjust-modal-current"></p>
            </div>
            <button type="button" onclick="document.getElementById('adjust-stock-modal').classList.add('hidden')" class="w-8 h-8 rounded-full bg-slate-100 text-slate-600 font-bold cursor-pointer">&times;</button>
        </div>
        <form method="POST" id="adjust-stock-form" class="space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-extrabold text-slate-700 mb-1">Action Type *</label>
                <select name="type" required class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs font-bold bg-white">
                    <option value="in">+ Add Stock (Purchase / Restock)</option>
                    <option value="out">- Deduct Stock (Wastage / Spoilage)</option>
                    <option value="adjustment">= Set Exact Stock Level</option>
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-extrabold text-slate-700 mb-1">Quantity *</label>
                    <input type="number" step="0.001" min="0.001" name="quantity" required placeholder="e.g. 10" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs font-bold">
                </div>
                <div>
                    <label class="block text-xs font-extrabold text-slate-700 mb-1">Unit *</label>
                    <select name="input_unit" id="adjust-input-unit" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs font-bold bg-white"></select>
                </div>
            </div>
            <div>
                <label class="block text-xs font-extrabold text-slate-700 mb-1">Notes</label>
                <input type="text" name="notes" placeholder="e.g. Morning market purchase" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs font-bold">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('adjust-stock-modal').classList.add('hidden')" class="px-4 py-2 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 cursor-pointer">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black cursor-pointer">Update Stock</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Stock Modal -->
<div id="edit-stock-modal" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-200">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-lg font-black text-slate-950">Edit Raw Material</h3>
            <button type="button" onclick="document.getElementById('edit-stock-modal').classList.add('hidden')" class="w-8 h-8 rounded-full bg-slate-100 text-slate-600 font-bold cursor-pointer">&times;</button>
        </div>
        <form method="POST" id="edit-stock-form" class="space-y-4">
            @csrf
            @method('PUT')
            <div>
                <label class="block text-xs font-extrabold text-slate-700 mb-1">Ingredient Name *</label>
                <input type="text" name="name" id="edit-stock-name" required class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs font-bold">
            </div>
            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-extrabold text-slate-700 mb-1">Base Unit *</label>
                    <select name="unit" id="edit-stock-unit" class="w-full px-3 py-2.5 border border-slate-300 rounded-xl text-xs font-bold bg-white">
                        <option value="kg">kg</option>
                        <option value="gm">gm</option>
                        <option value="l">l</option>
                        <option value="ml">ml</option>
                        <option value="pcs">pcs</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-extrabold text-slate-700 mb-1">Min Alert</label>
                    <input type="number" step="0.001" min="0" name="min_stock_level" id="edit-stock-min" class="w-full px-3 py-2.5 border border-slate-300 rounded-xl text-xs font-bold">
                </div>
                <div>
                    <label class="block text-xs font-extrabold text-slate-700 mb-1">Cost / Unit</label>
                    <input type="number" step="0.01" min="0" name="cost_per_unit" id="edit-stock-cost" class="w-full px-3 py-2.5 border border-slate-300 rounded-xl text-xs font-bold">
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('edit-stock-modal').classList.add('hidden')" class="px-4 py-2 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 cursor-pointer">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-slate-950 text-white text-xs font-black cursor-pointer">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script>
function openAdjustModal(id, name, unit, currentQty) {
    document.getElementById('adjust-stock-form').action = '/organization/menu/stock/' + id + '/adjust';
    document.getElementById('adjust-modal-title').textContent = 'Adjust Stock: ' + name;
    document.getElementById('adjust-modal-current').textContent = 'Current Stock: ' + currentQty + ' ' + unit;

    const unitSelect = document.getElementById('adjust-input-unit');
    unitSelect.innerHTML = '';
    let options = ['pcs'];
    if (unit === 'kg' || unit === 'gm') options = ['kg', 'gm'];
    else if (unit === 'l' || unit === 'ml') options = ['l', 'ml'];

    options.forEach(u => {
        const opt = document.createElement('option');
        opt.value = u;
        opt.textContent = u;
        if (u === unit) opt.selected = true;
        unitSelect.appendChild(opt);
    });

    document.getElementById('adjust-stock-modal').classList.remove('hidden');
}

function openEditStockModal(id, name, unit, min, cost) {
    document.getElementById('edit-stock-form').action = '/organization/menu/stock/' + id;
    document.getElementById('edit-stock-name').value = name;
    document.getElementById('edit-stock-unit').value = unit;
    document.getElementById('edit-stock-min').value = min;
    document.getElementById('edit-stock-cost').value = cost;
    document.getElementById('edit-stock-modal').classList.remove('hidden');
}
</script>
@endsection
