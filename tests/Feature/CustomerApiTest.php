<?php

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(LazilyRefreshDatabase::class);

it('requires authentication to access customer endpoints', function () {
    $this->getJson('/api/customers')->assertUnauthorized();
});

it('disables creating and deleting customers from the customer module', function () {
    $actor = User::factory()->create([
        'phone_number' => '081234567901',
        'role' => 'admin',
    ]);
    $customerUser = User::factory()->create(['phone_number' => '081234567902']);
    Sanctum::actingAs($actor);

    $customer = Customer::create([
        'user_id' => $customerUser->id,
        'company_name' => 'PT Cocoa Nusantara',
    ]);

    $this->postJson('/api/customers', [
        'user_id' => $customerUser->id,
        'company_name' => 'Another Co',
    ])->assertMethodNotAllowed();

    $this->deleteJson("/api/customers/{$customer->id}")->assertMethodNotAllowed();
    $this->assertModelExists($customer);
});

it('lists, shows, and updates a customer', function () {
    $actor = User::factory()->create([
        'phone_number' => '081234567903',
        'role' => 'admin',
    ]);
    $customerUser = User::factory()->create(['phone_number' => '081234567904']);
    Sanctum::actingAs($actor);

    $customer = Customer::create([
        'user_id' => $customerUser->id,
        'company_name' => 'PT Cacao Test',
        'address' => 'Jl. Kebon Sirih No. 10, Jakarta',
        'tax_id' => '01.234.567.8-901.000',
        'allow_public_company_name' => true,
    ]);

    $this->getJson('/api/customers')->assertOk()
        ->assertJsonPath('data.0.company_name', 'PT Cacao Test')
        ->assertJsonPath('data.0.is_active', true);

    $this->getJson("/api/customers/{$customer->id}")->assertOk()
        ->assertJsonPath('data.company_name', 'PT Cacao Test')
        ->assertJsonPath('data.is_active', true);

    $this->patchJson("/api/customers/{$customer->id}", [
        'company_name' => 'PT Cacao Updated',
    ])->assertOk()
        ->assertJsonPath('message', 'Customer updated successfully.')
        ->assertJsonPath('data.company_name', 'PT Cacao Updated');
});
