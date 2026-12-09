<?php

namespace App\Services;

use App\Models\MenuItemIngredient;
use App\Models\RestaurantIngredient;
use App\Models\RestaurantOrder;
use App\Models\RestaurantStockMovement;
use Illuminate\Support\Facades\DB;

class RestaurantStockService
{
    /**
     * Supported units grouped by compatible dimension.
     */
    public const UNIT_CONVERSIONS = [
        'kg'  => ['base' => 'gm', 'factor' => 1000],
        'gm'  => ['base' => 'gm', 'factor' => 1],
        'l'   => ['base' => 'ml', 'factor' => 1000],
        'ml'  => ['base' => 'ml', 'factor' => 1],
        'pcs' => ['base' => 'pcs', 'factor' => 1],
    ];

    /**
     * Convert a quantity from one unit to another (e.g. 200 gm -> 0.200 kg).
     */
    public static function convertQuantity(float $quantity, string $fromUnit, string $toUnit): float
    {
        $from = strtolower(trim($fromUnit));
        $to = strtolower(trim($toUnit));

        if ($from === $to) {
            return round($quantity, 3);
        }

        $fromDef = self::UNIT_CONVERSIONS[$from] ?? null;
        $toDef = self::UNIT_CONVERSIONS[$to] ?? null;

        if ($fromDef && $toDef && $fromDef['base'] === $toDef['base']) {
            $inBase = $quantity * $fromDef['factor'];
            return round($inBase / $toDef['factor'], 3);
        }

        return round($quantity, 3);
    }

    /**
     * Get compatible units for a given ingredient unit.
     */
    public static function compatibleUnits(string $unit): array
    {
        $u = strtolower(trim($unit));
        return match ($u) {
            'kg', 'gm' => ['kg', 'gm'],
            'l', 'ml'  => ['l', 'ml'],
            default    => ['pcs'],
        };
    }

    /**
     * Adjust ingredient stock atomically and log the movement.
     */
    public static function adjustStock(
        RestaurantIngredient $ingredient,
        float $delta,
        string $type,
        ?string $notes = null,
        ?string $reference = null,
        ?int $orderId = null,
        ?int $userId = null
    ): RestaurantStockMovement {
        if (abs($delta) < 0.0001) {
            throw new \InvalidArgumentException('Stock adjustment quantity cannot be zero.');
        }

        return DB::transaction(function () use ($ingredient, $delta, $type, $notes, $reference, $orderId, $userId) {
            $locked = RestaurantIngredient::where('id', $ingredient->id)->lockForUpdate()->firstOrFail();

            $newBalance = round((float) $locked->current_stock + $delta, 3);
            $locked->update(['current_stock' => $newBalance]);

            return RestaurantStockMovement::create([
                'organization_id' => $locked->organization_id,
                'location_id' => $locked->location_id,
                'restaurant_ingredient_id' => $locked->id,
                'user_id' => $userId ?? auth()->id(),
                'restaurant_order_id' => $orderId,
                'type' => $type,
                'quantity' => round($delta, 3),
                'balance_after' => $newBalance,
                'reference' => $reference,
                'notes' => $notes,
            ]);
        });
    }

    /**
     * Deduct all recipe ingredients for a RestaurantOrder (idempotent).
     */
    public static function deductForOrder(RestaurantOrder $order): void
    {
        if ($order->stock_deducted) {
            return;
        }

        DB::transaction(function () use ($order) {
            $lockedOrder = RestaurantOrder::with('items')->where('id', $order->id)->lockForUpdate()->first();
            if (!$lockedOrder || $lockedOrder->stock_deducted) {
                return;
            }

            foreach ($lockedOrder->items as $orderItem) {
                if (!$orderItem->menu_item_id) {
                    continue;
                }

                // Prefer variant-specific recipe if variant is selected and has ingredients
                $recipes = collect();
                if ($orderItem->menu_item_variant_id) {
                    $recipes = MenuItemIngredient::with('ingredient')
                        ->where('menu_item_id', $orderItem->menu_item_id)
                        ->where('menu_item_variant_id', $orderItem->menu_item_variant_id)
                        ->get();
                }

                if ($recipes->isEmpty()) {
                    $recipes = MenuItemIngredient::with('ingredient')
                        ->where('menu_item_id', $orderItem->menu_item_id)
                        ->whereNull('menu_item_variant_id')
                        ->get();
                }

                foreach ($recipes as $recipe) {
                    if (!$recipe->ingredient) {
                        continue;
                    }

                    $usedQty = (float) $recipe->quantity * (int) $orderItem->quantity;
                    $deltaInIngredientUnit = self::convertQuantity($usedQty, $recipe->unit, $recipe->ingredient->unit);

                    if ($deltaInIngredientUnit > 0) {
                        self::adjustStock(
                            $recipe->ingredient,
                            -abs($deltaInIngredientUnit),
                            'out',
                            "Auto-deducted for {$orderItem->name_snapshot} x{$orderItem->quantity} ({$recipe->quantity} {$recipe->unit}/dish)",
                            "Order #{$lockedOrder->order_number}",
                            $lockedOrder->id
                        );
                    }
                }
            }

            $lockedOrder->update(['stock_deducted' => true]);
        });
    }

    /**
     * Restore previously deducted ingredients for a RestaurantOrder (e.g. on cancel or edit).
     */
    public static function restoreForOrder(RestaurantOrder $order, string $reason = 'Order cancelled'): void
    {
        if (!$order->stock_deducted) {
            return;
        }

        DB::transaction(function () use ($order, $reason) {
            $lockedOrder = RestaurantOrder::where('id', $order->id)->lockForUpdate()->first();
            if (!$lockedOrder || !$lockedOrder->stock_deducted) {
                return;
            }

            $outMovements = RestaurantStockMovement::with('ingredient')
                ->where('restaurant_order_id', $lockedOrder->id)
                ->where('type', 'out')
                ->get();

            foreach ($outMovements as $movement) {
                if (!$movement->ingredient) {
                    continue;
                }

                $restoreQty = abs((float) $movement->quantity);
                if ($restoreQty > 0) {
                    self::adjustStock(
                        $movement->ingredient,
                        $restoreQty,
                        'in',
                        "{$reason} - restored from Order #{$lockedOrder->order_number}",
                        "Restore #{$lockedOrder->order_number}",
                        $lockedOrder->id
                    );
                }
            }

            $lockedOrder->update(['stock_deducted' => false]);
        });
    }
}
