<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_ingredients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->string('name');
            $table->string('unit', 20)->default('kg'); // kg, gm, l, ml, pcs
            $table->decimal('current_stock', 14, 3)->default(0);
            $table->decimal('min_stock_level', 14, 3)->default(0);
            $table->decimal('cost_per_unit', 12, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organization_id', 'location_id', 'name'], 'restro_ing_org_loc_name_unique');
        });

        Schema::create('restaurant_stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->foreignId('restaurant_ingredient_id')->constrained('restaurant_ingredients')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('restaurant_order_id')->nullable()->constrained('restaurant_orders')->nullOnDelete();
            $table->string('type', 20); // in, out, adjustment
            $table->decimal('quantity', 14, 3); // positive for in, negative for out
            $table->decimal('balance_after', 14, 3)->default(0);
            $table->string('reference')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('menu_item_ingredients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_item_id')->constrained('menu_items')->cascadeOnDelete();
            $table->foreignId('menu_item_variant_id')->nullable()->constrained('menu_item_variants')->cascadeOnDelete();
            $table->foreignId('restaurant_ingredient_id')->constrained('restaurant_ingredients')->cascadeOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->string('unit', 20)->default('gm'); // kg, gm, l, ml, pcs
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_item_ingredients');
        Schema::dropIfExists('restaurant_stock_movements');
        Schema::dropIfExists('restaurant_ingredients');
    }
};
