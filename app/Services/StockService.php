<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\StockMovement;
use Illuminate\Validation\ValidationException;

class StockService
{
    public function recordInitialBatchStock(Batch $batch, int $recordedBy): ?StockMovement
    {
        if ((float) $batch->initial_quantity_kg <= 0) {
            return null;
        }

        return StockMovement::create([
            'batch_id' => $batch->id,
            'order_id' => null,
            'recorded_by' => $recordedBy,
            'movement_type' => 'in',
            'quantity_kg' => $batch->initial_quantity_kg,
            'notes' => "Initial stock received for batch {$batch->batch_code}.",
        ]);
    }

    public function allocateForOrderItem(Order $order, OrderItem $item, int $recordedBy, string $errorKey = 'quantity_kg'): ?StockMovement
    {
        if ($item->batch_id === null) {
            return null;
        }

        return $this->adjustBatchStock(
            batchId: $item->batch_id,
            delta: -(float) $item->quantity_kg,
            movementType: 'out',
            quantityKg: (float) $item->quantity_kg,
            recordedBy: $recordedBy,
            orderId: $order->id,
            notes: "Stock allocated to order {$order->order_number}.",
            errorKey: $errorKey,
        );
    }

    public function releaseForOrderItem(Order $order, int $batchId, float $quantityKg, int $recordedBy, string $notes): StockMovement
    {
        return $this->adjustBatchStock(
            batchId: $batchId,
            delta: $quantityKg,
            movementType: 'in',
            quantityKg: $quantityKg,
            recordedBy: $recordedBy,
            orderId: $order->id,
            notes: $notes,
        );
    }

    public function restoreOrderStock(Order $order, int $recordedBy): void
    {
        $order->loadMissing('orderItems');

        foreach ($order->orderItems as $item) {
            if ($item->batch_id === null) {
                continue;
            }

            $this->releaseForOrderItem(
                order: $order,
                batchId: $item->batch_id,
                quantityKg: (float) $item->quantity_kg,
                recordedBy: $recordedBy,
                notes: "Stock restored from cancelled order {$order->order_number}.",
            );
        }
    }

    private function adjustBatchStock(
        int $batchId,
        float $delta,
        string $movementType,
        float $quantityKg,
        int $recordedBy,
        ?int $orderId,
        string $notes,
        string $errorKey = 'quantity_kg',
    ): StockMovement {
        $batch = Batch::query()->lockForUpdate()->findOrFail($batchId);
        $newAvailable = round((float) $batch->available_quantity_kg + $delta, 3);

        if ($newAvailable < 0) {
            throw ValidationException::withMessages([
                $errorKey => ['Insufficient available stock in the selected batch.'],
            ]);
        }

        $batch->update(['available_quantity_kg' => $newAvailable]);

        return StockMovement::create([
            'batch_id' => $batch->id,
            'order_id' => $orderId,
            'recorded_by' => $recordedBy,
            'movement_type' => $movementType,
            'quantity_kg' => $quantityKg,
            'notes' => $notes,
        ]);
    }
}
