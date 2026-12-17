@extends('layouts.sme')

@section('title', 'Restaurant Invoices & Bills')

@section('content')
<div class="max-w-7xl mx-auto space-y-6 pt-2 sm:pt-4 pb-20">

    <!-- 1. Breadcrumb & Page Header -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 border-b border-slate-200 pb-5">
        <div class="min-w-0 flex-1">
            <nav class="flex items-center gap-2 text-xs font-semibold text-slate-600 mb-2" aria-label="Breadcrumb">
                <span class="hover:text-slate-900 transition-colors">Restaurant Management</span>
                <span class="text-slate-400 font-bold">/</span>
                <span class="text-slate-950 font-extrabold">Invoices &amp; Bills</span>
            </nav>
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-amber-500 to-amber-600 flex items-center justify-center text-slate-950 text-xl font-black shadow-sm shrink-0">
                    🧾
                </div>
                <div>
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-950 tracking-tight">Restaurant Invoices &amp; Bills</h1>
                        @php
                            $activeLocation = \App\Models\Location::find(\App\Services\LocationManager::getActiveLocationId());
                        @endphp
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-bold bg-slate-100 text-slate-800 border border-slate-300">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                            {{ $activeLocation->name ?? 'Active Branch' }}
                        </span>
                    </div>
                    <p class="text-xs sm:text-sm text-slate-600 font-medium mt-0.5">
                        Manage GST (<span class="font-mono font-bold text-slate-800">GST-...</span>) &amp; Non-GST (<span class="font-mono font-bold text-slate-800">BILL-...</span>) bills, edit or delete invoices, and export date-range reports.
                    </p>
                </div>
            </div>
        </div>

        <!-- Right Header Quick Links -->
        <div class="flex items-center gap-2.5 shrink-0 flex-wrap">
            <a href="{{ route('organization.menu.pos.index') }}"
               class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-xs font-bold shadow-2xs transition">
                <span>🍽️ Waiter POS</span>
            </a>
            <a href="{{ route('organization.menu.counter.index') }}"
               class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-extrabold shadow-xs transition">
                <span>💳 Counter Billing</span>
            </a>
        </div>
    </div>

    <!-- Feedback Alerts -->
    @if(session('success'))
    <div class="flex items-center gap-3 bg-emerald-50 border border-emerald-300 text-emerald-950 px-4 py-3.5 rounded-xl text-xs sm:text-sm shadow-2xs">
        <span class="font-extrabold text-emerald-700 text-base">✓</span>
        <span class="font-semibold">{{ session('success') }}</span>
    </div>
    @endif

    @if(session('error'))
    <div class="flex items-center gap-3 bg-rose-50 border border-rose-300 text-rose-950 px-4 py-3.5 rounded-xl text-xs sm:text-sm shadow-2xs">
        <span class="font-extrabold text-rose-700 text-base">⚠</span>
        <span class="font-semibold">{{ session('error') }}</span>
    </div>
    @endif

    <!-- 2. KPI Metric Strip (4 Cards) -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-5">
        <div class="bg-white rounded-xl border border-slate-200/90 shadow-2xs p-4 sm:p-5 flex flex-col justify-between">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Total Bills</span>
                <span class="w-8 h-8 rounded-lg bg-indigo-50 border border-indigo-200 flex items-center justify-center text-indigo-700 text-sm font-bold">📄</span>
            </div>
            <div class="mt-3">
                <div class="text-2xl sm:text-3xl font-black text-slate-950 tracking-tight">{{ number_format($stats['total_count']) }}</div>
                <div class="text-[11px] font-semibold text-slate-600 mt-1 flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-indigo-500"></span>
                    <span>All restaurant invoices</span>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200/90 shadow-2xs p-4 sm:p-5 flex flex-col justify-between">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-extrabold uppercase tracking-wider text-emerald-800">GST Bills</span>
                <span class="w-8 h-8 rounded-lg bg-emerald-50 border border-emerald-200 flex items-center justify-center text-emerald-700 text-xs font-black">GST</span>
            </div>
            <div class="mt-3">
                <div class="text-2xl sm:text-3xl font-black text-emerald-700 tracking-tight">{{ number_format($stats['gst_count']) }}</div>
                <div class="text-[11px] font-semibold text-emerald-800 mt-1 flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                    <span>Series: GST-00001...</span>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200/90 shadow-2xs p-4 sm:p-5 flex flex-col justify-between">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-extrabold uppercase tracking-wider text-amber-800">Non-GST Bills</span>
                <span class="w-8 h-8 rounded-lg bg-amber-50 border border-amber-200 flex items-center justify-center text-amber-700 text-[10px] font-black">BILL</span>
            </div>
            <div class="mt-3">
                <div class="text-2xl sm:text-3xl font-black text-amber-700 tracking-tight">{{ number_format($stats['non_gst_count']) }}</div>
                <div class="text-[11px] font-semibold text-amber-800 mt-1 flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                    <span>Series: BILL-00001...</span>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200/90 shadow-2xs p-4 sm:p-5 flex flex-col justify-between">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-extrabold uppercase tracking-wider text-blue-800">Paid Revenue</span>
                <span class="w-8 h-8 rounded-lg bg-blue-50 border border-blue-200 flex items-center justify-center text-blue-700 text-sm font-bold">₹</span>
            </div>
            <div class="mt-3">
                <div class="text-2xl sm:text-3xl font-black text-slate-950 tracking-tight">₹{{ number_format((float)$stats['paid_sum'], 2) }}</div>
                <div class="text-[11px] font-semibold text-blue-800 mt-1 flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-blue-500"></span>
                    <span>Settled bill collection</span>
                </div>
            </div>
        </div>
    </div>

    <!-- 3. Download GST & Non-GST Bill Reports Card -->
    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs overflow-hidden">
        <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-2 flex-wrap">
            <div class="flex items-center gap-2">
                <span class="w-7 h-7 rounded-lg bg-amber-100 text-amber-800 flex items-center justify-center text-sm font-bold">📊</span>
                <div>
                    <h2 class="text-sm font-extrabold text-slate-950">Download GST &amp; Non-GST Bill Reports</h2>
                    <p class="text-[11px] text-slate-500 font-medium">Choose a custom date range and export separate GST or Non-GST statements in PDF or Excel (CSV).</p>
                </div>
            </div>
        </div>

        <form method="GET" action="{{ route('organization.menu.invoices.download-report') }}" data-no-live-filter class="p-5">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3.5 items-end">
                <div class="lg:col-span-3">
                    <label class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">From Date</label>
                    <input type="date" name="start_date" value="{{ request('start_date', now()->startOfMonth()->toDateString()) }}"
                           class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-900 focus:border-amber-500 focus:ring-1 focus:ring-amber-500 outline-none">
                </div>
                <div class="lg:col-span-3">
                    <label class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">To Date</label>
                    <input type="date" name="end_date" value="{{ request('end_date', now()->toDateString()) }}"
                           class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-900 focus:border-amber-500 focus:ring-1 focus:ring-amber-500 outline-none">
                </div>
                <div class="lg:col-span-2">
                    <label class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">File Format</label>
                    <select name="format"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-900 focus:border-amber-500 focus:ring-1 focus:ring-amber-500 outline-none">
                        <option value="pdf">PDF Document (.pdf)</option>
                        <option value="csv">Excel Sheet (.csv)</option>
                    </select>
                </div>
                <div class="lg:col-span-4 flex flex-wrap sm:flex-nowrap gap-2.5">
                    <button type="submit" name="bill_type" value="gst"
                            class="flex-1 inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold shadow-xs transition cursor-pointer whitespace-nowrap">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5m0 0l5-5m-5 5V3"/></svg>
                        <span>GST Report</span>
                    </button>
                    <button type="submit" name="bill_type" value="non_gst"
                            class="flex-1 inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-extrabold shadow-xs transition cursor-pointer whitespace-nowrap">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5m0 0l5-5m-5 5V3"/></svg>
                        <span>Non-GST Report</span>
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- 4. Search & Filter Bar -->
    <form method="GET" action="{{ route('organization.menu.invoices.index') }}" class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs p-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-center">
            <div class="lg:col-span-4 relative">
                <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Search bill # (GST-00001) or notes..."
                       class="w-full pl-10 pr-3.5 py-2.5 border border-slate-300 rounded-xl text-xs font-bold text-slate-900 focus:border-amber-500 focus:ring-1 focus:ring-amber-500 outline-none">
            </div>
            <div class="lg:col-span-2">
                <input type="date" name="start_date" value="{{ request('start_date') }}" title="From Date"
                       class="w-full px-3 py-2.5 border border-slate-300 rounded-xl text-xs font-bold bg-white text-slate-800">
            </div>
            <div class="lg:col-span-2">
                <input type="date" name="end_date" value="{{ request('end_date') }}" title="To Date"
                       class="w-full px-3 py-2.5 border border-slate-300 rounded-xl text-xs font-bold bg-white text-slate-800">
            </div>
            <div class="lg:col-span-2">
                <select name="bill_type" class="w-full px-3 py-2.5 border border-slate-300 rounded-xl text-xs font-bold bg-white text-slate-800">
                    <option value="">All Bill Types</option>
                    <option value="gst" {{ request('bill_type') === 'gst' ? 'selected' : '' }}>With GST (GST-...)</option>
                    <option value="non_gst" {{ request('bill_type') === 'non_gst' ? 'selected' : '' }}>Without GST (BILL-...)</option>
                </select>
            </div>
            <div class="lg:col-span-2 flex items-center gap-2">
                <select name="status" class="w-full px-3 py-2.5 border border-slate-300 rounded-xl text-xs font-bold bg-white text-slate-800">
                    <option value="">All Status</option>
                    @foreach(['Paid', 'Due', 'Partially Paid', 'Draft', 'Cancelled'] as $st)
                        <option value="{{ $st }}" {{ request('status') === $st ? 'selected' : '' }}>{{ $st }}</option>
                    @endforeach
                </select>
                <button type="submit" class="px-4 py-2.5 bg-slate-950 hover:bg-slate-800 text-white rounded-xl text-xs font-extrabold cursor-pointer shrink-0 transition">
                    Filter
                </button>
                @if(request()->hasAny(['search', 'start_date', 'end_date', 'bill_type', 'status']))
                    <a href="{{ route('organization.menu.invoices.index') }}" class="px-3 py-2.5 border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 rounded-xl text-xs font-bold shrink-0" title="Clear Filters">
                        ✕
                    </a>
                @endif
            </div>
        </div>
    </form>

    <!-- 5. Invoices Table -->
    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="px-5 py-3.5 text-left text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Bill #</th>
                        <th class="px-5 py-3.5 text-left text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Type</th>
                        <th class="px-5 py-3.5 text-left text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Date</th>
                        <th class="px-5 py-3.5 text-left text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Subtotal &amp; Tax</th>
                        <th class="px-5 py-3.5 text-left text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Grand Total</th>
                        <th class="px-5 py-3.5 text-left text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Status</th>
                        <th class="px-5 py-3.5 text-right text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse($invoices as $inv)
                        @php $isGst = ($inv->bill_type ?? 'gst') !== 'non_gst'; @endphp
                        <tr class="hover:bg-slate-50/80 transition">
                            <td class="px-5 py-4">
                                <a href="{{ route('organization.menu.invoices.show', $inv) }}" class="font-mono font-black text-sm text-slate-950 hover:text-amber-600 transition">
                                    {{ $inv->invoice_number }}
                                </a>
                                <div class="text-[11px] text-slate-500 mt-0.5 truncate max-w-[240px]">
                                    {{ $inv->items->count() }} {{ Str::plural('item', $inv->items->count()) }}
                                    @if($inv->notes)
                                        &bull; {{ $inv->notes }}
                                    @endif
                                </div>
                            </td>
                            <td class="px-5 py-4 whitespace-nowrap">
                                @if($isGst)
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[10px] font-black bg-emerald-50 text-emerald-800 border border-emerald-200">
                                        With GST
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[10px] font-black bg-amber-50 text-amber-800 border border-amber-200">
                                        Without GST
                                    </span>
                                @endif
                            </td>
                            <td class="px-5 py-4 text-xs font-bold text-slate-700 whitespace-nowrap">
                                {{ $inv->invoice_date ? $inv->invoice_date->format('d M Y') : $inv->created_at->format('d M Y') }}
                            </td>
                            <td class="px-5 py-4 text-xs text-slate-600 whitespace-nowrap">
                                <div class="font-semibold text-slate-800">Sub: ₹{{ number_format((float)$inv->subtotal, 2) }}</div>
                                @if($isGst && (float)$inv->tax > 0)
                                    <div class="text-[10px] font-bold text-emerald-700">GST: ₹{{ number_format((float)$inv->tax, 2) }}</div>
                                @else
                                    <div class="text-[10px] text-slate-400">No GST (0%)</div>
                                @endif
                            </td>
                            <td class="px-5 py-4 whitespace-nowrap">
                                <div class="font-mono font-black text-sm text-slate-950">₹{{ number_format((float)$inv->grand_total, 2) }}</div>
                                @if((float)$inv->discount > 0)
                                    <div class="text-[10px] font-semibold text-rose-600">Disc: -₹{{ number_format((float)$inv->discount, 2) }}</div>
                                @endif
                            </td>
                            <td class="px-5 py-4 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-black {{ $inv->status === 'Paid' ? 'bg-emerald-100 text-emerald-800' : ($inv->status === 'Cancelled' ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-800') }}">
                                    {{ $inv->status }}
                                </span>
                            </td>
                            <td class="px-5 py-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <a href="{{ route('organization.menu.invoices.show', $inv) }}"
                                       class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-[11px] font-bold transition">
                                        View
                                    </a>
                                    <a href="{{ route('organization.menu.invoices.edit', $inv) }}"
                                       class="px-3 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 text-slate-950 text-[11px] font-extrabold transition">
                                        Edit
                                    </a>
                                    @if($inv->restaurantOrders->isNotEmpty())
                                        <a href="{{ route('organization.menu.pos.orders.print-receipt', $inv->restaurantOrders->first()) }}" target="_blank"
                                           class="px-2.5 py-1.5 rounded-lg border border-slate-300 bg-slate-50 hover:bg-slate-100 text-slate-800 text-[11px] font-bold transition" title="Print Receipt">
                                            🖨️
                                        </a>
                                    @endif
                                    <form method="POST" action="{{ route('organization.menu.invoices.destroy', $inv) }}" class="inline m-0" onsubmit="return confirm('Delete invoice {{ $inv->invoice_number }}? This will also restore order stock if applicable.')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 border border-rose-200 text-rose-700 text-[11px] font-bold cursor-pointer transition">
                                            Delete
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-14 text-center">
                                <div class="text-2xl mb-2">🧾</div>
                                <div class="text-sm font-extrabold text-slate-700">No restaurant invoices found</div>
                                <p class="text-xs text-slate-500 mt-1">Bills settled from Waiter POS or Counter Billing will appear here automatically.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($invoices->hasPages())
            <div class="px-5 py-4 border-t border-slate-100 bg-slate-50/50">{{ $invoices->links() }}</div>
        @endif
    </div>
</div>
@endsection
