@extends('layouts.sme')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <div class="flex items-center gap-2 text-xs font-semibold text-slate-500 mb-1">
                <a href="{{ route('organization.menu.stock.index') }}" class="hover:text-slate-900">Kitchen Stock</a>
                <span>/</span>
                <span class="text-slate-900 font-bold">Movement History</span>
            </div>
            <h1 class="text-2xl font-black text-slate-950 tracking-tight">Stock Movement Log</h1>
            <p class="text-xs text-slate-600 mt-0.5">Every manual restock, wastage entry, and automatic order ingredient deduction.</p>
        </div>
        <a href="{{ route('organization.menu.stock.index') }}" class="px-4 py-2.5 bg-slate-950 text-white text-xs font-bold rounded-xl">
            ← Back to Stock
        </a>
    </div>

    <form method="GET" action="{{ route('organization.menu.stock.history') }}" class="bg-white rounded-2xl border border-slate-200/90 p-4 flex flex-wrap items-center gap-3">
        <select name="ingredient_id" class="px-3.5 py-2 border border-slate-300 rounded-xl text-xs font-bold bg-white">
            <option value="">All Ingredients</option>
            @foreach($ingredients as $ing)
                <option value="{{ $ing->id }}" {{ request('ingredient_id') == $ing->id ? 'selected' : '' }}>{{ $ing->name }} ({{ $ing->unit }})</option>
            @endforeach
        </select>
        <select name="type" class="px-3.5 py-2 border border-slate-300 rounded-xl text-xs font-bold bg-white">
            <option value="">All Types</option>
            <option value="in" {{ request('type') === 'in' ? 'selected' : '' }}>Stock In (+)</option>
            <option value="out" {{ request('type') === 'out' ? 'selected' : '' }}>Stock Out (-)</option>
            <option value="adjustment" {{ request('type') === 'adjustment' ? 'selected' : '' }}>Adjustment</option>
        </select>
        <button type="submit" class="px-4 py-2 bg-slate-950 text-white text-xs font-bold rounded-xl cursor-pointer">Filter</button>
    </form>

    <div class="bg-white rounded-2xl border border-slate-200/90 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="px-5 py-3.5 text-left text-[11px] font-extrabold uppercase text-slate-500">Date & Time</th>
                        <th class="px-5 py-3.5 text-left text-[11px] font-extrabold uppercase text-slate-500">Ingredient</th>
                        <th class="px-5 py-3.5 text-left text-[11px] font-extrabold uppercase text-slate-500">Type</th>
                        <th class="px-5 py-3.5 text-left text-[11px] font-extrabold uppercase text-slate-500">Change</th>
                        <th class="px-5 py-3.5 text-left text-[11px] font-extrabold uppercase text-slate-500">Balance After</th>
                        <th class="px-5 py-3.5 text-left text-[11px] font-extrabold uppercase text-slate-500">Notes / Reference</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($movements as $mov)
                        @php
                            $qty = (float) $mov->quantity;
                            $bal = (float) $mov->balance_after;
                            $unit = $mov->ingredient->unit ?? '';
                        @endphp
                        <tr>
                            <td class="px-5 py-3.5 text-xs font-bold text-slate-600 whitespace-nowrap">{{ $mov->created_at->format('d M Y, h:i A') }}</td>
                            <td class="px-5 py-3.5 text-xs font-extrabold text-slate-950">{{ $mov->ingredient->name ?? 'Deleted' }}</td>
                            <td class="px-5 py-3.5">
                                @if($qty > 0)
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-700">IN</span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-rose-100 text-rose-700">OUT</span>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-xs font-black {{ $qty > 0 ? 'text-emerald-700' : 'text-rose-700' }}">
                                {{ $qty > 0 ? '+' : '' }}{{ rtrim(rtrim(number_format($qty, 3, '.', ''), '0'), '.') }} {{ $unit }}
                            </td>
                            <td class="px-5 py-3.5 text-xs font-bold text-slate-800">
                                {{ rtrim(rtrim(number_format($bal, 3, '.', ''), '0'), '.') }} {{ $unit }}
                            </td>
                            <td class="px-5 py-3.5 text-xs text-slate-600">
                                <div class="font-bold text-slate-800">{{ $mov->notes }}</div>
                                @if($mov->reference)
                                    <div class="text-[10px] text-slate-400">Ref: {{ $mov->reference }}</div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-10 text-center text-xs font-bold text-slate-400">No stock movements recorded yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($movements->hasPages())
            <div class="px-5 py-4 border-t border-slate-100">{{ $movements->links() }}</div>
        @endif
    </div>
</div>
@endsection
