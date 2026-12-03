<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderItemResource extends JsonResource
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
            'order_id' => $this->order_id,
            'product_id' => $this->product_id,
            'batch_id' => $this->batch_id,
            'quantity_kg' => $this->quantity_kg,
            'price_per_kg' => $this->price_per_kg,
            'subtotal' => $this->subtotal,
            'product' => new ProductResource($this->whenLoaded('product')),
            'batch' => new BatchResource($this->whenLoaded('batch')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
