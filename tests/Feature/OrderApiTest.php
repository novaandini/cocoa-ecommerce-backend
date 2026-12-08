<?php

use App\Models\Batch;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(LazilyRefreshDatabase::class);

it('requires authentication for order endpoints', function () {
    $this->getJson('/api/orders')->assertUnauthorized();
    $this->postJson('/api/orders', [])->assertUnauthorized();
});

it('allows a customer to place an order and view only their own orders', function () {
    $userA = User::factory()->create(['phone_number' => '081234567940', 'role' => 'customer']);
    $customerA = Customer::create(['user_id' => $userA->id, 'company_name' => 'Co A']);

    $userB = User::factory()->create(['phone_number' => '081234567941', 'role' => 'customer']);
    $customerB = Customer::create(['user_id' => $userB->id, 'company_name' => 'Co B']);

    $product = Product::create([
        'product_code' => 'P040',
        'product_name' => 'Cocoa Order Bean',
        'product_type' => 'fermented',
        'grade' => 'A',
        'price_per_kg' => 200000,
    ]);
    $batch = Batch::create([
        'product_id' => $product->id,
        'batch_code' => 'BATCH-ORD-001',
        'initial_quantity_kg' => 500,
        'available_quantity_kg' => 500,
    ]);

    $otherOrder = Order::create([
        'order_number' => 'ORD-OTHER-001',
        'customer_id' => $customerB->id,
        'shipping_address' => 'Other Address',
    ]);

    Sanctum::actingAs($userA);

    $createResponse = $this->postJson('/api/orders', [
        'shipping_address' => 'Jl. Merdeka No. 1, Jakarta',
        'shipping_fee' => 50000,
        'customer_notes' => 'Deliver in morning.',
        'items' => [
            [
                'product_id' => $product->id,
                'batch_id' => $batch->id,
                'quantity_kg' => 2.5,
            ],
        ],
    ]);

    $createResponse->assertCreated()
        ->assertJsonPath('message', 'Order created successfully.')
        ->assertJsonPath('data.customer_id', $customerA->id)
        ->assertJsonPath('data.order_status', 'submitted')
        ->assertJsonPath('data.total_amount', '550000.00')
        ->assertJsonCount(1, 'data.items')
        ->assertJsonCount(1, 'data.status_histories');

    $orderId = $createResponse->json('data.id');

    expect($batch->refresh()->available_quantity_kg)->toBe('497.500');
    $this->assertDatabaseHas('stock_movements', [
        'batch_id' => $batch->id,
        'order_id' => $orderId,
        'recorded_by' => $userA->id,
        'movement_type' => 'out',
        'quantity_kg' => '2.500',
    ]);

    $this->getJson('/api/orders')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $orderId);

    $this->getJson("/api/orders/{$otherOrder->id}")->assertForbidden();
    $this->patchJson("/api/orders/{$orderId}", ['order_status' => 'confirmed'])->assertForbidden();
    $this->deleteJson("/api/orders/{$orderId}")->assertForbidden();
});

it('allows admins to update order status, record history, manage items, and delete unused orders', function () {
    $admin = User::factory()->create(['phone_number' => '081234567942', 'role' => 'admin']);
    $customerUser = User::factory()->create(['phone_number' => '081234567943', 'role' => 'customer']);
    $customer = Customer::create(['user_id' => $customerUser->id, 'company_name' => 'Co C']);

    $product = Product::create([
        'product_code' => 'P041',
        'product_name' => 'Cocoa Admin Bean',
        'product_type' => 'non_fermented',
        'grade' => 'B',
        'price_per_kg' => 100000,
    ]);

    Sanctum::actingAs($admin);

    $orderResponse = $this->postJson('/api/orders', [
        'customer_id' => $customer->id,
        'shipping_address' => 'Jl. Sudirman No. 2, Jakarta',
        'shipping_fee' => 25000,
        'items' => [
            ['product_id' => $product->id, 'quantity_kg' => 3],
        ],
    ])->assertCreated();

    $orderId = $orderResponse->json('data.id');
    $itemId = $orderResponse->json('data.items.0.id');

    $this->patchJson("/api/orders/{$orderId}", [
        'order_status' => 'confirmed',
        'payment_status' => 'paid',
        'status_notes' => 'Payment verified.',
    ])->assertOk()
        ->assertJsonPath('data.order_status', 'confirmed')
        ->assertJsonPath('data.payment_status', 'paid')
        ->assertJsonCount(2, 'data.status_histories');

    $this->getJson("/api/orders/{$orderId}/status-histories")
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $this->patchJson("/api/orders/{$orderId}/items/{$itemId}", [
        'quantity_kg' => 5,
    ])->assertOk()
        ->assertJsonPath('data.subtotal', '500000.00');

    $this->getJson("/api/orders/{$orderId}")
        ->assertOk()
        ->assertJsonPath('data.total_amount', '525000.00');

    $this->deleteJson("/api/orders/{$orderId}/items/{$itemId}")
        ->assertStatus(409);

    $this->deleteJson("/api/orders/{$orderId}")->assertNoContent();
    expect(Order::find($orderId))->toBeNull();
});

it('returns 409 when deleting an order that has payments, shipments, or stock movements', function () {
    $admin = User::factory()->create(['phone_number' => '081234567944', 'role' => 'admin']);
    $customerUser = User::factory()->create(['phone_number' => '081234567945', 'role' => 'customer']);
    $customer = Customer::create(['user_id' => $customerUser->id, 'company_name' => 'Co D']);

    $order = Order::create([
        'order_number' => 'ORD-LOCKED-001',
        'customer_id' => $customer->id,
        'shipping_address' => 'Jl. Thamrin No. 5, Jakarta',
        'total_amount' => 100000,
    ]);

    $order->payments()->create([
        'payment_method' => 'bank_transfer',
        'amount' => 100000,
        'status' => 'paid',
    ]);

    Sanctum::actingAs($admin);

    $this->deleteJson("/api/orders/{$order->id}")
        ->assertStatus(409)
        ->assertJsonPath('message', 'This order cannot be deleted because it has payments, shipments, or stock movements.');
});
