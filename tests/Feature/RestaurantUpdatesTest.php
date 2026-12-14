<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Location;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Organization;
use App\Models\OrganizationSubscription;
use App\Models\Plan;
use App\Models\RestaurantIngredient;
use App\Models\RestaurantOrder;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RestaurantUpdatesTest extends TestCase
{
    use RefreshDatabase;

    private function setupRestaurantContext(): array
    {
        $org = Organization::create([
            'name' => 'Spice Villa',
            'gst_number' => '24ABCDE1234F1Z5',
            'cgst_percent' => 2.5,
            'sgst_percent' => 2.5,
        ]);

        $user = User::factory()->create(['organization_id' => $org->id]);
        $role = Role::create(['organization_id' => $org->id, 'name' => 'Organization Admin']);
        $user->roles()->attach($role);

        $location = Location::create(['organization_id' => $org->id, 'name' => 'Main Kitchen', 'is_active' => true]);

        $plan = Plan::create(['name' => 'Restaurant POS']);
        $plan->features()->create(['feature_code' => 'module_restaurant', 'feature_value' => 'true']);
        OrganizationSubscription::create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addYear(),
        ]);

        $this->actingAs($user)->withSession(['active_location_id' => $location->id]);

        return [$org, $location, $user];
    }

    public function test_kitchen_stock_management_and_unit_adjustment(): void
    {
        [$org, $location] = $this->setupRestaurantContext();

        $this->post(route('organization.menu.stock.store'), [
            'name' => 'Rice',
            'unit' => 'kg',
            'current_stock' => 20,
            'min_stock_level' => 5,
            'cost_per_unit' => 60,
        ])->assertSessionHasNoErrors();

        $rice = RestaurantIngredient::where('name', 'Rice')->firstOrFail();
        $this->assertEquals(20.0, (float) $rice->current_stock);

        // Add 500 gm -> 20.500 kg
        $this->post(route('organization.menu.stock.adjust', $rice), [
            'type' => 'in',
            'quantity' => 500,
            'input_unit' => 'gm',
            'notes' => 'Extra bag',
        ])->assertSessionHasNoErrors();

        $this->assertEquals(20.5, (float) $rice->fresh()->current_stock);

        // Verify Stock Index and History pages render cleanly
        $this->get(route('organization.menu.stock.index'))
            ->assertStatus(200)
            ->assertSee('Rice');

        $this->get(route('organization.menu.stock.history'))
            ->assertStatus(200)
            ->assertSee('Extra bag');
    }

    public function test_dish_recipe_auto_deducts_and_restores_stock_on_order_and_cancel(): void
    {
        [$org, $location] = $this->setupRestaurantContext();

        $paneer = RestaurantIngredient::create([
            'organization_id' => $org->id,
            'location_id' => $location->id,
            'name' => 'Paneer',
            'unit' => 'kg',
            'current_stock' => 5.000,
        ]);
        $butter = RestaurantIngredient::create([
            'organization_id' => $org->id,
            'location_id' => $location->id,
            'name' => 'Butter',
            'unit' => 'kg',
            'current_stock' => 2.000,
        ]);
        $tomato = RestaurantIngredient::create([
            'organization_id' => $org->id,
            'location_id' => $location->id,
            'name' => 'Tomato',
            'unit' => 'kg',
            'current_stock' => 5.000,
        ]);

        $cat = MenuCategory::create([
            'organization_id' => $org->id,
            'location_id' => $location->id,
            'name' => 'Main Course',
        ]);
        $dish = MenuItem::create([
            'menu_category_id' => $cat->id,
            'name' => 'Paneer Tikka Masala',
            'price' => 250,
            'is_available' => true,
            'is_active' => true,
        ]);

        // Save recipe: 200 gm paneer, 50 gm butter, 50 gm tomato
        $this->post(route('organization.menu.items.recipe', $dish), [
            'ingredients' => [
                ['restaurant_ingredient_id' => $paneer->id, 'quantity' => 200, 'unit' => 'gm'],
                ['restaurant_ingredient_id' => $butter->id, 'quantity' => 50, 'unit' => 'gm'],
                ['restaurant_ingredient_id' => $tomato->id, 'quantity' => 50, 'unit' => 'gm'],
            ],
        ])->assertSessionHasNoErrors();

        // Place order for 2 plates via Counter
        $res = $this->postJson(route('organization.menu.counter.orders.save'), [
            'customer_name' => 'Rahul',
            'order_type' => 'Takeaway',
            'items' => [
                ['menu_item_id' => $dish->id, 'quantity' => 2],
            ],
        ])->assertStatus(200);

        $orderId = $res->json('order.id');

        // 2 plates => 400 gm = 0.400 kg paneer, 100 gm = 0.100 kg butter, 100 gm = 0.100 kg tomato
        $this->assertEquals(4.6, (float) $paneer->fresh()->current_stock);
        $this->assertEquals(1.9, (float) $butter->fresh()->current_stock);
        $this->assertEquals(4.9, (float) $tomato->fresh()->current_stock);

        // Cancel order => stock restored
        $this->postJson(route('organization.menu.counter.orders.cancel', $orderId))
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertEquals(5.0, (float) $paneer->fresh()->current_stock);
        $this->assertEquals(2.0, (float) $butter->fresh()->current_stock);
        $this->assertEquals(5.0, (float) $tomato->fresh()->current_stock);
    }

    public function test_gst_and_non_gst_bills_have_separate_series_and_can_be_edited_and_deleted(): void
    {
        [$org, $location] = $this->setupRestaurantContext();

        $cat = MenuCategory::create([
            'organization_id' => $org->id,
            'location_id' => $location->id,
            'name' => 'Starters',
        ]);
        $dish = MenuItem::create([
            'menu_category_id' => $cat->id,
            'name' => 'Paneer Tikka',
            'price' => 200,
            'is_available' => true,
            'is_active' => true,
        ]);

        // 1. Order 1 -> Settled WITH GST (GST-00001)
        $r1 = $this->postJson(route('organization.menu.counter.orders.save'), [
            'customer_name' => 'Guest 1',
            'items' => [['menu_item_id' => $dish->id, 'quantity' => 1]],
        ])->assertStatus(200);
        $order1Id = $r1->json('order.id');

        $this->postJson(route('organization.menu.counter.orders.settle', $order1Id), [
            'payment_method' => 'Cash',
            'bill_type' => 'gst',
        ])->assertStatus(200);

        $inv1 = RestaurantOrder::find($order1Id)->invoice;
        $this->assertNotNull($inv1);
        $this->assertEquals('GST-00001', $inv1->invoice_number);
        $this->assertEquals('gst', $inv1->bill_type);
        $this->assertEquals(10.0, (float) $inv1->tax); // 5% of 200
        $this->assertEquals(210.0, (float) $inv1->grand_total);

        // 2. Order 2 -> Settled WITHOUT GST (BILL-00001)
        $r2 = $this->postJson(route('organization.menu.counter.orders.save'), [
            'customer_name' => 'Guest 2',
            'items' => [['menu_item_id' => $dish->id, 'quantity' => 1]],
        ])->assertStatus(200);
        $order2Id = $r2->json('order.id');

        $this->postJson(route('organization.menu.counter.orders.settle', $order2Id), [
            'payment_method' => 'UPI',
            'bill_type' => 'non_gst',
        ])->assertStatus(200);

        $inv2 = RestaurantOrder::find($order2Id)->invoice;
        $this->assertNotNull($inv2);
        $this->assertEquals('BILL-00001', $inv2->invoice_number);
        $this->assertEquals('non_gst', $inv2->bill_type);
        $this->assertFalse($inv2->is_gst);
        $this->assertEquals(0.0, (float) $inv2->tax);
        $this->assertEquals(0.0, (float) $inv2->effective_cgst);
        $this->assertEquals(200.0, (float) $inv2->grand_total);

        // 3. Order 3 -> Settled WITH GST (GST-00002, independent of BILL-00001!)
        $r3 = $this->postJson(route('organization.menu.counter.orders.save'), [
            'customer_name' => 'Guest 3',
            'items' => [['menu_item_id' => $dish->id, 'quantity' => 1]],
        ])->assertStatus(200);
        $order3Id = $r3->json('order.id');

        $this->postJson(route('organization.menu.counter.orders.settle', $order3Id), [
            'payment_method' => 'Card',
            'bill_type' => 'gst',
        ])->assertStatus(200);

        $inv3 = RestaurantOrder::find($order3Id)->invoice;
        $this->assertEquals('GST-00002', $inv3->invoice_number);

        // 4. Restaurant Invoices Index, Show, Edit, Update, Delete
        $this->get(route('organization.menu.invoices.index'))
            ->assertStatus(200)
            ->assertSee('GST-00001')
            ->assertSee('BILL-00001')
            ->assertSee('GST-00002');

        $this->get(route('organization.menu.invoices.show', $inv2))
            ->assertStatus(200)
            ->assertSee('BILL-00001');

        $this->get(route('organization.menu.invoices.edit', $inv2))
            ->assertStatus(200)
            ->assertSee('BILL-00001');

        // Also verify Menu Builder, Waiter POS, Counter Billing, and Thermal Receipt render cleanly
        $this->get(route('organization.menu.index'))->assertStatus(200);
        $this->get(route('organization.menu.pos.index'))->assertStatus(200);
        $this->get(route('organization.menu.counter.index'))->assertStatus(200);
        $this->get(route('organization.menu.pos.orders.print-receipt', $order2Id))
            ->assertStatus(200)
            ->assertSee('BILL-00001')
            ->assertSee('BILL (NON-GST)');

        // Edit inv2 qty from 1 to 2 (still non_gst)
        $this->put(route('organization.menu.invoices.update', $inv2), [
            'invoice_date' => now()->toDateString(),
            'bill_type' => 'non_gst',
            'status' => 'Paid',
            'discount' => 0,
            'amount_paid' => 400,
            'items' => [
                ['name' => 'Paneer Tikka', 'quantity' => 2, 'unit_price' => 200],
            ],
        ])->assertRedirect(route('organization.menu.invoices.show', $inv2));

        $this->assertEquals(400.0, (float) $inv2->fresh()->grand_total);
        $this->assertEquals(0.0, (float) $inv2->fresh()->tax);

        // Delete inv2
        $this->delete(route('organization.menu.invoices.destroy', $inv2))
            ->assertRedirect(route('organization.menu.invoices.index'));

        $this->assertDatabaseMissing('invoices', ['id' => $inv2->id]);
    }

    public function test_gst_and_non_gst_bill_reports_download_with_custom_date_range(): void
    {
        [$org, $location] = $this->setupRestaurantContext();

        $gstOld = Invoice::create([
            'organization_id' => $org->id,
            'location_id' => $location->id,
            'invoice_number' => 'GST-00001',
            'bill_type' => 'gst',
            'is_gst' => true,
            'invoice_date' => '2026-12-01',
            'subtotal' => 100,
            'cgst' => 2.5,
            'sgst' => 2.5,
            'tax' => 5,
            'grand_total' => 105,
            'amount_paid' => 105,
            'status' => 'Paid',
        ]);

        $gstInRange = Invoice::create([
            'organization_id' => $org->id,
            'location_id' => $location->id,
            'invoice_number' => 'GST-00002',
            'bill_type' => 'gst',
            'is_gst' => true,
            'invoice_date' => '2026-12-10',
            'subtotal' => 200,
            'cgst' => 5,
            'sgst' => 5,
            'tax' => 10,
            'grand_total' => 210,
            'amount_paid' => 210,
            'status' => 'Paid',
        ]);

        $nonGstInRange = Invoice::create([
            'organization_id' => $org->id,
            'location_id' => $location->id,
            'invoice_number' => 'BILL-00001',
            'bill_type' => 'non_gst',
            'is_gst' => false,
            'invoice_date' => '2026-12-10',
            'subtotal' => 300,
            'cgst' => 0,
            'sgst' => 0,
            'tax' => 0,
            'grand_total' => 300,
            'amount_paid' => 300,
            'status' => 'Paid',
        ]);

        // 1. GST Bill Report (CSV) for 2026-12-05 to 2026-12-14 -> only GST-00002
        $gstCsv = $this->get(route('organization.menu.invoices.download-report', [
            'bill_type' => 'gst',
            'start_date' => '2026-12-05',
            'end_date' => '2026-12-14',
            'format' => 'csv',
        ]));
        $gstCsv->assertStatus(200);
        $csvContent = $gstCsv->streamedContent();
        $this->assertStringContainsString('GST-00002', $csvContent);
        $this->assertStringNotContainsString('GST-00001', $csvContent);
        $this->assertStringNotContainsString('BILL-00001', $csvContent);

        // 2. Non-GST Bill Report (CSV) for 2026-12-05 to 2026-12-14 -> only BILL-00001
        $nonGstCsv = $this->get(route('organization.menu.invoices.download-report', [
            'bill_type' => 'non_gst',
            'start_date' => '2026-12-05',
            'end_date' => '2026-12-14',
            'format' => 'csv',
        ]));
        $nonGstCsv->assertStatus(200);
        $nonGstContent = $nonGstCsv->streamedContent();
        $this->assertStringContainsString('BILL-00001', $nonGstContent);
        $this->assertStringNotContainsString('GST-00002', $nonGstContent);

        // 3. PDF Downloads for both GST and Non-GST
        $this->get(route('organization.menu.invoices.download-report', [
            'bill_type' => 'gst',
            'start_date' => '2026-12-05',
            'end_date' => '2026-12-14',
            'format' => 'pdf',
        ]))->assertStatus(200)->assertHeader('content-type', 'application/pdf');

        $this->get(route('organization.menu.invoices.download-report', [
            'bill_type' => 'non_gst',
            'start_date' => '2026-12-05',
            'end_date' => '2026-12-14',
            'format' => 'pdf',
        ]))->assertStatus(200)->assertHeader('content-type', 'application/pdf');
    }

    public function test_retail_invoices_support_gst_and_non_gst_separate_series(): void
    {
        $org = Organization::create([
            'name' => 'Retail Mart',
            'gst_number' => '24RETAIL1234F1Z5',
            'cgst_percent' => 9,
            'sgst_percent' => 9,
        ]);
        $user = User::factory()->create(['organization_id' => $org->id]);
        $role = Role::create(['organization_id' => $org->id, 'name' => 'Organization Admin']);
        $user->roles()->attach($role);

        $location = Location::create(['organization_id' => $org->id, 'name' => 'Main Store', 'is_active' => true]);

        $plan = Plan::create(['name' => 'Retail Pro']);
        $plan->features()->create(['feature_code' => 'module_retail', 'feature_value' => 'true']);
        $plan->features()->create(['feature_code' => 'max_invoices_per_month', 'feature_value' => 'Unlimited']);
        OrganizationSubscription::create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addYear(),
        ]);

        $product = \App\Models\Product::create([
            'organization_id' => $org->id,
            'name' => 'Wireless Mouse',
            'selling_price' => 500,
            'is_active' => true,
        ]);
        \App\Models\InventoryStock::create([
            'organization_id' => $org->id,
            'location_id' => $location->id,
            'product_id' => $product->id,
            'quantity' => 50,
        ]);

        $this->actingAs($user)->withSession(['active_location_id' => $location->id]);

        $this->get(route('organization.invoices.create'))->assertStatus(200);

        // 1. Retail GST Bill -> GST-00001 (18% GST on 500 = 90)
        $this->postJson(route('organization.invoices.store'), [
            'invoice_date' => now()->toDateString(),
            'status' => 'Paid',
            'bill_type' => 'gst',
            'amount_paid' => 590,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertStatus(200)->assertJson(['success' => true]);

        $gstInv = Invoice::where('organization_id', $org->id)->where('bill_type', 'gst')->firstOrFail();
        $this->assertEquals('GST-00001', $gstInv->invoice_number);
        $this->assertEquals(90.0, (float) $gstInv->tax);
        $this->assertEquals(590.0, (float) $gstInv->grand_total);

        // 2. Retail Non-GST Bill -> BILL-00001 (0% GST)
        $this->postJson(route('organization.invoices.store'), [
            'invoice_date' => now()->toDateString(),
            'status' => 'Paid',
            'bill_type' => 'non_gst',
            'amount_paid' => 500,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertStatus(200)->assertJson(['success' => true]);

        $nonGstInv = Invoice::where('organization_id', $org->id)->where('bill_type', 'non_gst')->firstOrFail();
        $this->assertEquals('BILL-00001', $nonGstInv->invoice_number);
        $this->assertEquals(0.0, (float) $nonGstInv->tax);
        $this->assertEquals(500.0, (float) $nonGstInv->grand_total);

        // 3. Second Retail GST Bill -> GST-00002 (independent of BILL-00001)
        $this->postJson(route('organization.invoices.store'), [
            'invoice_date' => now()->toDateString(),
            'status' => 'Paid',
            'bill_type' => 'gst',
            'amount_paid' => 590,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertStatus(200)->assertJson(['success' => true]);

        $gstInv2 = Invoice::where('organization_id', $org->id)->where('invoice_number', 'GST-00002')->firstOrFail();
        $this->assertEquals('gst', $gstInv2->bill_type);

        // 4. Retail Index filter
        $this->get(route('organization.invoices.index', ['bill_type' => 'non_gst']))
            ->assertStatus(200)
            ->assertSee('BILL-00001')
            ->assertDontSee('GST-00002');
    }
}
