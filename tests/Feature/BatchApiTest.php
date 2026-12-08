<?php

use App\Models\Batch;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(LazilyRefreshDatabase::class);

it('requires admin access for batch endpoints', function () {
    $customer = User::factory()->create([
        'phone_number' => '081234567920',
        'role' => 'customer',
    ]);

    $this->getJson('/api/batches')->assertUnauthorized();

    Sanctum::actingAs($customer);
    $this->getJson('/api/batches')->assertForbidden();
    $this->postJson('/api/batches', [])->assertForbidden();
});

it('creates and updates a batch linked to a product', function () {
    $admin = User::factory()->create([
        'phone_number' => '081234567921',
        'role' => 'admin',
    ]);
    $product = Product::create([
        'product_code' => 'P020',
        'product_name' => 'Fermented Cocoa A',
        'product_type' => 'fermented',
        'grade' => 'A',
        'price_per_kg' => 200000,
        'is_active' => true,
    ]);

    Sanctum::actingAs($admin);

    $createResponse = $this->postJson('/api/batches', [
        'product_id' => $product->id,
        'batch_code' => 'BATCH-2026-100',
        'origin' => 'Jembrana, Bali',
        'harvest_date' => '2026-11-01',
        'production_date' => '2026-11-10',
        'initial_quantity_kg' => 500,
        'notes' => 'First harvest.',
    ]);

    $createResponse->assertCreated()
        ->assertJsonPath('message', 'Batch created successfully.')
        ->assertJsonPath('data.batch_code', 'BATCH-2026-100')
        ->assertJsonPath('data.available_quantity_kg', '500.000')
        ->assertJsonPath('data.product.product_code', 'P020');

    $batch = Batch::where('batch_code', 'BATCH-2026-100')->firstOrFail();

    $this->assertDatabaseHas('stock_movements', [
        'batch_id' => $batch->id,
        'order_id' => null,
        'recorded_by' => $admin->id,
        'movement_type' => 'in',
        'quantity_kg' => '500.000',
    ]);

    $this->patchJson("/api/batches/{$batch->id}", [
        'available_quantity_kg' => 450.5,
        'notes' => 'Updated stock note.',
    ])->assertOk()
        ->assertJsonPath('message', 'Batch updated successfully.')
        ->assertJsonPath('data.available_quantity_kg', '450.500')
        ->assertJsonPath('data.notes', 'Updated stock note.');
});

it('lists, filters by product_id, shows, and deletes an unused batch', function () {
    $admin = User::factory()->create([
        'phone_number' => '081234567922',
        'role' => 'admin',
    ]);
    $productA = Product::create([
        'product_code' => 'P021',
        'product_name' => 'Cocoa A',
        'product_type' => 'fermented',
        'grade' => 'A',
        'price_per_kg' => 210000,
    ]);
    $productB = Product::create([
        'product_code' => 'P022',
        'product_name' => 'Cocoa B',
        'product_type' => 'non_fermented',
        'grade' => 'B',
        'price_per_kg' => 180000,
    ]);

    $batchA = Batch::create([
        'product_id' => $productA->id,
        'batch_code' => 'BATCH-2026-101',
        'initial_quantity_kg' => 300,
        'available_quantity_kg' => 300,
    ]);
    Batch::create([
        'product_id' => $productB->id,
        'batch_code' => 'BATCH-2026-102',
        'initial_quantity_kg' => 200,
        'available_quantity_kg' => 200,
    ]);

    Sanctum::actingAs($admin);

    $this->getJson("/api/batches?product_id={$productA->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.batch_code', 'BATCH-2026-101');

    $this->getJson("/api/batches/{$batchA->id}")
        ->assertOk()
        ->assertJsonPath('data.product.id', $productA->id);

    $this->deleteJson("/api/batches/{$batchA->id}")->assertNoContent();
    $this->assertModelMissing($batchA);
});

it('returns 409 when deleting a batch used by quality checks, order items, or stock movements', function () {
    $admin = User::factory()->create([
        'phone_number' => '081234567923',
        'role' => 'admin',
    ]);
    $product = Product::create([
        'product_code' => 'P023',
        'product_name' => 'Cocoa C',
        'product_type' => 'fermented',
        'grade' => 'C',
        'price_per_kg' => 150000,
    ]);
    $batch = Batch::create([
        'product_id' => $product->id,
        'batch_code' => 'BATCH-2026-103',
        'initial_quantity_kg' => 100,
        'available_quantity_kg' => 100,
    ]);

    $batch->qualityChecks()->create([
        'checked_by' => $admin->id,
        'checked_at' => now(),
        'moisture_percentage' => 7.2,
        'quality_result' => 'passed',
    ]);

    Sanctum::actingAs($admin);

    $this->deleteJson("/api/batches/{$batch->id}")
        ->assertStatus(409)
        ->assertJsonPath('message', 'This batch cannot be deleted because it is used by order items, quality checks, or stock movements.');
});
