<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockMovementResource extends JsonResource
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
            'batch_id' => $this->batch_id,
            'order_id' => $this->order_id,
            'recorded_by' => $this->recorded_by,
            'movement_type' => $this->movement_type,
            'quantity_kg' => $this->quantity_kg,
            'notes' => $this->notes,
            'batch' => new BatchResource($this->whenLoaded('batch')),
            'order' => new OrderResource($this->whenLoaded('order')),
            'recorded_by_user' => new UserResource($this->whenLoaded('recordedBy')),
            'created_at' => $this->created_at,
        ];
    }
}
