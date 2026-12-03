<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class MidtransService
{
    public function snapBaseUrl(): string
    {
        return config('services.midtrans.is_production')
            ? 'https://app.midtrans.com/snap/v1'
            : 'https://app.sandbox.midtrans.com/snap/v1';
    }

    /**
     * @return array<string, mixed>
     *
     * @throws RequestException
     */
    public function createSnapTransaction(Order $order, string $gatewayOrderId): array
    {
        $serverKey = (string) config('services.midtrans.server_key');

        if ($serverKey === '') {
            throw new RuntimeException('Midtrans server key is not configured.');
        }

        $order->loadMissing(['customer.user']);
        $customerUser = $order->customer?->user;

        $payload = [
            'transaction_details' => [
                'order_id' => $gatewayOrderId,
                'gross_amount' => (int) round((float) $order->total_amount),
            ],
            'customer_details' => array_filter([
                'first_name' => $customerUser?->name ?? $order->customer?->company_name,
                'email' => $customerUser?->email,
                'phone' => $customerUser?->phone_number,
            ]),
        ];

        return Http::withBasicAuth($serverKey, '')
            ->acceptJson()
            ->timeout(15)
            ->post("{$this->snapBaseUrl()}/transactions", $payload)
            ->throw()
            ->json();
    }

    public function isValidSignature(
        string $orderId,
        string $statusCode,
        string $grossAmount,
        string $signatureKey,
    ): bool {
        $serverKey = (string) config('services.midtrans.server_key');

        if ($serverKey === '') {
            return false;
        }

        $expected = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);

        return hash_equals($expected, $signatureKey);
    }

    public function mapOrderPaymentStatus(string $transactionStatus, ?string $fraudStatus): string
    {
        return match ($transactionStatus) {
            'capture' => $fraudStatus === 'challenge' ? 'pending_verification' : 'paid',
            'settlement' => 'paid',
            'refund' => 'refunded',
            default => 'unpaid',
        };
    }
}
