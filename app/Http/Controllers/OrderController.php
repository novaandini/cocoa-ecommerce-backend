<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreOrderRequest;
use App\Http\Requests\UpdateOrderRequest;
use App\Http\Resources\OrderResource;
use App\Http\Resources\OrderStatusHistoryResource;
use App\Models\Batch;
use App\Models\Order;
use App\Models\Product;
use App\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    public function __construct(private readonly StockService $stock) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $query = Order::query()
            ->with(['customer', 'orderItems.product', 'orderItems.batch'])
            ->latest('ordered_at');

        if (! $user->isAdmin()) {
            $customerId = $user->customer?->id;

            if ($customerId === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('customer_id', $customerId);
            }
        } elseif ($request->filled('customer_id')) {
            $query->where('customer_id', $request->integer('customer_id'));
        }

        if ($request->filled('order_status')) {
            $query->where('order_status', $request->string('order_status')->toString());
        }

        if ($request->filled('payment_status')) {
            $query->where('payment_status', $request->string('payment_status')->toString());
        }

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where('order_number', 'like', "%{$search}%");
        }

        return OrderResource::collection($query->paginate($this->perPage($request)));
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $customerId = $user->isAdmin()
            ? (int) $validated['customer_id']
            : $user->customer?->id;

        if ($customerId === null) {
            throw ValidationException::withMessages([
                'customer' => ['No customer profile is associated with this account.'],
            ]);
        }

        $products = Product::query()
            ->whereIn('id', collect($validated['items'])->pluck('product_id')->unique())
            ->get()
            ->keyBy('id');

        $batchIds = collect($validated['items'])->pluck('batch_id')->filter()->unique();
        $batches = $batchIds->isNotEmpty()
            ? Batch::query()->whereIn('id', $batchIds)->get()->keyBy('id')
            : collect();

        $preparedItems = [];
        $itemsSubtotal = 0.0;

        foreach ($validated['items'] as $index => $item) {
            $product = $products->get($item['product_id']);
            $batchId = $item['batch_id'] ?? null;

            if ($batchId !== null) {
                $batch = $batches->get($batchId);

                if ($batch === null || $batch->product_id !== $product->id) {
                    throw ValidationException::withMessages([
                        "items.{$index}.batch_id" => ['The selected batch does not belong to the specified product.'],
                    ]);
                }
            }

            $quantityKg = (float) $item['quantity_kg'];
            $pricePerKg = (float) $product->price_per_kg;
            $subtotal = round($quantityKg * $pricePerKg, 2);
            $itemsSubtotal += $subtotal;

            $preparedItems[] = [
                'product_id' => $product->id,
                'batch_id' => $batchId,
                'quantity_kg' => $quantityKg,
                'price_per_kg' => $pricePerKg,
                'subtotal' => $subtotal,
            ];
        }

        $shippingFee = round((float) ($validated['shipping_fee'] ?? 0), 2);
        $totalAmount = round($itemsSubtotal + $shippingFee, 2);

        $order = DB::transaction(function () use ($validated, $customerId, $shippingFee, $totalAmount, $preparedItems, $user): Order {
            $order = Order::create([
                'order_number' => $this->generateOrderNumber(),
                'customer_id' => $customerId,
                'order_status' => 'submitted',
                'payment_status' => 'unpaid',
                'shipping_address' => $validated['shipping_address'],
                'shipping_fee' => $shippingFee,
                'total_amount' => $totalAmount,
                'customer_notes' => $validated['customer_notes'] ?? null,
                'ordered_at' => now(),
            ]);

            $createdItems = $order->orderItems()->createMany($preparedItems);

            foreach ($createdItems as $index => $orderItem) {
                $this->stock->allocateForOrderItem(
                    order: $order,
                    item: $orderItem,
                    recordedBy: $user->id,
                    errorKey: "items.{$index}.quantity_kg",
                );
            }

            $order->orderStatusHistories()->create([
                'changed_by' => $user->id,
                'previous_status' => null,
                'new_status' => 'submitted',
                'notes' => 'Order submitted.',
                'changed_at' => now(),
            ]);

            return $order;
        });

        return (new OrderResource($order->load(['customer', 'orderItems.product', 'orderItems.batch', 'orderStatusHistories.changedBy'])))
            ->additional(['message' => 'Order created successfully.'])
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, Order $order): OrderResource|JsonResponse
    {
        if (! $this->canAccessOrder($request, $order)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return new OrderResource(
            $order->load(['customer', 'orderItems.product', 'orderItems.batch', 'orderStatusHistories.changedBy']),
        );
    }

    public function update(UpdateOrderRequest $request, Order $order): OrderResource
    {
        $validated = $request->validated();
        $previousStatus = $order->order_status;
        $newStatus = $validated['order_status'] ?? $previousStatus;

        DB::transaction(function () use ($request, $order, $validated, $previousStatus, $newStatus): void {
            $updateData = collect($validated)->except('status_notes')->all();

            if (array_key_exists('shipping_fee', $updateData)) {
                $itemsSubtotal = (float) $order->orderItems()->sum('subtotal');
                $updateData['total_amount'] = round($itemsSubtotal + (float) $updateData['shipping_fee'], 2);
            }

            $order->update($updateData);

            if ($newStatus !== $previousStatus) {
                if ($newStatus === 'cancelled' && $previousStatus !== 'cancelled') {
                    $this->stock->restoreOrderStock($order, $request->user()->id);
                }

                $order->orderStatusHistories()->create([
                    'changed_by' => $request->user()->id,
                    'previous_status' => $previousStatus,
                    'new_status' => $newStatus,
                    'notes' => $validated['status_notes'] ?? $validated['admin_notes'] ?? null,
                    'changed_at' => now(),
                ]);
            }
        });

        return (new OrderResource($order->refresh()->load(['customer', 'orderItems.product', 'orderItems.batch', 'orderStatusHistories.changedBy'])))
            ->additional(['message' => 'Order updated successfully.']);
    }

    public function destroy(Order $order): JsonResponse
    {
        if (
            $order->payments()->exists()
            || $order->shipment()->exists()
            || $order->stockMovements()->exists()
        ) {
            return response()->json([
                'message' => 'This order cannot be deleted because it has payments, shipments, or stock movements.',
            ], 409);
        }

        DB::transaction(function () use ($order): void {
            $order->orderStatusHistories()->delete();
            $order->orderItems()->delete();
            $order->delete();
        });

        return response()->json(null, 204);
    }

    public function statusHistories(Request $request, Order $order): AnonymousResourceCollection|JsonResponse
    {
        if (! $this->canAccessOrder($request, $order)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $histories = $order->orderStatusHistories()
            ->with('changedBy')
            ->latest('changed_at')
            ->get();

        return OrderStatusHistoryResource::collection($histories);
    }

    private function canAccessOrder(Request $request, Order $order): bool
    {
        $user = $request->user();

        return $user->isAdmin() || $order->customer_id === $user->customer?->id;
    }

    private function generateOrderNumber(): string
    {
        return 'ORD-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
    }

    public function export(Request $request): StreamedResponse
    {
        return $this->exportTable(
            request: $request,
            query: Order::query()->with('customer')->orderBy('id'),
            filePrefix: 'Order',
            sheetName: 'Orders',
            headers: [
                'ID',
                'Order Number',
                'Customer',
                'Order Status',
                'Payment Status',
                'Shipping Address',
                'Shipping Fee',
                'Total Amount',
                'Ordered At',
                'Created At',
            ],
            rowMapper: static fn (Order $order): array => [
                $order->id,
                $order->order_number,
                $order->customer?->company_name,
                $order->order_status,
                $order->payment_status,
                $order->shipping_address,
                $order->shipping_fee,
                $order->total_amount,
                $order->ordered_at?->toDateTimeString(),
                $order->created_at?->toDateTimeString(),
            ],
        );
    }
}
