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
}
