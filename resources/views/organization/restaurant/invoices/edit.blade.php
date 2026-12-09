@extends('layouts.sme')

@section('content')
<div class="max-w-4xl mx-auto space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <div class="flex items-center gap-2 text-xs font-semibold text-slate-500 mb-1">
                <a href="{{ route('organization.menu.invoices.index') }}" class="hover:text-slate-900">Restaurant Invoices</a>
                <span>/</span>
                <span class="text-slate-900 font-bold">Edit {{ $invoice->invoice_number }}</span>
            </div>
            <h1 class="text-2xl font-black text-slate-950 tracking-tight">Edit Invoice #{{ $invoice->invoice_number }}</h1>
        </div>
        <a href="{{ route('organization.menu.invoices.show', $invoice) }}" class="px-4 py-2 border border-slate-300 bg-white rounded-xl text-xs font-bold text-slate-700">← Back</a>
    </div>

    <form method="POST" action="{{ route('organization.menu.invoices.update', $invoice) }}" class="bg-white rounded-2xl border border-slate-200/90 p-6 space-y-6">
        @csrf
        @method('PUT')

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-extrabold text-slate-700 mb-1">Bill Type (Series) *</label>
                <select name="bill_type" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs font-bold bg-white">
                    <option value="gst" {{ ($invoice->bill_type ?? 'gst') === 'gst' ? 'selected' : '' }}>With GST (GST-... series)</option>
                    <option value="non_gst" {{ ($invoice->bill_type ?? 'gst') === 'non_gst' ? 'selected' : '' }}>Without GST (BILL-... series)</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-extrabold text-slate-700 mb-1">Invoice Date *</label>
                <input type="date" name="invoice_date" value="{{ $invoice->invoice_date ? $invoice->invoice_date->format('Y-m-d') : now()->format('Y-m-d') }}" required class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs font-bold">
            </div>
            <div>
                <label class="block text-xs font-extrabold text-slate-700 mb-1">Status *</label>
                <select name="status" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs font-bold bg-white">
                    @foreach(['Paid', 'Due', 'Partially Paid', 'Draft', 'Cancelled'] as $st)
                        <option value="{{ $st }}" {{ $invoice->status === $st ? 'selected' : '' }}>{{ $st }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div>
            <div class="flex items-center justify-between mb-2">
                <label class="text-xs font-extrabold text-slate-800 uppercase">Invoice Items</label>
                <button type="button" onclick="addInvoiceItemRow()" class="px-3 py-1.5 rounded-lg bg-slate-950 text-white text-[11px] font-bold cursor-pointer">+ Add Row</button>
            </div>
            <div id="invoice-items-container" class="space-y-2">
                @foreach($invoice->items as $idx => $item)
                    <div class="grid grid-cols-12 gap-2 items-center invoice-item-row bg-slate-50 p-2.5 rounded-xl border border-slate-200">
                        <div class="col-span-6">
                            <input type="text" name="items[{{ $idx }}][name]" value="{{ $item->product_name_snapshot }}" required placeholder="Item name" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs font-bold bg-white">
                        </div>
                        <div class="col-span-2">
                            <input type="number" min="1" name="items[{{ $idx }}][quantity]" value="{{ $item->quantity }}" required placeholder="Qty" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs font-bold bg-white">
                        </div>
                        <div class="col-span-3">
                            <input type="number" step="0.01" min="0" name="items[{{ $idx }}][unit_price]" value="{{ (float)$item->unit_price }}" required placeholder="Price" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs font-bold bg-white">
                        </div>
                        <div class="col-span-1 text-right">
                            <button type="button" onclick="this.closest('.invoice-item-row').remove()" class="w-7 h-7 rounded-lg hover:bg-rose-100 text-rose-600 font-bold cursor-pointer">&times;</button>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-extrabold text-slate-700 mb-1">Discount (₹)</label>
                <input type="number" step="0.01" min="0" name="discount" value="{{ (float)$invoice->discount }}" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs font-bold">
            </div>
            <div>
                <label class="block text-xs font-extrabold text-slate-700 mb-1">Amount Paid (₹)</label>
                <input type="number" step="0.01" min="0" name="amount_paid" value="{{ (float)$invoice->amount_paid }}" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs font-bold">
            </div>
            <div>
                <label class="block text-xs font-extrabold text-slate-700 mb-1">Notes</label>
                <input type="text" name="notes" value="{{ $invoice->notes }}" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs font-bold">
            </div>
        </div>

        <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
            <a href="{{ route('organization.menu.invoices.show', $invoice) }}" class="px-4 py-2.5 rounded-xl border border-slate-300 text-xs font-bold text-slate-700">Cancel</a>
            <button type="submit" class="px-5 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-black cursor-pointer">Save & Update Invoice</button>
        </div>
    </form>
</div>

<script>
let invRowIdx = {{ $invoice->items->count() + 1 }};
function addInvoiceItemRow() {
    const container = document.getElementById('invoice-items-container');
    const idx = invRowIdx++;
    const row = document.createElement('div');
    row.className = 'grid grid-cols-12 gap-2 items-center invoice-item-row bg-slate-50 p-2.5 rounded-xl border border-slate-200';
    row.innerHTML = `
        <div class="col-span-6"><input type="text" name="items[${idx}][name]" required placeholder="Item name" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs font-bold bg-white"></div>
        <div class="col-span-2"><input type="number" min="1" value="1" name="items[${idx}][quantity]" required placeholder="Qty" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs font-bold bg-white"></div>
        <div class="col-span-3"><input type="number" step="0.01" min="0" name="items[${idx}][unit_price]" required placeholder="Price" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs font-bold bg-white"></div>
        <div class="col-span-1 text-right"><button type="button" onclick="this.closest('.invoice-item-row').remove()" class="w-7 h-7 rounded-lg hover:bg-rose-100 text-rose-600 font-bold cursor-pointer">&times;</button></div>
    `;
    container.appendChild(row);
}
</script>
@endsection
