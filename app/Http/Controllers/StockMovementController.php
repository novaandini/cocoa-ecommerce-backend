<?php

namespace App\Http\Controllers;

use App\Http\Resources\StockMovementResource;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StockMovementController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = StockMovement::query()
            ->with(['batch.product', 'order', 'recordedBy'])
            ->latest('id');

        if ($request->filled('batch_id')) {
            $query->where('batch_id', $request->integer('batch_id'));
        }

        if ($request->filled('order_id')) {
            $query->where('order_id', $request->integer('order_id'));
        }

        if ($request->filled('movement_type')) {
            $query->where('movement_type', $request->string('movement_type')->toString());
        }

        return StockMovementResource::collection($query->paginate($this->perPage($request)));
    }

    public function show(StockMovement $stockMovement): StockMovementResource
    {
        return new StockMovementResource($stockMovement->load(['batch.product', 'order', 'recordedBy']));
    }

    public function export(Request $request): StreamedResponse
    {
        return $this->exportTable(
            request: $request,
            query: StockMovement::query()->with(['batch.product', 'order', 'recordedBy'])->orderBy('id'),
            filePrefix: 'StockMovement',
            sheetName: 'Stock Movements',
            headers: [
                'ID',
                'Batch Code',
                'Product Name',
                'Order Number',
                'Recorded By',
                'Movement Type',
                'Quantity (kg)',
                'Notes',
                'Created At',
            ],
            rowMapper: static fn (StockMovement $movement): array => [
                $movement->id,
                $movement->batch?->batch_code,
                $movement->batch?->product?->product_name,
                $movement->order?->order_number,
                $movement->recordedBy?->name,
                $movement->movement_type,
                $movement->quantity_kg,
                $movement->notes,
                (string) $movement->created_at,
            ],
        );
    }
}
