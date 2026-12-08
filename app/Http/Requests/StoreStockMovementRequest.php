<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStockMovementRequest extends FormRequest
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
        $movementType = $this->input('movement_type');

        return [
            'batch_id' => ['required', 'integer', Rule::exists('batches', 'id')],
            'order_id' => ['nullable', 'integer', Rule::exists('orders', 'id')],
            'recorded_by' => ['sometimes', 'integer', Rule::exists('users', 'id')],
            'movement_type' => ['required', Rule::in(['in', 'out', 'adjustment'])],
            'quantity_kg' => [
                'required',
                'numeric',
                $movementType === 'adjustment' ? 'not_in:0' : 'gt:0',
            ],
            'notes' => ['nullable', 'string'],
        ];
    }
}
