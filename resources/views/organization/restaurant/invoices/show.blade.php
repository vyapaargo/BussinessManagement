@extends('layouts.sme')

@section('content')
@php $isGst = ($invoice->bill_type ?? 'gst') !== 'non_gst'; @endphp
<div class="max-w-4xl mx-auto space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <div class="flex items-center gap-2 text-xs font-semibold text-slate-500 mb-1">
                <a href="{{ route('organization.menu.invoices.index') }}" class="hover:text-slate-900">Restaurant Invoices</a>
                <span>/</span>
                <span class="text-slate-900 font-bold">{{ $invoice->invoice_number }}</span>
            </div>
            <div class="flex items-center gap-2.5">
                <h1 class="text-2xl font-black text-slate-950 tracking-tight">{{ $invoice->invoice_number }}</h1>
                <span class="px-2.5 py-1 rounded-full text-[11px] font-black {{ $isGst ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                    {{ $isGst ? 'With GST' : 'Without GST' }}
                </span>
            </div>
        </div>

        <div class="flex items-center gap-2 flex-wrap">
            @if($invoice->restaurantOrders->isNotEmpty())
                <a href="{{ route('organization.menu.pos.orders.print-receipt', $invoice->restaurantOrders->first()) }}" target="_blank"
                   class="px-4 py-2 bg-slate-950 text-white rounded-xl text-xs font-bold">
                    🖨️ Print Thermal Receipt
                </a>
            @endif
            <a href="{{ route('organization.menu.invoices.edit', $invoice) }}" class="px-4 py-2 bg-amber-500 hover:bg-amber-600 text-slate-950 rounded-xl text-xs font-black">
                ✏️ Edit Invoice
            </a>
            <form method="POST" action="{{ route('organization.menu.invoices.destroy', $invoice) }}" onsubmit="return confirm('Delete invoice {{ $invoice->invoice_number }}?')">
                @csrf
                @method('DELETE')
                <button type="submit" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-black cursor-pointer">
                    🗑️ Delete
                </button>
            </form>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/90 p-6 space-y-6">
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-xs">
            <div>
                <div class="text-slate-400 font-bold uppercase text-[10px]">Bill Date</div>
                <div class="font-extrabold text-slate-900 mt-1">{{ $invoice->invoice_date ? $invoice->invoice_date->format('d M Y') : $invoice->created_at->format('d M Y') }}</div>
            </div>
            <div>
                <div class="text-slate-400 font-bold uppercase text-[10px]">Status</div>
                <div class="font-extrabold text-slate-900 mt-1">{{ $invoice->status }}</div>
            </div>
            <div>
                <div class="text-slate-400 font-bold uppercase text-[10px]">Amount Paid</div>
                <div class="font-extrabold text-emerald-700 mt-1">₹{{ number_format((float)$invoice->amount_paid, 2) }}</div>
            </div>
            <div>
                <div class="text-slate-400 font-bold uppercase text-[10px]">Notes</div>
                <div class="font-bold text-slate-700 mt-1">{{ $invoice->notes ?: '—' }}</div>
            </div>
        </div>

        <table class="min-w-full divide-y divide-slate-200 border border-slate-200 rounded-xl overflow-hidden">
            <thead class="bg-slate-50">
                <tr>
                    <th class="px-4 py-3 text-left text-[11px] font-extrabold uppercase text-slate-500">Item</th>
                    <th class="px-4 py-3 text-center text-[11px] font-extrabold uppercase text-slate-500">Qty</th>
                    <th class="px-4 py-3 text-right text-[11px] font-extrabold uppercase text-slate-500">Rate</th>
                    <th class="px-4 py-3 text-right text-[11px] font-extrabold uppercase text-slate-500">Total</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($invoice->items as $item)
                    <tr>
                        <td class="px-4 py-3 text-xs font-bold text-slate-900">{{ $item->product_name_snapshot }}</td>
                        <td class="px-4 py-3 text-xs font-bold text-center text-slate-700">{{ $item->quantity }}</td>
                        <td class="px-4 py-3 text-xs font-mono text-right text-slate-700">₹{{ number_format((float)$item->unit_price, 2) }}</td>
                        <td class="px-4 py-3 text-xs font-mono font-bold text-right text-slate-950">₹{{ number_format((float)$item->total, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="flex justify-end">
            <div class="w-full sm:w-72 space-y-2 text-xs">
                <div class="flex justify-between text-slate-600"><span>Subtotal</span><span class="font-mono font-bold">₹{{ number_format((float)$invoice->subtotal, 2) }}</span></div>
                @if($isGst && ((float)$invoice->cgst > 0 || (float)$invoice->sgst > 0))
                    <div class="flex justify-between text-slate-600"><span>CGST</span><span class="font-mono">₹{{ number_format((float)$invoice->cgst, 2) }}</span></div>
                    <div class="flex justify-between text-slate-600"><span>SGST</span><span class="font-mono">₹{{ number_format((float)$invoice->sgst, 2) }}</span></div>
                @endif
                @if((float)$invoice->discount > 0)
                    <div class="flex justify-between text-rose-600"><span>Discount</span><span class="font-mono">-₹{{ number_format((float)$invoice->discount, 2) }}</span></div>
                @endif
                <div class="flex justify-between text-base font-black text-slate-950 pt-2 border-t border-slate-200">
                    <span>Grand Total</span>
                    <span class="font-mono">₹{{ number_format((float)$invoice->grand_total, 2) }}</span>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
