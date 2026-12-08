<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

uses(LazilyRefreshDatabase::class);

it('registers a customer and returns a Sanctum token', function () {
    $response = $this->postJson('/api/auth/register', [
        'name' => 'New Customer',
        'email' => 'new.customer@example.com',
        'phone_number' => '081234567890',
        'password' => 'password',
        'password_confirmation' => 'password',
        'company_name' => 'PT Cocoa Sejahtera',
        'address' => 'Jl. Asia Afrika No. 8, Bandung',
        'tax_id' => '01.234.567.8-901.000',
        'allow_public_company_name' => true,
    ]);

    $response->assertCreated()
        ->assertJsonPath('message', 'Registration successful.')
        ->assertJsonPath('customer.company_name', 'PT Cocoa Sejahtera')
        ->assertJsonPath('customer.allow_public_company_name', true)
        ->assertJsonStructure(['user', 'customer', 'token']);

    $user = User::where('email', 'new.customer@example.com')->firstOrFail();

    $this->assertDatabaseHas('users', [
        'email' => 'new.customer@example.com',
        'role' => 'customer',
        'is_active' => 1,
    ]);

    $this->assertDatabaseHas('customers', [
        'user_id' => $user->id,
        'company_name' => 'PT Cocoa Sejahtera',
        'address' => 'Jl. Asia Afrika No. 8, Bandung',
        'tax_id' => '01.234.567.8-901.000',
        'allow_public_company_name' => 1,
    ]);
});

it('registers a customer with default customer profile fields when omitted', function () {
    $response = $this->postJson('/api/auth/register', [
        'name' => 'Minimal Customer',
        'email' => 'minimal.customer@example.com',
        'phone_number' => '081234567899',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertCreated()
        ->assertJsonPath('customer.company_name', 'Minimal Customer')
        ->assertJsonPath('customer.allow_public_company_name', false);
});

it('logs in and revokes the current Sanctum token on logout', function () {
    $user = User::factory()->create([
        'email' => 'login@example.com',
        'phone_number' => '081234567891',
        'password' => 'password',
    ]);

    $loginResponse = $this->postJson('/api/auth/login', [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'test-device',
    ]);

    $loginResponse->assertOk()
        ->assertJsonPath('message', 'Login successful.')
        ->assertJsonStructure(['user', 'token']);

    $token = $loginResponse->json('token');

    $this->withToken($token)->getJson('/api/user')->assertOk();

    $this->withToken($token)
        ->postJson('/api/auth/logout')
        ->assertOk()
        ->assertJsonPath('message', 'Logout successful.');

    $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
});

it('sends a password reset notification without revealing whether an email exists', function () {
    $user = User::factory()->create([
        'email' => 'reset@example.com',
        'phone_number' => '081234567892',
    ]);
    Notification::fake();

    $response = $this->postJson('/api/auth/forgot-password', [
        'email' => $user->email,
    ]);

    $response->assertStatus(202)
        ->assertJsonPath('message', 'If the email exists, a password reset link has been sent.');

    Notification::assertSentTo($user, ResetPassword::class);
});

it('resets the password and revokes existing tokens', function () {
    $user = User::factory()->create([
        'email' => 'password-reset@example.com',
        'phone_number' => '081234567893',
        'password' => 'old-password',
    ]);
    $user->createToken('old-device');
    $token = Password::broker()->createToken($user);

    $response = $this->postJson('/api/auth/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ]);

    $response->assertOk()
        ->assertJsonPath('message', 'Password reset successful.');

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();
    expect($user->tokens()->count())->toBe(0);
});
