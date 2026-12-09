<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            if (!Schema::hasColumn('invoices', 'bill_type')) {
                $table->string('bill_type', 20)->default('gst')->after('invoice_number'); // 'gst' or 'non_gst'
            }
            if (!Schema::hasColumn('invoices', 'is_gst')) {
                $table->boolean('is_gst')->default(true)->after('bill_type');
            }
        });

        Schema::table('restaurant_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('restaurant_orders', 'bill_type')) {
                $table->string('bill_type', 20)->default('gst')->after('order_number'); // 'gst' or 'non_gst'
            }
            if (!Schema::hasColumn('restaurant_orders', 'is_gst')) {
                $table->boolean('is_gst')->default(true)->after('bill_type');
            }
            if (!Schema::hasColumn('restaurant_orders', 'stock_deducted')) {
                $table->boolean('stock_deducted')->default(false)->after('is_gst');
            }
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $cols = array_filter(['bill_type', 'is_gst'], fn($c) => Schema::hasColumn('invoices', $c));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('restaurant_orders', function (Blueprint $table) {
            $cols = array_filter(['bill_type', 'is_gst', 'stock_deducted'], fn($c) => Schema::hasColumn('restaurant_orders', $c));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
    }
};
