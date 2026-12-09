<?php

namespace App\Http\Controllers\Organization;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\RestaurantTable;
use App\Models\RestaurantOrder;
use App\Models\RestaurantOrderItem;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Services\LocationManager;
use App\Services\InvoiceService;
use App\Services\RestaurantStockService;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WaiterPosController extends Controller
{
    public function index(Request $request)
    {
        $orgId = auth()->user()->organization_id;
        $locationId = LocationManager::getActiveLocationId();

        if (!$locationId) {
            return redirect()->route('dashboard')->with('error', 'Please select a location to access Waiter POS.');
        }

        // Fetch tables with active pending orders
        $tables = RestaurantTable::where('organization_id', $orgId)
            ->where('location_id', $locationId)
            ->orderBy('name')
            ->get()
            ->map(function ($table) use ($orgId, $locationId) {
                $activeOrders = RestaurantOrder::with('items')
                    ->where('organization_id', $orgId)
                    ->where('location_id', $locationId)
                    ->where('restaurant_table_id', $table->id)
                    ->whereNotIn('status', ['Cancelled', 'Completed'])
                    ->oldest()
                    ->get();

                if ($activeOrders->isNotEmpty()) {
                    $primaryOrder = $activeOrders->first();
                    // Aggregate combined total & subtotal across all active KOT orders for this table
                    $primaryOrder->total = (float) $activeOrders->sum('total');
                    $primaryOrder->subtotal = (float) $activeOrders->sum('subtotal');
                    $table->active_order = $primaryOrder;
                    $table->is_occupied = true;
                } else {
                    $table->active_order = null;
                    $table->is_occupied = false;
                }
                return $table;
            });

        // Fetch Categories & Menu Items
        $categories = MenuCategory::with(['items' => function($q) {
            $q->where('is_available', true)->with('variants')->orderBy('name');
        }])->where('organization_id', $orgId)
           ->where('location_id', $locationId)
           ->orderBy('sort_order')
           ->get();

        $org = \App\Models\Organization::find($orgId);

        return view('organization.menu.pos', compact('tables', 'categories', 'org'));
    }

    public function fetchTablesStatus()
    {
        $orgId = auth()->user()->organization_id;
        $locationId = LocationManager::getActiveLocationId();

        if (!$locationId) {
            return response()->json([]);
        }

        $tables = RestaurantTable::where('organization_id', $orgId)
            ->where('location_id', $locationId)
            ->orderBy('name')
            ->get()
            ->map(function ($table) use ($orgId, $locationId) {
                $activeOrders = RestaurantOrder::with('items')
                    ->where('organization_id', $orgId)
                    ->where('location_id', $locationId)
                    ->where('restaurant_table_id', $table->id)
                    ->whereNotIn('status', ['Cancelled', 'Completed'])
                    ->oldest()
                    ->get();

                if ($activeOrders->isNotEmpty()) {
                    $primaryOrder = $activeOrders->first();
                    $primaryOrder->total = (float) $activeOrders->sum('total');
                    $primaryOrder->subtotal = (float) $activeOrders->sum('subtotal');
                    $table->active_order = $primaryOrder;
                    $table->is_occupied = true;
                } else {
                    $table->active_order = null;
                    $table->is_occupied = false;
                }
                return $table;
            });

        return response()->json($tables);
    }

    public function getTableOrder(RestaurantTable $table)
    {
        $orgId = auth()->user()->organization_id;
        abort_if($table->organization_id !== $orgId, 403);

        $locationId = LocationManager::getActiveLocationId();

        $activeOrders = RestaurantOrder::with(['items.variant'])
            ->where('organization_id', $orgId)
            ->where('location_id', $locationId)
            ->where('restaurant_table_id', $table->id)
            ->whereNotIn('status', ['Cancelled', 'Completed'])
            ->oldest()
            ->get();

        return response()->json([
            'table' => $table,
            'active_orders' => $activeOrders
        ]);
    }

    public function saveOrder(Request $request)
    {
        $orgId = auth()->user()->organization_id;
        $locationId = LocationManager::getActiveLocationId();

        if (!$locationId) {
            return response()->json(['success' => false, 'message' => 'No active location selected.'], 400);
        }

        $request->validate([
            'restaurant_table_id' => 'nullable|exists:restaurant_tables,id',
            'order_type' => 'required|in:Dine-in,Takeaway',
            'items' => 'required|array|min:1',
            'items.*.menu_item_id' => 'required|exists:menu_items,id',
            'items.*.menu_item_variant_id' => 'nullable|exists:menu_item_variants,id',
            'items.*.quantity' => 'required|integer|min:1',
            'customer_name' => 'nullable|string|max:255',
            'customer_phone' => ['nullable', 'string', 'regex:/^(?:\+91[\-\s]?|0)?[6-9][0-9]{9}$/'],
            'notes' => 'nullable|string|max:500'
        ], [
            'customer_phone.regex' => 'Please enter a valid 10-digit mobile number starting with 6, 7, 8, or 9.',
        ]);

        try {
            $order = DB::transaction(function () use ($request, $orgId, $locationId) {
                $tableId = $request->restaurant_table_id;

                $orderNumber = RestaurantOrder::generateNextOrderNumber($orgId, $locationId);
                $order = RestaurantOrder::create([
                    'organization_id' => $orgId,
                    'location_id' => $locationId,
                    'restaurant_table_id' => $tableId,
                    'order_number' => $orderNumber,
                    'customer_name' => $request->customer_name ?? 'Guest',
                    'customer_phone' => $request->customer_phone,
                    'order_type' => $request->order_type,
                    'status' => 'Received',
                    'payment_status' => 'Pending',
                    'special_notes' => $request->notes
                ]);

                $subtotal = 0;
                foreach ($request->items as $itemData) {
                    $menuItem = MenuItem::with('variants')->findOrFail($itemData['menu_item_id']);
                    
                    $price = (float)$menuItem->price;
                    $nameSnapshot = $menuItem->name;
                    $variantName = null;
                    $variantId = null;

                    if (!empty($itemData['menu_item_variant_id'])) {
                        $variant = MenuItemVariant::where('menu_item_id', $menuItem->id)
                            ->where('id', $itemData['menu_item_variant_id'])
                            ->first();
                        if ($variant) {
                            $price = (float)$variant->price;
                            $variantName = $variant->name;
                            $variantId = $variant->id;
                            $nameSnapshot = $menuItem->name . ' (' . $variant->name . ')';
                        }
                    }

                    $itemTotal = $price * $itemData['quantity'];
                    $subtotal += $itemTotal;

                    RestaurantOrderItem::create([
                        'restaurant_order_id' => $order->id,
                        'menu_item_id' => $menuItem->id,
                        'menu_item_variant_id' => $variantId,
                        'variant_name' => $variantName,
                        'name_snapshot' => $nameSnapshot,
                        'price_snapshot' => $price,
                        'quantity' => $itemData['quantity'],
                        'total' => $itemTotal
                    ]);
                }

                $org = \App\Models\Organization::find($orgId);
                $cgstPercent = $org ? (float)$org->cgst_percent : 0;
                $sgstPercent = $org ? (float)$org->sgst_percent : 0;

                $cgstAmount = ($subtotal * $cgstPercent) / 100;
                $sgstAmount = ($subtotal * $sgstPercent) / 100;

                $tax = $cgstAmount + $sgstAmount;
                $grandTotal = $subtotal + $tax;

                $order->update([
                    'subtotal' => $subtotal,
                    'cgst' => $cgstAmount,
                    'sgst' => $sgstAmount,
                    'tax' => $tax,
                    'total' => $grandTotal
                ]);

                RestaurantStockService::deductForOrder($order);

                return $order;
            });

            return response()->json([
                'success' => true,
                'message' => 'Order sent to Kitchen successfully!',
                'order' => $order->load(['items', 'table']),
                'print_kot_url' => route('organization.menu.pos.orders.print-kot', $order),
                'print_receipt_url' => route('organization.menu.pos.orders.print-receipt', $order)
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 422);
        }
    }

    public function settleOrder(RestaurantOrder $order, Request $request)
    {
        $orgId = auth()->user()->organization_id;
        abort_if($order->organization_id !== $orgId, 403);

        $request->validate([
            'payment_status' => 'nullable|in:Paid,Pending',
            'payment_method' => 'nullable|in:Cash,UPI,Card',
            'discount' => 'nullable|numeric|min:0',
            'bill_type' => 'nullable|in:gst,non_gst',
        ]);

        try {
            DB::transaction(function () use ($order, $request, $orgId) {
                $discount = floatval($request->discount ?? 0);
                $isPaid = $request->payment_status === 'Pending' ? false : true;
                $billType = $request->input('bill_type', 'gst');
                $isGst = $billType !== 'non_gst';
                $org = \App\Models\Organization::find($orgId);
                $cgstPercent = ($isGst && $org) ? (float) $org->cgst_percent : 0;
                $sgstPercent = ($isGst && $org) ? (float) $org->sgst_percent : 0;
                
                $ordersToSettle = collect([$order]);
                if ($order->restaurant_table_id) {
                    $otherOrders = RestaurantOrder::with('items')
                        ->where('organization_id', $orgId)
                        ->where('restaurant_table_id', $order->restaurant_table_id)
                        ->whereNotIn('status', ['Cancelled', 'Completed'])
                        ->where('id', '!=', $order->id)
                        ->get();
                    $ordersToSettle = $ordersToSettle->concat($otherOrders);
                } elseif ($request->has('extra_order_ids') && is_array($request->extra_order_ids)) {
                    $extraOrders = RestaurantOrder::with('items')
                        ->where('organization_id', $orgId)
                        ->whereIn('id', $request->extra_order_ids)
                        ->whereNotIn('status', ['Cancelled', 'Completed'])
                        ->get();
                    $ordersToSettle = $ordersToSettle->concat($extraOrders);
                }

                // Update orders with selected GST / Non-GST tax and payment_status
                foreach ($ordersToSettle as $o) {
                    $sub = (float) $o->subtotal;
                    $cgstAmt = $isGst ? round(($sub * $cgstPercent) / 100, 2) : 0;
                    $sgstAmt = $isGst ? round(($sub * $sgstPercent) / 100, 2) : 0;
                    $taxAmt = $cgstAmt + $sgstAmt;

                    $o->update([
                        'bill_type' => $billType,
                        'is_gst' => $isGst,
                        'cgst' => $cgstAmt,
                        'sgst' => $sgstAmt,
                        'tax' => $taxAmt,
                        'total' => round($sub + $taxAmt, 2),
                        'payment_status' => ($isPaid || $o->payment_status === 'Paid') ? 'Paid' : 'Pending',
                        'status' => $isPaid ? 'Completed' : $o->status
                    ]);
                }

                // Filter out already paid orders to prevent double charging
                $unpaidOrders = $ordersToSettle->where('payment_status', '!=', 'Paid');
                // If we just marked them Paid above, compute from all ordersToSettle without existing invoice
                $grossTotal = $isPaid ? $ordersToSettle->sum('total') : $unpaidOrders->sum('total');
                $finalTotal = max(0, $grossTotal - $discount);

                // Generate Official Organization Invoice ONLY for orders that don't have one
                $ordersWithoutInvoice = $ordersToSettle->whereNull('invoice_id');
                
                if ($ordersWithoutInvoice->isNotEmpty()) {
                    try {
                        $invoiceItems = [];
                        foreach ($ordersWithoutInvoice as $o) {
                            foreach ($o->items as $item) {
                                $invoiceItems[] = [
                                    'name' => $item->name_snapshot,
                                    'unit_price' => $item->price_snapshot,
                                    'quantity' => $item->quantity,
                                    'tax_rate' => 0
                                ];
                            }
                        }

                        $invoiceData = [
                            'organization_id' => $orgId,
                            'location_id' => $order->location_id,
                            'client_id' => null,
                            'bill_type' => $billType,
                            'is_gst' => $isGst,
                            'invoice_date' => now()->toDateString(),
                            'items' => $invoiceItems,
                            'discount' => $discount,
                            'amount_paid' => $isPaid ? $finalTotal : 0,
                            'payment_method' => $request->input('payment_method', 'Cash'),
                            'status' => $isPaid ? 'Paid' : 'Due',
                            'notes' => "Restaurant Order #{$order->order_number} (" . ($order->table->name ?? 'Takeaway') . ")"
                        ];

                        $invoice = InvoiceService::createInvoice($invoiceData);
                        
                        // Link invoice to settled orders
                        foreach ($ordersWithoutInvoice as $o) {
                            $o->update(['invoice_id' => $invoice->id]);
                        }
                    } catch (\Exception $ex) {
                        Log::error('Invoice auto-creation note: ' . $ex->getMessage());
                    }
                }
            });

            return response()->json([
                'success' => true,
                'message' => 'Payment settled & Bill generated successfully!',
                'print_receipt_url' => route('organization.menu.pos.orders.print-receipt', $order)
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 422);
        }
    }

    public function cancelOrder(RestaurantOrder $order)
    {
        $orgId = auth()->user()->organization_id;
        abort_if($order->organization_id !== $orgId, 403);

        try {
            DB::transaction(function () use ($order, $orgId) {
                // Restore stock and cancel current order
                RestaurantStockService::restoreForOrder($order, 'Waiter order cancelled');
                $order->update([
                    'status' => 'Cancelled'
                ]);

                // Also cancel any uncompleted active orders for this table to ensure table is 100% vacant
                if ($order->restaurant_table_id) {
                    $otherActive = RestaurantOrder::where('organization_id', $orgId)
                        ->where('restaurant_table_id', $order->restaurant_table_id)
                        ->whereNotIn('status', ['Cancelled', 'Completed'])
                        ->get();
                    foreach ($otherActive as $other) {
                        RestaurantStockService::restoreForOrder($other, 'Table order cancelled');
                        $other->update(['status' => 'Cancelled']);
                    }
                }
            });

            return response()->json([
                'success' => true,
                'message' => 'Order cancelled successfully. Table is now vacant!'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 422);
        }
    }

    public function printReceipt(RestaurantOrder $order)
    {
        $orgId = auth()->user()->organization_id;
        abort_if($order->organization_id !== $orgId, 403);

        $order->load(['items', 'table', 'organization', 'location', 'invoice']);
        
        // Fetch all orders from the same invoice or same active table to combine items and totals on receipt
        $allOrders = collect([$order]);
        if ($order->invoice_id) {
            $otherOrders = RestaurantOrder::with('items')
                ->where('invoice_id', $order->invoice_id)
                ->where('id', '!=', $order->id)
                ->get();
            $allOrders = $allOrders->concat($otherOrders);
        } elseif ($order->restaurant_table_id) {
            $otherOrders = RestaurantOrder::with('items')
                ->where('organization_id', $orgId)
                ->where('restaurant_table_id', $order->restaurant_table_id)
                ->whereNotIn('status', ['Cancelled', 'Completed'])
                ->where('id', '!=', $order->id)
                ->get();
            $allOrders = $allOrders->concat($otherOrders);
        }

        return view('organization.menu.receipt', compact('order', 'allOrders'));
    }

    public function printKot(RestaurantOrder $order)
    {
        $orgId = auth()->user()->organization_id;
        abort_if($order->organization_id !== $orgId, 403);

        $order->load(['items', 'table', 'organization', 'location']);
        return view('organization.menu.kot_print', compact('order'));
    }
}
