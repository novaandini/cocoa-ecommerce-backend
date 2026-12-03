<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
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
        $isAdmin = $this->user()?->isAdmin() ?? false;

        return [
            'customer_id' => [
                $isAdmin ? 'required' : 'prohibited',
                'integer',
                Rule::exists('customers', 'id'),
            ],
            'shipping_address' => ['required', 'string'],
            'shipping_fee' => ['sometimes', 'numeric', 'min:0'],
            'customer_notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')],
            'items.*.batch_id' => ['nullable', 'integer', Rule::exists('batches', 'id')],
            'items.*.quantity_kg' => ['required', 'numeric', 'gt:0'],
        ];
    }
}
