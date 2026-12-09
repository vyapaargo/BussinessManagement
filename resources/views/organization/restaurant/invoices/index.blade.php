@extends('layouts.sme')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <div class="flex items-center gap-2 text-xs font-semibold text-slate-500 mb-1">
                <span>Restaurant Management</span>
                <span>/</span>
                <span class="text-slate-900 font-bold">Invoices & Bills</span>
            </div>
            <h1 class="text-2xl font-black text-slate-950 tracking-tight">Restaurant Invoices & Bills</h1>
            <p class="text-xs text-slate-600 mt-0.5">View, edit, print, or delete GST (GST-...) and Non-GST (BILL-...) restaurant bills.</p>
        </div>
    </div>

    <!-- KPI Strip -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white p-5 rounded-2xl border border-slate-200/90 shadow-2xs">
            <div class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Total Bills</div>
            <div class="text-2xl font-black text-slate-950 mt-2">{{ number_format($stats['total_count']) }}</div>
            <p class="text-[11px] font-semibold text-slate-500 mt-1">All restaurant invoices</p>
        </div>
        <div class="bg-white p-5 rounded-2xl border border-slate-200/90 shadow-2xs">
            <div class="text-[11px] font-extrabold uppercase tracking-wider text-emerald-700">GST Bills (GST-...)</div>
            <div class="text-2xl font-black text-slate-950 mt-2">{{ number_format($stats['gst_count']) }}</div>
            <p class="text-[11px] font-semibold text-emerald-700 mt-1">Tax invoices with GST</p>
        </div>
        <div class="bg-white p-5 rounded-2xl border border-slate-200/90 shadow-2xs">
            <div class="text-[11px] font-extrabold uppercase tracking-wider text-amber-700">Non-GST Bills (BILL-...)</div>
            <div class="text-2xl font-black text-slate-950 mt-2">{{ number_format($stats['non_gst_count']) }}</div>
            <p class="text-[11px] font-semibold text-amber-700 mt-1">Without GST series</p>
        </div>
        <div class="bg-white p-5 rounded-2xl border border-slate-200/90 shadow-2xs">
            <div class="text-[11px] font-extrabold uppercase tracking-wider text-blue-700">Paid Revenue</div>
            <div class="text-2xl font-black text-slate-950 mt-2">₹{{ number_format((float)$stats['paid_sum'], 2) }}</div>
            <p class="text-[11px] font-semibold text-blue-700 mt-1">Settled bill total</p>
        </div>
    </div>

    <!-- Filters -->
    <form method="GET" action="{{ route('organization.menu.invoices.index') }}" class="bg-white rounded-2xl border border-slate-200/90 p-4 flex flex-wrap items-center gap-3">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="Search bill number or notes..."
               class="flex-1 min-w-[200px] px-3.5 py-2 border border-slate-300 rounded-xl text-xs font-bold">
        <select name="bill_type" class="px-3.5 py-2 border border-slate-300 rounded-xl text-xs font-bold bg-white">
            <option value="">All Bill Types</option>
            <option value="gst" {{ request('bill_type') === 'gst' ? 'selected' : '' }}>With GST (GST-...)</option>
            <option value="non_gst" {{ request('bill_type') === 'non_gst' ? 'selected' : '' }}>Without GST (BILL-...)</option>
        </select>
        <select name="status" class="px-3.5 py-2 border border-slate-300 rounded-xl text-xs font-bold bg-white">
            <option value="">All Statuses</option>
            @foreach(['Paid', 'Due', 'Partially Paid', 'Draft', 'Cancelled'] as $st)
                <option value="{{ $st }}" {{ request('status') === $st ? 'selected' : '' }}>{{ $st }}</option>
            @endforeach
        </select>
        <button type="submit" class="px-4 py-2 bg-slate-950 text-white rounded-xl text-xs font-bold cursor-pointer">Filter</button>
    </form>

    <!-- Invoices Table -->
    <div class="bg-white rounded-2xl border border-slate-200/90 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="px-5 py-3.5 text-left text-[11px] font-extrabold uppercase text-slate-500">Bill #</th>
                        <th class="px-5 py-3.5 text-left text-[11px] font-extrabold uppercase text-slate-500">Type</th>
                        <th class="px-5 py-3.5 text-left text-[11px] font-extrabold uppercase text-slate-500">Date</th>
                        <th class="px-5 py-3.5 text-left text-[11px] font-extrabold uppercase text-slate-500">Subtotal / Tax</th>
                        <th class="px-5 py-3.5 text-left text-[11px] font-extrabold uppercase text-slate-500">Grand Total</th>
                        <th class="px-5 py-3.5 text-left text-[11px] font-extrabold uppercase text-slate-500">Status</th>
                        <th class="px-5 py-3.5 text-right text-[11px] font-extrabold uppercase text-slate-500">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($invoices as $inv)
                        @php $isGst = ($inv->bill_type ?? 'gst') !== 'non_gst'; @endphp
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-5 py-4">
                                <a href="{{ route('organization.menu.invoices.show', $inv) }}" class="font-mono font-black text-sm text-slate-950 hover:text-amber-600">
                                    {{ $inv->invoice_number }}
                                </a>
                                @if($inv->notes)
                                    <div class="text-[11px] text-slate-500 truncate max-w-[220px]">{{ $inv->notes }}</div>
                                @endif
                            </td>
                            <td class="px-5 py-4">
                                @if($isGst)
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-800">With GST</span>
                                @else
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-black bg-amber-100 text-amber-800">Without GST</span>
                                @endif
                            </td>
                            <td class="px-5 py-4 text-xs font-bold text-slate-700">
                                {{ $inv->invoice_date ? $inv->invoice_date->format('d M Y') : $inv->created_at->format('d M Y') }}
                            </td>
                            <td class="px-5 py-4 text-xs text-slate-600">
                                <div>Sub: ₹{{ number_format((float)$inv->subtotal, 2) }}</div>
                                @if((float)$inv->tax > 0)
                                    <div class="text-[10px] font-bold text-emerald-700">GST: ₹{{ number_format((float)$inv->tax, 2) }}</div>
                                @else
                                    <div class="text-[10px] text-slate-400">No GST</div>
                                @endif
                            </td>
                            <td class="px-5 py-4 font-mono font-black text-sm text-slate-950">
                                ₹{{ number_format((float)$inv->grand_total, 2) }}
                            </td>
                            <td class="px-5 py-4">
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-black {{ $inv->status === 'Paid' ? 'bg-emerald-100 text-emerald-800' : ($inv->status === 'Cancelled' ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-800') }}">
                                    {{ $inv->status }}
                                </span>
                            </td>
                            <td class="px-5 py-4 text-right space-x-1.5 whitespace-nowrap">
                                <a href="{{ route('organization.menu.invoices.show', $inv) }}" class="px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-[11px] font-bold">View</a>
                                <a href="{{ route('organization.menu.invoices.edit', $inv) }}" class="px-2.5 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 text-slate-950 text-[11px] font-extrabold">Edit</a>
                                <form method="POST" action="{{ route('organization.menu.invoices.destroy', $inv) }}" class="inline" onsubmit="return confirm('Delete invoice {{ $inv->invoice_number }}? This will also restore order stock if applicable.')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-bold cursor-pointer">Delete</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-12 text-center text-xs font-bold text-slate-400">No restaurant invoices found yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($invoices->hasPages())
            <div class="px-5 py-4 border-t border-slate-100">{{ $invoices->links() }}</div>
        @endif
    </div>
</div>
@endsection
