<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreShipmentRequest extends FormRequest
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
            'order_id' => ['required', 'integer', Rule::exists('orders', 'id'), Rule::unique('shipments', 'order_id')],
            'courier_name' => ['nullable', 'string', 'max:255'],
            'tracking_number' => ['nullable', 'string', 'max:100'],
            'shipping_address' => ['required', 'string'],
            'shipment_status' => [
                'sometimes',
                Rule::in([
                    'pending',
                    'packed',
                    'shipped',
                    'in_transit',
                    'delivered',
                    'failed',
                    'returned',
                ]),
            ],
            'shipped_at' => ['nullable', 'date'],
            'estimated_arrival' => ['nullable', 'date'],
            'delivered_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'create_biteship_order' => ['sometimes', 'boolean'],
            'courier_company' => ['required_if:create_biteship_order,true', 'string', 'max:50'],
            'courier_type' => ['required_if:create_biteship_order,true', 'string', 'max:50'],
            'destination_postal_code' => ['required_if:create_biteship_order,true', 'integer'],
            'origin_postal_code' => ['sometimes', 'integer'],
            'destination_contact_name' => ['sometimes', 'string', 'max:255'],
            'destination_contact_phone' => ['sometimes', 'string', 'max:30'],
            'delivery_type' => ['sometimes', Rule::in(['now', 'later'])],
        ];
    }
}
