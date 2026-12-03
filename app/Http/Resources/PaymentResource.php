<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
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
            'payment_gateway' => $this->payment_gateway,
            'gateway_order_id' => $this->gateway_order_id,
            'transaction_id' => $this->transaction_id,
            'payment_method' => $this->payment_method,
            'transaction_status' => $this->transaction_status,
            'fraud_status' => $this->fraud_status,
            'gross_amount' => $this->gross_amount,
            'currency' => $this->currency,
            'snap_token' => $this->gateway_response['token'] ?? null,
            'redirect_url' => $this->gateway_response['redirect_url'] ?? null,
            'transaction_time' => $this->transaction_time?->toISOString(),
            'settlement_time' => $this->settlement_time?->toISOString(),
            'expiry_time' => $this->expiry_time?->toISOString(),
            'gateway_response' => $this->gateway_response,
            'failure_reason' => $this->failure_reason,
            'order' => new OrderResource($this->whenLoaded('order')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
