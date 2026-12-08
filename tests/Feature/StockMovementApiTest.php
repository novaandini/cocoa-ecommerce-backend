<?php

use App\Models\Batch;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(LazilyRefreshDatabase::class);

it('requires admin access for stock movement endpoints', function () {
    $customer = User::factory()->create([
        'phone_number' => '081234567970',
        'role' => 'customer',
    ]);

    $this->getJson('/api/stock-movements')->assertUnauthorized();

    Sanctum::actingAs($customer);
    $this->getJson('/api/stock-movements')->assertForbidden();
});

it('lists and shows stock movements in read-only mode and disables mutations', function () {
    $admin = User::factory()->create([
        'phone_number' => '081234567971',
        'role' => 'admin',
    ]);
    $product = Product::create([
        'product_code' => 'P070',
        'product_name' => 'Cocoa Stock Bean',
        'product_type' => 'fermented',
        'grade' => 'A',
        'price_per_kg' => 200000,
    ]);
    $batch = Batch::create([
        'product_id' => $product->id,
        'batch_code' => 'BATCH-STK-001',
        'initial_quantity_kg' => 100,
        'available_quantity_kg' => 100,
    ]);

    $movement = StockMovement::create([
        'batch_id' => $batch->id,
        'recorded_by' => $admin->id,
        'movement_type' => 'in',
        'quantity_kg' => 100,
        'notes' => 'Initial stock',
    ]);

    Sanctum::actingAs($admin);

    $this->getJson("/api/stock-movements?batch_id={$batch->id}&movement_type=in")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $movement->id);

    $this->getJson("/api/stock-movements/{$movement->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $movement->id);

    $this->postJson('/api/stock-movements', [])->assertMethodNotAllowed();
    $this->patchJson("/api/stock-movements/{$movement->id}", [])->assertMethodNotAllowed();
    $this->deleteJson("/api/stock-movements/{$movement->id}")->assertMethodNotAllowed();
});
