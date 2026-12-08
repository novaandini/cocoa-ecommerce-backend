<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class BiteshipService
{
    public function baseUrl(): string
    {
        return rtrim((string) config('services.biteship.base_url', 'https://api.biteship.com/v1'), '/');
    }

    /**
     * @param  array<string, mixed>  $shippingData
     * @return array<string, mixed>
     *
     * @throws RequestException
     */
    public function createOrder(Order $order, array $shippingData): array
    {
        $apiKey = $this->requireApiKey();
        $order->loadMissing(['customer.user', 'orderItems.product']);

        $customerUser = $order->customer?->user;

        $items = $order->orderItems->map(static fn ($item): array => [
            'name' => $item->product?->product_name ?? 'Cocoa Product',
            'value' => (int) round((float) $item->subtotal),
            'weight' => max(1, (int) round((float) $item->quantity_kg * 1000)),
            'quantity' => 1,
        ])->values()->all();

        $payload = [
            'origin_contact_name' => (string) config('services.biteship.origin_contact_name', 'Cocoa E-commerce'),
            'origin_contact_phone' => (string) config('services.biteship.origin_contact_phone', ''),
            'origin_address' => (string) config('services.biteship.origin_address', 'Jembrana, Bali'),
            'origin_postal_code' => (int) ($shippingData['origin_postal_code'] ?? config('services.biteship.origin_postal_code')),
            'destination_contact_name' => $shippingData['destination_contact_name'] ?? $customerUser?->name ?? $order->customer?->company_name,
            'destination_contact_phone' => $shippingData['destination_contact_phone'] ?? $customerUser?->phone_number,
            'destination_address' => $shippingData['shipping_address'],
            'destination_postal_code' => (int) $shippingData['destination_postal_code'],
            'courier_company' => strtolower((string) $shippingData['courier_company']),
            'courier_type' => strtolower((string) $shippingData['courier_type']),
            'delivery_type' => $shippingData['delivery_type'] ?? 'now',
            'order_note' => $shippingData['notes'] ?? $order->customer_notes,
            'items' => $items,
        ];

        return Http::withHeaders(['Authorization' => $apiKey])
            ->acceptJson()
            ->timeout(15)
            ->post("{$this->baseUrl()}/orders", $payload)
            ->throw()
            ->json();
    }

    /**
     * @return array<string, mixed>
     *
     * @throws RequestException
     */
    public function trackOrder(string $waybillId, string $courierCode): array
    {
        $apiKey = $this->requireApiKey();
        $courier = strtolower($courierCode);

        return Http::withHeaders(['Authorization' => $apiKey])
            ->acceptJson()
            ->timeout(15)
            ->get("{$this->baseUrl()}/trackings/{$waybillId}/couriers/{$courier}")
            ->throw()
            ->json();
    }

    public function mapShipmentStatus(string $biteshipStatus): string
    {
        return match (strtolower($biteshipStatus)) {
            'confirmed', 'allocated' => 'packed',
            'picking_up', 'picked' => 'shipped',
            'dropping_off', 'on_hold' => 'in_transit',
            'delivered' => 'delivered',
            'return_in_transit', 'returned' => 'returned',
            'cancelled', 'disposed', 'rejected' => 'failed',
            default => 'pending',
        };
    }

    private function requireApiKey(): string
    {
        $apiKey = (string) config('services.biteship.api_key');

        if ($apiKey === '') {
            throw new RuntimeException('Biteship API key is not configured.');
        }

        return $apiKey;
    }
}
