<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BatchController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderItemController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\QualityCheckController;
use App\Http\Controllers\ShipmentController;
use App\Http\Controllers\StockMovementController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function (): void {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/sso/{provider}', [AuthController::class, 'sso'])->name('auth.sso');
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);

    Route::middleware('auth:sanctum')->post('/logout', [AuthController::class, 'logout']);
});

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::middleware(['auth:sanctum', EnsureUserIsAdmin::class])
    ->get('products/export', [ProductController::class, 'export'])
    ->name('products.export');

Route::apiResource('products', ProductController::class)->only(['index', 'show']);

Route::middleware(['auth:sanctum', EnsureUserIsAdmin::class])
    ->apiResource('products', ProductController::class)
    ->except(['index', 'show']);

Route::middleware(['auth:sanctum', EnsureUserIsAdmin::class])->group(function (): void {
    Route::get('customers/export', [CustomerController::class, 'export'])->name('customers.export');
    Route::get('users/export', [UserController::class, 'export'])->name('users.export');
    Route::get('batches/export', [BatchController::class, 'export'])->name('batches.export');
    Route::get('quality-checks/export', [QualityCheckController::class, 'export'])->name('quality-checks.export');
    Route::get('orders/export', [OrderController::class, 'export'])->name('orders.export');
    Route::get('payments/export', [PaymentController::class, 'export'])->name('payments.export');
    Route::get('shipments/export', [ShipmentController::class, 'export'])->name('shipments.export');
    Route::get('stock-movements/export', [StockMovementController::class, 'export'])->name('stock-movements.export');
});

Route::apiResource('customers', CustomerController::class)->only(['index']);
Route::apiResource('batches', BatchController::class)->only(['index', 'show']);
Route::apiResource('quality-checks', QualityCheckController::class)->only(['index', 'show']);

Route::middleware(['auth:sanctum', EnsureUserIsAdmin::class])->group(function (): void {
    Route::apiResource('customers', CustomerController::class)->only(['show', 'update']);
    Route::apiResource('users', UserController::class)->only(['index', 'show', 'update']);
    Route::apiResource('batches', BatchController::class)->except(['index', 'show']);
    Route::apiResource('quality-checks', QualityCheckController::class)->except(['index', 'show']);
    Route::apiResource('orders', OrderController::class)->only(['update', 'destroy']);
    Route::apiResource('orders.items', OrderItemController::class)
        ->only(['store', 'update', 'destroy'])
        ->parameters(['items' => 'orderItem']);
    Route::apiResource('payments', PaymentController::class)->only(['update', 'destroy']);
    Route::apiResource('shipments', ShipmentController::class)->only(['store', 'update', 'destroy']);
    Route::apiResource('stock-movements', StockMovementController::class)->only(['index', 'show']);
});

Route::post('payments/midtrans/notification', [PaymentController::class, 'notification'])
    ->name('payments.midtrans.notification');

Route::post('shipments/biteship/webhook', [ShipmentController::class, 'webhook'])
    ->name('shipments.biteship.webhook');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::apiResource('orders', OrderController::class)->only(['index', 'store', 'show']);
    Route::apiResource('payments', PaymentController::class)->only(['index', 'store', 'show']);
    Route::apiResource('shipments', ShipmentController::class)->only(['index', 'show']);
    Route::get('shipments/{shipment}/track', [ShipmentController::class, 'track'])->name('shipments.track');
    Route::get('orders/{order}/items', [OrderItemController::class, 'index'])->name('orders.items.index');
    Route::get('orders/{order}/status-histories', [OrderController::class, 'statusHistories'])
        ->name('orders.status-histories.index');
});
