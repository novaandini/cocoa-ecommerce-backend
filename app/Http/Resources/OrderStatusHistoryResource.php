<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderStatusHistoryResource extends JsonResource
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
            'changed_by' => $this->changed_by,
            'previous_status' => $this->previous_status,
            'new_status' => $this->new_status,
            'notes' => $this->notes,
            'changed_at' => $this->changed_at?->toISOString(),
            'changed_by_user' => new UserResource($this->whenLoaded('changedBy')),
        ];
    }
}
