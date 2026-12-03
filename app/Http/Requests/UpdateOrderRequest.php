<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'order_status' => [
                'sometimes',
                Rule::in([
                    'submitted',
                    'confirmed',
                    'processing',
                    'quality_check',
                    'packed',
                    'ready_to_ship',
                    'shipped',
                    'delivered',
                    'completed',
                    'cancelled',
                ]),
            ],
            'payment_status' => [
                'sometimes',
                Rule::in([
                    'unpaid',
                    'partially_paid',
                    'pending_verification',
                    'paid',
                    'refunded',
                ]),
            ],
            'shipping_address' => ['sometimes', 'string'],
            'shipping_fee' => ['sometimes', 'numeric', 'min:0'],
            'customer_notes' => ['sometimes', 'nullable', 'string'],
            'admin_notes' => ['sometimes', 'nullable', 'string'],
            'status_notes' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
