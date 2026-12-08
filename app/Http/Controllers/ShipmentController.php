<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreShipmentRequest;
use App\Http\Requests\UpdateShipmentRequest;
use App\Http\Resources\ShipmentResource;
use App\Models\Order;
use App\Models\Shipment;
use App\Services\BiteshipService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ShipmentController extends Controller
{
    public function __construct(private readonly BiteshipService $biteship) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $query = Shipment::query()
            ->with('order')
            ->latest();

        if (! $user->isAdmin()) {
            $customerId = $user->customer?->id;

            if ($customerId === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereHas('order', fn ($orderQuery) => $orderQuery->where('customer_id', $customerId));
            }
        }

        if ($request->filled('order_id')) {
            $query->where('order_id', $request->integer('order_id'));
        }

        if ($request->filled('shipment_status')) {
            $query->where('shipment_status', $request->string('shipment_status')->toString());
        }

        if ($request->filled('courier_name')) {
            $query->where('courier_name', $request->string('courier_name')->toString());
        }

        return ShipmentResource::collection($query->paginate($this->perPage($request)));
    }

    public function store(StoreShipmentRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $order = Order::with(['customer.user', 'orderItems.product'])->findOrFail($validated['order_id']);

        $shipmentData = Arr::only($validated, [
            'order_id',
            'courier_name',
            'tracking_number',
            'shipping_address',
            'shipment_status',
            'shipped_at',
            'estimated_arrival',
            'delivered_at',
            'notes',
        ]);

        $shipmentData['shipment_status'] ??= 'pending';

        if (! empty($validated['create_biteship_order'])) {
            $biteshipOrder = $this->biteship->createOrder($order, $validated);

            $shipmentData['courier_name'] ??= strtoupper((string) ($biteshipOrder['courier']['company'] ?? $validated['courier_company']));
            $shipmentData['tracking_number'] ??= $biteshipOrder['courier']['waybill_id'] ?? null;
            $shipmentData['shipment_status'] = $this->biteship->mapShipmentStatus(
                (string) ($biteshipOrder['status'] ?? 'confirmed'),
            );
        }

        $shipment = Shipment::create($shipmentData);

        return (new ShipmentResource($shipment->load('order')))
            ->additional(['message' => 'Shipment created successfully.'])
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, Shipment $shipment): ShipmentResource|JsonResponse
    {
        if (! $this->canAccessShipment($request, $shipment)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return new ShipmentResource($shipment->load('order'));
    }

    public function track(Request $request, Shipment $shipment): JsonResponse
    {
        if (! $this->canAccessShipment($request, $shipment)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if (empty($shipment->tracking_number) || empty($shipment->courier_name)) {
            return response()->json([
                'message' => 'Tracking number and courier name are required to track this shipment.',
            ], 422);
        }

        $tracking = $this->biteship->trackOrder($shipment->tracking_number, $shipment->courier_name);

        if (! empty($tracking['status'])) {
            $mappedStatus = $this->biteship->mapShipmentStatus((string) $tracking['status']);
            $updates = ['shipment_status' => $mappedStatus];

            if ($mappedStatus === 'delivered' && $shipment->delivered_at === null) {
                $updates['delivered_at'] = now();
            }

            $shipment->update($updates);
        }

        return response()->json([
            'data' => new ShipmentResource($shipment->refresh()->load('order')),
            'tracking' => $tracking,
        ]);
    }

    public function update(UpdateShipmentRequest $request, Shipment $shipment): ShipmentResource
    {
        $shipment->update($request->validated());

        return (new ShipmentResource($shipment->refresh()->load('order')))
            ->additional(['message' => 'Shipment updated successfully.']);
    }

    public function destroy(Shipment $shipment): JsonResponse
    {
        if (in_array($shipment->shipment_status, ['shipped', 'in_transit', 'delivered'], true)) {
            return response()->json([
                'message' => 'Shipments that are shipped, in transit, or delivered cannot be deleted.',
            ], 409);
        }

        $shipment->delete();

        return response()->json(null, 204);
    }

    public function webhook(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'courier_waybill_id' => ['required', 'string'],
            'status' => ['required', 'string'],
        ]);

        $shipment = Shipment::where('tracking_number', $payload['courier_waybill_id'])->first();

        if ($shipment === null) {
            return response()->json(['message' => 'Shipment not found.'], 404);
        }

        $mappedStatus = $this->biteship->mapShipmentStatus($payload['status']);
        $updates = ['shipment_status' => $mappedStatus];

        if (in_array($mappedStatus, ['shipped', 'in_transit'], true) && $shipment->shipped_at === null) {
            $updates['shipped_at'] = now();
        }

        if ($mappedStatus === 'delivered' && $shipment->delivered_at === null) {
            $updates['delivered_at'] = now();
        }

        $shipment->update($updates);

        return response()->json([
            'message' => 'Webhook processed successfully.',
        ]);
    }

    private function canAccessShipment(Request $request, Shipment $shipment): bool
    {
        $user = $request->user();

        return $user->isAdmin() || $shipment->order->customer_id === $user->customer?->id;
    }

    public function export(Request $request): StreamedResponse
    {
        return $this->exportTable(
            request: $request,
            query: Shipment::query()->with('order')->orderBy('id'),
            filePrefix: 'Shipment',
            sheetName: 'Shipments',
            headers: [
                'ID',
                'Order Number',
                'Courier Name',
                'Tracking Number',
                'Shipping Address',
                'Shipment Status',
                'Shipped At',
                'Estimated Arrival',
                'Delivered At',
                'Notes',
            ],
            rowMapper: static fn (Shipment $shipment): array => [
                $shipment->id,
                $shipment->order?->order_number,
                $shipment->courier_name,
                $shipment->tracking_number,
                $shipment->shipping_address,
                $shipment->shipment_status,
                $shipment->shipped_at?->toDateTimeString(),
                $shipment->estimated_arrival?->toDateTimeString(),
                $shipment->delivered_at?->toDateTimeString(),
                $shipment->notes,
            ],
        );
    }
}
