<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreOrderItemRequest;
use App\Http\Requests\UpdateOrderItemRequest;
use App\Http\Resources\OrderItemResource;
use App\Models\Batch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderItemController extends Controller
{
    public function index(Request $request, Order $order): AnonymousResourceCollection|JsonResponse
    {
        $user = $request->user();

        if (! $user->isAdmin() && $order->customer_id !== $user->customer?->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return OrderItemResource::collection(
            $order->orderItems()->with(['product', 'batch'])->get(),
        );
    }

    public function store(StoreOrderItemRequest $request, Order $order): JsonResponse
    {
        $validated = $request->validated();
        $product = Product::findOrFail($validated['product_id']);
        $batchId = $validated['batch_id'] ?? null;

        $this->ensureBatchMatchesProduct($batchId, $product->id);

        $quantityKg = (float) $validated['quantity_kg'];
        $pricePerKg = (float) $product->price_per_kg;
        $subtotal = round($quantityKg * $pricePerKg, 2);

        $item = DB::transaction(function () use ($order, $product, $batchId, $quantityKg, $pricePerKg, $subtotal): OrderItem {
            $item = $order->orderItems()->create([
                'product_id' => $product->id,
                'batch_id' => $batchId,
                'quantity_kg' => $quantityKg,
                'price_per_kg' => $pricePerKg,
                'subtotal' => $subtotal,
            ]);

            $this->recalculateOrderTotal($order);

            return $item;
        });

        return (new OrderItemResource($item->load(['product', 'batch'])))
            ->additional(['message' => 'Order item added successfully.'])
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateOrderItemRequest $request, Order $order, OrderItem $orderItem): OrderItemResource|JsonResponse
    {
        if ($orderItem->order_id !== $order->id) {
            return response()->json(['message' => 'Order item not found for this order.'], 404);
        }

        $validated = $request->validated();
        $batchId = array_key_exists('batch_id', $validated) ? $validated['batch_id'] : $orderItem->batch_id;

        $this->ensureBatchMatchesProduct($batchId, $orderItem->product_id);

        $quantityKg = array_key_exists('quantity_kg', $validated)
            ? (float) $validated['quantity_kg']
            : (float) $orderItem->quantity_kg;

        $subtotal = round($quantityKg * (float) $orderItem->price_per_kg, 2);

        DB::transaction(function () use ($order, $orderItem, $batchId, $quantityKg, $subtotal): void {
            $orderItem->update([
                'batch_id' => $batchId,
                'quantity_kg' => $quantityKg,
                'subtotal' => $subtotal,
            ]);

            $this->recalculateOrderTotal($order);
        });

        return (new OrderItemResource($orderItem->refresh()->load(['product', 'batch'])))
            ->additional(['message' => 'Order item updated successfully.']);
    }

    public function destroy(Order $order, OrderItem $orderItem): JsonResponse
    {
        if ($orderItem->order_id !== $order->id) {
            return response()->json(['message' => 'Order item not found for this order.'], 404);
        }

        if ($order->orderItems()->count() <= 1) {
            return response()->json([
                'message' => 'An order must contain at least one item.',
            ], 409);
        }

        DB::transaction(function () use ($order, $orderItem): void {
            $orderItem->delete();
            $this->recalculateOrderTotal($order);
        });

        return response()->json(null, 204);
    }

    private function ensureBatchMatchesProduct(?int $batchId, int $productId): void
    {
        if ($batchId === null) {
            return;
        }

        $batch = Batch::findOrFail($batchId);

        if ($batch->product_id !== $productId) {
            throw ValidationException::withMessages([
                'batch_id' => ['The selected batch does not belong to the item product.'],
            ]);
        }
    }

    private function recalculateOrderTotal(Order $order): void
    {
        $itemsSubtotal = (float) $order->orderItems()->sum('subtotal');
        $order->update([
            'total_amount' => round($itemsSubtotal + (float) $order->shipping_fee, 2),
        ]);
    }
}
