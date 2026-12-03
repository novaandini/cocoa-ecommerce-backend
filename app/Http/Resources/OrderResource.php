<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'customer_id' => $this->customer_id,
            'order_status' => $this->order_status,
            'payment_status' => $this->payment_status,
            'shipping_address' => $this->shipping_address,
            'shipping_fee' => $this->shipping_fee,
            'total_amount' => $this->total_amount,
            'customer_notes' => $this->customer_notes,
            'admin_notes' => $this->admin_notes,
            'ordered_at' => $this->ordered_at?->toISOString(),
            'customer' => new CustomerResource($this->whenLoaded('customer')),
            'items' => OrderItemResource::collection($this->whenLoaded('orderItems')),
            'status_histories' => OrderStatusHistoryResource::collection($this->whenLoaded('orderStatusHistories')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
