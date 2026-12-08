<?php

use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

uses(LazilyRefreshDatabase::class);

it('requires authentication for payment endpoints', function () {
    $this->getJson('/api/payments')->assertUnauthorized();
    $this->postJson('/api/payments', [])->assertUnauthorized();
});

it('creates a Midtrans Snap payment for an order and isolates customer access', function () {
    config()->set('services.midtrans.server_key', 'SB-Mid-server-test-key');
    config()->set('services.midtrans.is_production', false);

    Http::fake([
        'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'token' => 'snap-token-123',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-123',
        ], 201),
    ]);

    $userA = User::factory()->create(['phone_number' => '081234567950', 'role' => 'customer']);
    $customerA = Customer::create(['user_id' => $userA->id, 'company_name' => 'Co A']);

    $userB = User::factory()->create(['phone_number' => '081234567951', 'role' => 'customer']);
    $customerB = Customer::create(['user_id' => $userB->id, 'company_name' => 'Co B']);

    $orderA = Order::create([
        'order_number' => 'ORD-PAY-001',
        'customer_id' => $customerA->id,
        'shipping_address' => 'Jl. Merdeka No. 1',
        'total_amount' => 500000,
    ]);
    $orderB = Order::create([
        'order_number' => 'ORD-PAY-002',
        'customer_id' => $customerB->id,
        'shipping_address' => 'Jl. Merdeka No. 2',
        'total_amount' => 300000,
    ]);

    Sanctum::actingAs($userA);

    $this->postJson('/api/payments', ['order_id' => $orderB->id])->assertForbidden();

    $createResponse = $this->postJson('/api/payments', [
        'order_id' => $orderA->id,
        'payment_method' => 'bank_transfer',
    ]);

    $createResponse->assertCreated()
        ->assertJsonPath('message', 'Payment created successfully.')
        ->assertJsonPath('data.payment_gateway', 'midtrans')
        ->assertJsonPath('data.transaction_status', 'pending')
        ->assertJsonPath('data.snap_token', 'snap-token-123')
        ->assertJsonPath('data.redirect_url', 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-123');

    $payment = Payment::firstOrFail();

    $this->getJson('/api/payments')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/payments/{$payment->id}")->assertOk();
    $this->patchJson("/api/payments/{$payment->id}", ['transaction_status' => 'settlement'])->assertForbidden();
    $this->deleteJson("/api/payments/{$payment->id}")->assertForbidden();
});

it('processes valid Midtrans webhook notifications and rejects invalid signatures', function () {
    $serverKey = 'SB-Mid-server-test-key';
    config()->set('services.midtrans.server_key', $serverKey);

    $user = User::factory()->create(['phone_number' => '081234567952', 'role' => 'customer']);
    $customer = Customer::create(['user_id' => $user->id, 'company_name' => 'Co C']);
    $order = Order::create([
        'order_number' => 'ORD-PAY-003',
        'customer_id' => $customer->id,
        'shipping_address' => 'Jl. Sudirman No. 3',
        'total_amount' => 750000,
    ]);
    $payment = Payment::create([
        'order_id' => $order->id,
        'payment_gateway' => 'midtrans',
        'gateway_order_id' => 'ORD-PAY-003-ABC123',
        'transaction_status' => 'pending',
        'gross_amount' => 750000,
        'currency' => 'IDR',
    ]);

    $this->postJson('/api/payments/midtrans/notification', [
        'order_id' => $payment->gateway_order_id,
        'status_code' => '200',
        'gross_amount' => '750000.00',
        'signature_key' => 'invalid-signature',
        'transaction_status' => 'settlement',
    ])->assertForbidden();

    $validSignature = hash('sha512', $payment->gateway_order_id.'200'.'750000.00'.$serverKey);

    $this->postJson('/api/payments/midtrans/notification', [
        'order_id' => $payment->gateway_order_id,
        'status_code' => '200',
        'gross_amount' => '750000.00',
        'signature_key' => $validSignature,
        'transaction_status' => 'settlement',
        'fraud_status' => 'accept',
        'transaction_id' => 'MID-TX-001',
        'payment_type' => 'qris',
    ])->assertOk()
        ->assertJsonPath('message', 'Notification processed successfully.');

    expect($payment->refresh()->transaction_status)->toBe('settlement');
    expect($payment->payment_method)->toBe('qris');
    expect($order->refresh()->payment_status)->toBe('paid');
});

it('allows admins to update and delete non-settled payments and blocks deleting settled payments', function () {
    $admin = User::factory()->create(['phone_number' => '081234567953', 'role' => 'admin']);
    $customerUser = User::factory()->create(['phone_number' => '081234567954', 'role' => 'customer']);
    $customer = Customer::create(['user_id' => $customerUser->id, 'company_name' => 'Co D']);

    $order = Order::create([
        'order_number' => 'ORD-PAY-004',
        'customer_id' => $customer->id,
        'shipping_address' => 'Jl. Thamrin No. 4',
        'total_amount' => 250000,
    ]);

    $settledPayment = Payment::create([
        'order_id' => $order->id,
        'payment_gateway' => 'midtrans',
        'gateway_order_id' => 'ORD-PAY-004-SET',
        'transaction_status' => 'settlement',
        'gross_amount' => 250000,
        'currency' => 'IDR',
    ]);

    $pendingPayment = Payment::create([
        'order_id' => $order->id,
        'payment_gateway' => 'midtrans',
        'gateway_order_id' => 'ORD-PAY-004-PEN',
        'transaction_status' => 'pending',
        'gross_amount' => 250000,
        'currency' => 'IDR',
    ]);

    Sanctum::actingAs($admin);

    $this->deleteJson("/api/payments/{$settledPayment->id}")
        ->assertStatus(409);

    $this->patchJson("/api/payments/{$pendingPayment->id}", [
        'transaction_status' => 'expire',
    ])->assertOk()
        ->assertJsonPath('data.transaction_status', 'expire');

    $this->deleteJson("/api/payments/{$pendingPayment->id}")->assertNoContent();
    $this->assertModelMissing($pendingPayment);
});
