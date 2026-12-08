<?php

use App\Models\Batch;
use App\Models\Product;
use App\Models\QualityCheck;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(LazilyRefreshDatabase::class);

it('requires admin access for quality check endpoints', function () {
    $customer = User::factory()->create([
        'phone_number' => '081234567930',
        'role' => 'customer',
    ]);

    $this->getJson('/api/quality-checks')->assertUnauthorized();

    Sanctum::actingAs($customer);
    $this->getJson('/api/quality-checks')->assertForbidden();
    $this->postJson('/api/quality-checks', [])->assertForbidden();
});

it('creates and updates a quality check linked to a batch and product', function () {
    $admin = User::factory()->create([
        'phone_number' => '081234567931',
        'role' => 'admin',
    ]);
    $product = Product::create([
        'product_code' => 'P030',
        'product_name' => 'Fermented Cocoa QC',
        'product_type' => 'fermented',
        'grade' => 'A',
        'price_per_kg' => 220000,
    ]);
    $batch = Batch::create([
        'product_id' => $product->id,
        'batch_code' => 'BATCH-QC-001',
        'initial_quantity_kg' => 400,
        'available_quantity_kg' => 400,
    ]);

    Sanctum::actingAs($admin);

    $createResponse = $this->postJson('/api/quality-checks', [
        'batch_id' => $batch->id,
        'moisture_percentage' => 7.25,
        'fermentation_percentage' => 91.5,
        'defective_beans_percentage' => 1.1,
        'quality_result' => 'passed',
        'notes' => 'Passed initial lab test.',
        'checked_at' => '2026-11-25 10:00:00',
    ]);

    $createResponse->assertCreated()
        ->assertJsonPath('message', 'Quality check created successfully.')
        ->assertJsonPath('data.checked_by', $admin->id)
        ->assertJsonPath('data.quality_result', 'passed')
        ->assertJsonPath('data.batch.product.product_code', 'P030');

    $qualityCheck = QualityCheck::firstOrFail();

    $this->patchJson("/api/quality-checks/{$qualityCheck->id}", [
        'quality_result' => 'failed',
        'notes' => 'Updated after re-inspection.',
    ])->assertOk()
        ->assertJsonPath('message', 'Quality check updated successfully.')
        ->assertJsonPath('data.quality_result', 'failed')
        ->assertJsonPath('data.notes', 'Updated after re-inspection.');
});

it('lists, filters by product_id and batch_id, shows, and deletes a quality check', function () {
    $admin = User::factory()->create([
        'phone_number' => '081234567932',
        'role' => 'admin',
    ]);
    $productA = Product::create([
        'product_code' => 'P031',
        'product_name' => 'Cocoa QC A',
        'product_type' => 'fermented',
        'grade' => 'A',
        'price_per_kg' => 210000,
    ]);
    $productB = Product::create([
        'product_code' => 'P032',
        'product_name' => 'Cocoa QC B',
        'product_type' => 'non_fermented',
        'grade' => 'B',
        'price_per_kg' => 180000,
    ]);
    $batchA = Batch::create([
        'product_id' => $productA->id,
        'batch_code' => 'BATCH-QC-002',
        'initial_quantity_kg' => 300,
        'available_quantity_kg' => 300,
    ]);
    $batchB = Batch::create([
        'product_id' => $productB->id,
        'batch_code' => 'BATCH-QC-003',
        'initial_quantity_kg' => 250,
        'available_quantity_kg' => 250,
    ]);

    $checkA = QualityCheck::create([
        'batch_id' => $batchA->id,
        'checked_by' => $admin->id,
        'quality_result' => 'passed',
    ]);
    QualityCheck::create([
        'batch_id' => $batchB->id,
        'checked_by' => $admin->id,
        'quality_result' => 'pending',
    ]);

    Sanctum::actingAs($admin);

    $this->getJson("/api/quality-checks?product_id={$productA->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $checkA->id);

    $this->getJson("/api/quality-checks?batch_id={$batchA->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $checkA->id);

    $this->getJson("/api/quality-checks/{$checkA->id}")
        ->assertOk()
        ->assertJsonPath('data.batch.product.id', $productA->id);

    $this->deleteJson("/api/quality-checks/{$checkA->id}")->assertNoContent();
    $this->assertModelMissing($checkA);
});
