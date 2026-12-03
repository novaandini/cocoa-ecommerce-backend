<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePaymentRequest extends FormRequest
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
            'transaction_id' => ['sometimes', 'nullable', 'string', 'max:100', Rule::unique('payments', 'transaction_id')->ignore($this->route('payment'))],
            'payment_method' => ['sometimes', 'nullable', 'string', 'max:50'],
            'transaction_status' => [
                'sometimes',
                Rule::in([
                    'pending',
                    'capture',
                    'settlement',
                    'deny',
                    'cancel',
                    'expire',
                    'refund',
                    'failure',
                ]),
            ],
            'fraud_status' => ['sometimes', 'nullable', Rule::in(['accept', 'challenge', 'deny'])],
            'transaction_time' => ['sometimes', 'nullable', 'date'],
            'settlement_time' => ['sometimes', 'nullable', 'date'],
            'expiry_time' => ['sometimes', 'nullable', 'date'],
            'gateway_response' => ['sometimes', 'nullable', 'array'],
            'failure_reason' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
