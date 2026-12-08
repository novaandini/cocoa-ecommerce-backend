<?php

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

uses(LazilyRefreshDatabase::class);

it('requires authentication for shipment endpoints', function () {
    $this->getJson('/api/shipments')->assertUnauthorized();
    $this->postJson('/api/shipments', [])->assertUnauthorized();
});

it('creates a shipment via Biteship and tracks it', function () {
    config()->set('services.biteship.api_key', 'biteship_test_key');
    config()->set('services.biteship.base_url', 'https://api.biteship.com/v1');
    config()->set('services.biteship.origin_postal_code', '82218');
    config()->set('services.biteship.origin_contact_phone', '081234560000');

    Http::fake([
        'https://api.biteship.com/v1/orders' => Http::response([
            'id' => 'biteship-order-123',
            'status' => 'confirmed',
            'courier' => [
                'company' => 'jne',
                'type' => 'reg',
                'waybill_id' => 'JNE-WAYBILL-001',
            ],
        ], 200),
        'https://api.biteship.com/v1/trackings/JNE-WAYBILL-001/couriers/jne' => Http::response([
            'success' => true,
            'waybill_id' => 'JNE-WAYBILL-001',
            'status' => 'delivered',
            'history' => [
                ['note' => 'Delivered to recipient'],
            ],
        ], 200),
    ]);

    $admin = User::factory()->create(['phone_number' => '081234567960', 'role' => 'admin']);
    $customerUser = User::factory()->create(['phone_number' => '081234567961', 'role' => 'customer']);
    $customer = Customer::create(['user_id' => $customerUser->id, 'company_name' => 'Co Ship']);

    $product = Product::create([
        'product_code' => 'P060',
        'product_name' => 'Cocoa Ship Bean',
        'product_type' => 'fermented',
        'grade' => 'A',
        'price_per_kg' => 200000,
    ]);

    $order = Order::create([
        'order_number' => 'ORD-SHIP-001',
        'customer_id' => $customer->id,
        'shipping_address' => 'Jl. Sudirman No. 10, Jakarta',
        'total_amount' => 400000,
    ]);
    $order->orderItems()->create([
        'product_id' => $product->id,
        'quantity_kg' => 2,
        'price_per_kg' => 200000,
        'subtotal' => 400000,
    ]);

    Sanctum::actingAs($admin);

    $createResponse = $this->postJson('/api/shipments', [
        'order_id' => $order->id,
        'shipping_address' => 'Jl. Sudirman No. 10, Jakarta',
        'create_biteship_order' => true,
        'courier_company' => 'jne',
        'courier_type' => 'reg',
        'destination_postal_code' => 12190,
    ]);

    $createResponse->assertCreated()
        ->assertJsonPath('message', 'Shipment created successfully.')
        ->assertJsonPath('data.courier_name', 'JNE')
        ->assertJsonPath('data.tracking_number', 'JNE-WAYBILL-001')
        ->assertJsonPath('data.shipment_status', 'packed');

    $shipment = Shipment::firstOrFail();

    Sanctum::actingAs($customerUser);
    $this->getJson("/api/shipments/{$shipment->id}/track")
        ->assertOk()
        ->assertJsonPath('data.shipment_status', 'delivered')
        ->assertJsonPath('tracking.waybill_id', 'JNE-WAYBILL-001');
});

it('isolates customer shipment access and handles Biteship webhooks', function () {
    $userA = User::factory()->create(['phone_number' => '081234567962', 'role' => 'customer']);
    $customerA = Customer::create(['user_id' => $userA->id, 'company_name' => 'Co A']);

    $userB = User::factory()->create(['phone_number' => '081234567963', 'role' => 'customer']);
    $customerB = Customer::create(['user_id' => $userB->id, 'company_name' => 'Co B']);

    $orderA = Order::create([
        'order_number' => 'ORD-SHIP-002',
        'customer_id' => $customerA->id,
        'shipping_address' => 'Address A',
    ]);
    $orderB = Order::create([
        'order_number' => 'ORD-SHIP-003',
        'customer_id' => $customerB->id,
        'shipping_address' => 'Address B',
    ]);

    $shipmentA = Shipment::create([
        'order_id' => $orderA->id,
        'courier_name' => 'JNE',
        'tracking_number' => 'JNE-WH-001',
        'shipping_address' => 'Address A',
        'shipment_status' => 'packed',
    ]);
    $shipmentB = Shipment::create([
        'order_id' => $orderB->id,
        'courier_name' => 'JNE',
        'tracking_number' => 'JNE-WH-002',
        'shipping_address' => 'Address B',
        'shipment_status' => 'pending',
    ]);

    Sanctum::actingAs($userA);
    $this->getJson('/api/shipments')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/shipments/{$shipmentB->id}")->assertForbidden();
    $this->postJson('/api/shipments', [])->assertForbidden();

    $this->postJson('/api/shipments/biteship/webhook', [
        'courier_waybill_id' => 'JNE-WH-001',
        'status' => 'dropping_off',
    ])->assertOk()
        ->assertJsonPath('message', 'Webhook processed successfully.');

    expect($shipmentA->refresh()->shipment_status)->toBe('in_transit');
    expect($shipmentA->shipped_at)->not->toBeNull();
});

it('allows admins to update and delete non-shipped shipments and blocks deleting shipped ones', function () {
    $admin = User::factory()->create(['phone_number' => '081234567964', 'role' => 'admin']);
    $customerUser = User::factory()->create(['phone_number' => '081234567965', 'role' => 'customer']);
    $customer = Customer::create(['user_id' => $customerUser->id, 'company_name' => 'Co C']);

    $order1 = Order::create([
        'order_number' => 'ORD-SHIP-004',
        'customer_id' => $customer->id,
        'shipping_address' => 'Address 1',
    ]);
    $order2 = Order::create([
        'order_number' => 'ORD-SHIP-005',
        'customer_id' => $customer->id,
        'shipping_address' => 'Address 2',
    ]);

    $shipped = Shipment::create([
        'order_id' => $order1->id,
        'shipping_address' => 'Address 1',
        'shipment_status' => 'shipped',
    ]);
    $pending = Shipment::create([
        'order_id' => $order2->id,
        'shipping_address' => 'Address 2',
        'shipment_status' => 'pending',
    ]);

    Sanctum::actingAs($admin);

    $this->deleteJson("/api/shipments/{$shipped->id}")->assertStatus(409);

    $this->patchJson("/api/shipments/{$pending->id}", [
        'shipment_status' => 'packed',
        'notes' => 'Ready for pickup',
    ])->assertOk()
        ->assertJsonPath('data.shipment_status', 'packed');

    $this->deleteJson("/api/shipments/{$pending->id}")->assertNoContent();
    $this->assertModelMissing($pending);
});
