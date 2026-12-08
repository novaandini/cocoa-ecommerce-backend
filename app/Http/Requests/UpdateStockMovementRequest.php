<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStockMovementRequest extends FormRequest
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
        $movementType = $this->input('movement_type', $this->route('stock_movement')?->movement_type);

        return [
            'batch_id' => ['sometimes', 'integer', Rule::exists('batches', 'id')],
            'order_id' => ['sometimes', 'nullable', 'integer', Rule::exists('orders', 'id')],
            'recorded_by' => ['sometimes', 'integer', Rule::exists('users', 'id')],
            'movement_type' => ['sometimes', Rule::in(['in', 'out', 'adjustment'])],
            'quantity_kg' => [
                'sometimes',
                'numeric',
                $movementType === 'adjustment' ? 'not_in:0' : 'gt:0',
            ],
            'notes' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
