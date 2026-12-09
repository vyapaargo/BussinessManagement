<?php

namespace App\Http\Controllers\Organization;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Organization;
use App\Models\RestaurantOrder;
use App\Services\InvoiceService;
use App\Services\LocationManager;
use App\Services\RestaurantStockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RestaurantInvoiceController extends Controller
{
    public function index(Request $request)
    {
        $orgId = auth()->user()->organization_id;
        $locationId = LocationManager::getActiveLocationId();

        if (!$locationId) {
            return redirect()->route('dashboard')->with('error', 'Please select a location to view restaurant invoices.');
        }

        $baseQuery = Invoice::where('organization_id', $orgId)
            ->where('location_id', $locationId);

        $stats = [
            'total_count' => (clone $baseQuery)->count(),
            'gst_count' => (clone $baseQuery)->where('bill_type', 'gst')->count(),
            'non_gst_count' => (clone $baseQuery)->where('bill_type', 'non_gst')->count(),
            'paid_sum' => (clone $baseQuery)->where('status', 'Paid')->sum('grand_total'),
        ];

        $query = Invoice::with(['restaurantOrders', 'items'])
            ->where('organization_id', $orgId)
            ->where('location_id', $locationId);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                  ->orWhere('notes', 'like', "%{$search}%");
            });
        }

        if ($request->filled('bill_type') && in_array($request->bill_type, ['gst', 'non_gst'])) {
            $query->where('bill_type', $request->bill_type);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $invoices = $query->latest()->paginate(20)->withQueryString();

        return view('organization.restaurant.invoices.index', compact('invoices', 'stats'));
    }

    public function show(Invoice $invoice)
    {
        abort_if($invoice->organization_id !== auth()->user()->organization_id, 403);
        $invoice->load(['items', 'restaurantOrders.table', 'organization', 'location']);

        return view('organization.restaurant.invoices.show', compact('invoice'));
    }

    public function edit(Invoice $invoice)
    {
        abort_if($invoice->organization_id !== auth()->user()->organization_id, 403);
        $invoice->load(['items', 'restaurantOrders', 'organization']);

        return view('organization.restaurant.invoices.edit', compact('invoice'));
    }

    public function update(Request $request, Invoice $invoice)
    {
        $orgId = auth()->user()->organization_id;
        abort_if($invoice->organization_id !== $orgId, 403);

        $validated = $request->validate([
            'invoice_date' => 'required|date',
            'bill_type' => 'required|in:gst,non_gst',
            'status' => 'required|in:Draft,Paid,Partially Paid,Due,Overdue,Cancelled',
            'discount' => 'nullable|numeric|min:0',
            'amount_paid' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.name' => 'required|string|max:255',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.unit_price' => 'required|numeric|min:0',
        ]);

        DB::transaction(function () use ($validated, $invoice, $orgId) {
            $isGst = $validated['bill_type'] !== 'non_gst';
            $org = Organization::find($orgId);
            $cgstPercent = ($isGst && $org) ? (float) $org->cgst_percent : 0;
            $sgstPercent = ($isGst && $org) ? (float) $org->sgst_percent : 0;

            $subtotal = 0;
            foreach ($validated['items'] as $item) {
                $subtotal += (float) $item['unit_price'] * (int) $item['quantity'];
            }

            $cgst = round(($subtotal * $cgstPercent) / 100, 2);
            $sgst = round(($subtotal * $sgstPercent) / 100, 2);
            $tax = round($cgst + $sgst, 2);
            $discount = round((float) ($validated['discount'] ?? 0), 2);
            $grandTotal = max(0, round($subtotal + $tax - $discount, 2));
            $amountPaid = min($grandTotal, round((float) ($validated['amount_paid'] ?? 0), 2));

            if ($validated['status'] === 'Paid') {
                $amountPaid = $grandTotal;
            }

            $invoiceNumber = $invoice->invoice_number;
            if ($invoice->bill_type !== $validated['bill_type']) {
                $prefix = $isGst ? 'GST-' : 'BILL-';
                $invoiceNumber = InvoiceService::generateNextInvoiceNumber($orgId, $prefix);
            }

            $invoice->update([
                'invoice_number' => $invoiceNumber,
                'bill_type' => $validated['bill_type'],
                'is_gst' => $isGst,
                'invoice_date' => $validated['invoice_date'],
                'subtotal' => $subtotal,
                'cgst' => $cgst,
                'sgst' => $sgst,
                'tax' => $tax,
                'discount' => $discount,
                'grand_total' => $grandTotal,
                'amount_paid' => $amountPaid,
                'status' => $validated['status'],
                'notes' => $validated['notes'] ?? null,
            ]);

            $invoice->items()->delete();
            foreach ($validated['items'] as $item) {
                $qty = (int) $item['quantity'];
                $price = (float) $item['unit_price'];
                InvoiceItem::create([
                    'invoice_id' => $invoice->id,
                    'product_id' => null,
                    'product_name_snapshot' => $item['name'],
                    'quantity' => $qty,
                    'unit_price' => $price,
                    'tax' => 0,
                    'discount' => 0,
                    'total' => round($price * $qty, 2),
                ]);
            }

            // Sync linked restaurant orders if any
            foreach ($invoice->restaurantOrders as $order) {
                $order->update([
                    'bill_type' => $validated['bill_type'],
                    'is_gst' => $isGst,
                    'payment_status' => $validated['status'] === 'Paid' ? 'Paid' : 'Pending',
                    'status' => $validated['status'] === 'Cancelled' ? 'Cancelled' : $order->status,
                ]);
                if ($validated['status'] === 'Cancelled') {
                    RestaurantStockService::restoreForOrder($order, 'Invoice cancelled');
                }
            }
        });

        return redirect()->route('organization.menu.invoices.show', $invoice)
            ->with('success', "Invoice #{$invoice->fresh()->invoice_number} updated successfully.");
    }

    public function destroy(Invoice $invoice)
    {
        abort_if($invoice->organization_id !== auth()->user()->organization_id, 403);

        $invoiceNumber = $invoice->invoice_number;

        DB::transaction(function () use ($invoice) {
            foreach ($invoice->restaurantOrders as $order) {
                RestaurantStockService::restoreForOrder($order, 'Invoice deleted');
                $order->update([
                    'invoice_id' => null,
                    'payment_status' => 'Pending',
                    'status' => 'Cancelled',
                ]);
            }

            $invoice->transactions()->delete();
            $invoice->items()->delete();
            $invoice->delete();
        });

        return redirect()->route('organization.menu.invoices.index')
            ->with('success', "Invoice #{$invoiceNumber} deleted successfully.");
    }
}
