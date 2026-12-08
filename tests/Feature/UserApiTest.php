<?php

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(LazilyRefreshDatabase::class);

it('requires admin access for user management endpoints', function () {
    $customer = User::factory()->create([
        'phone_number' => '081234567910',
        'role' => 'customer',
    ]);

    $this->getJson('/api/users')->assertUnauthorized();

    Sanctum::actingAs($customer);
    $this->getJson('/api/users')->assertForbidden();
    $this->patchJson("/api/users/{$customer->id}", ['is_active' => false])->assertForbidden();
});

it('allows admins to deactivate and reactivate a user via is_active', function () {
    $admin = User::factory()->create([
        'phone_number' => '081234567911',
        'role' => 'admin',
    ]);
    $targetUser = User::factory()->create([
        'phone_number' => '081234567912',
        'role' => 'customer',
        'is_active' => true,
    ]);
    $targetUser->createToken('api');

    Sanctum::actingAs($admin);

    $this->patchJson("/api/users/{$targetUser->id}", [
        'is_active' => false,
    ])->assertOk()
        ->assertJsonPath('message', 'User updated successfully.')
        ->assertJsonPath('data.is_active', false);

    expect($targetUser->refresh()->is_active)->toBeFalse();
    expect($targetUser->tokens()->count())->toBe(0);

    $this->patchJson("/api/users/{$targetUser->id}", [
        'is_active' => true,
    ])->assertOk()
        ->assertJsonPath('data.is_active', true);

    expect($targetUser->refresh()->is_active)->toBeTrue();
});
