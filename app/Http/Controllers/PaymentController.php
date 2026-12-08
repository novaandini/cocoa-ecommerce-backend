<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePaymentRequest;
use App\Http\Requests\UpdatePaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Order;
use App\Models\Payment;
use App\Services\MidtransService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentController extends Controller
{
    public function __construct(private readonly MidtransService $midtrans) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $query = Payment::query()
            ->with('order')
            ->latest();

        if (! $user->isAdmin()) {
            $customerId = $user->customer?->id;

            if ($customerId === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereHas('order', fn ($orderQuery) => $orderQuery->where('customer_id', $customerId));
            }
        }

        if ($request->filled('order_id')) {
            $query->where('order_id', $request->integer('order_id'));
        }

        if ($request->filled('transaction_status')) {
            $query->where('transaction_status', $request->string('transaction_status')->toString());
        }

        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->string('payment_method')->toString());
        }

        return PaymentResource::collection($query->paginate($this->perPage($request)));
    }

    public function store(StorePaymentRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();
        $order = Order::with('customer.user')->findOrFail($validated['order_id']);

        if (! $user->isAdmin() && $order->customer_id !== $user->customer?->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if ($order->payment_status === 'paid') {
            return response()->json([
                'message' => 'This order has already been paid.',
            ], 409);
        }

        $gatewayOrderId = $order->order_number.'-'.strtoupper(Str::random(6));
        $snapResponse = $this->midtrans->createSnapTransaction($order, $gatewayOrderId);

        $payment = Payment::create([
            'order_id' => $order->id,
            'payment_gateway' => 'midtrans',
            'gateway_order_id' => $gatewayOrderId,
            'payment_method' => $validated['payment_method'] ?? null,
            'transaction_status' => 'pending',
            'gross_amount' => $order->total_amount,
            'currency' => 'IDR',
            'transaction_time' => now(),
            'gateway_response' => $snapResponse,
        ]);

        return (new PaymentResource($payment->load('order')))
            ->additional(['message' => 'Payment created successfully.'])
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, Payment $payment): PaymentResource|JsonResponse
    {
        $user = $request->user();

        if (! $user->isAdmin() && $payment->order->customer_id !== $user->customer?->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return new PaymentResource($payment->load('order'));
    }

    public function update(UpdatePaymentRequest $request, Payment $payment): PaymentResource
    {
        $validated = $request->validated();

        DB::transaction(function () use ($payment, $validated): void {
            $payment->update($validated);

            if (array_key_exists('transaction_status', $validated) || array_key_exists('fraud_status', $validated)) {
                $payment->order->update([
                    'payment_status' => $this->midtrans->mapOrderPaymentStatus(
                        $payment->transaction_status,
                        $payment->fraud_status,
                    ),
                ]);
            }
        });

        return (new PaymentResource($payment->refresh()->load('order')))
            ->additional(['message' => 'Payment updated successfully.']);
    }

    public function destroy(Payment $payment): JsonResponse
    {
        if (in_array($payment->transaction_status, ['settlement', 'capture'], true)) {
            return response()->json([
                'message' => 'Settled or captured payments cannot be deleted.',
            ], 409);
        }

        $payment->delete();

        return response()->json(null, 204);
    }

    public function notification(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'order_id' => ['required', 'string'],
            'status_code' => ['required', 'string'],
            'gross_amount' => ['required', 'string'],
            'signature_key' => ['required', 'string'],
            'transaction_status' => ['required', 'string'],
            'fraud_status' => ['nullable', 'string'],
            'transaction_id' => ['nullable', 'string'],
            'payment_type' => ['nullable', 'string'],
            'transaction_time' => ['nullable', 'date'],
            'settlement_time' => ['nullable', 'date'],
            'expiry_time' => ['nullable', 'date'],
            'status_message' => ['nullable', 'string'],
        ]);

        if (! $this->midtrans->isValidSignature(
            $payload['order_id'],
            $payload['status_code'],
            $payload['gross_amount'],
            $payload['signature_key'],
        )) {
            return response()->json(['message' => 'Invalid Midtrans signature.'], 403);
        }

        $payment = Payment::where('gateway_order_id', $payload['order_id'])->first();

        if ($payment === null) {
            return response()->json(['message' => 'Payment not found.'], 404);
        }

        DB::transaction(function () use ($payment, $payload, $request): void {
            $transactionStatus = $payload['transaction_status'];
            $fraudStatus = $payload['fraud_status'] ?? null;

            $payment->update([
                'transaction_id' => $payload['transaction_id'] ?? $payment->transaction_id,
                'payment_method' => $payload['payment_type'] ?? $payment->payment_method,
                'transaction_status' => $transactionStatus,
                'fraud_status' => $fraudStatus,
                'transaction_time' => $payload['transaction_time'] ?? $payment->transaction_time,
                'settlement_time' => $payload['settlement_time'] ?? $payment->settlement_time,
                'expiry_time' => $payload['expiry_time'] ?? $payment->expiry_time,
                'gateway_response' => $request->all(),
                'failure_reason' => in_array($transactionStatus, ['deny', 'cancel', 'expire', 'failure'], true)
                    ? ($payload['status_message'] ?? $payment->failure_reason)
                    : null,
            ]);

            $payment->order->update([
                'payment_status' => $this->midtrans->mapOrderPaymentStatus(
                    $transactionStatus,
                    $fraudStatus,
                ),
            ]);
        });

        return response()->json([
            'message' => 'Notification processed successfully.',
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        return $this->exportTable(
            request: $request,
            query: Payment::query()->with('order')->orderBy('id'),
            filePrefix: 'Payment',
            sheetName: 'Payments',
            headers: [
                'ID',
                'Order Number',
                'Payment Gateway',
                'Gateway Order ID',
                'Transaction ID',
                'Payment Method',
                'Transaction Status',
                'Fraud Status',
                'Gross Amount',
                'Currency',
                'Transaction Time',
                'Settlement Time',
            ],
            rowMapper: static fn (Payment $payment): array => [
                $payment->id,
                $payment->order?->order_number,
                $payment->payment_gateway,
                $payment->gateway_order_id,
                $payment->transaction_id,
                $payment->payment_method,
                $payment->transaction_status,
                $payment->fraud_status,
                $payment->gross_amount,
                $payment->currency,
                $payment->transaction_time?->toDateTimeString(),
                $payment->settlement_time?->toDateTimeString(),
            ],
        );
    }
}
