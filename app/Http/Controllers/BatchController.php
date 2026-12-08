<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBatchRequest;
use App\Http\Requests\UpdateBatchRequest;
use App\Http\Resources\BatchResource;
use App\Models\Batch;
use App\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BatchController extends Controller
{
    public function __construct(private readonly StockService $stock) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Batch::query()->with('product')->latest();

        if ($request->filled('product_id')) {
            $query->where('product_id', $request->integer('product_id'));
        }

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($subQuery) use ($search): void {
                $subQuery->where('batch_code', 'like', "%{$search}%")
                    ->orWhere('origin', 'like', "%{$search}%");
            });
        }

        return BatchResource::collection($query->paginate($this->perPage($request)));
    }

    public function store(StoreBatchRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $validated['available_quantity_kg'] ??= $validated['initial_quantity_kg'];

        $batch = DB::transaction(function () use ($validated, $request): Batch {
            $batch = Batch::create($validated);
            $this->stock->recordInitialBatchStock($batch, $request->user()->id);

            return $batch;
        });

        return (new BatchResource($batch->load('product')))
            ->additional(['message' => 'Batch created successfully.'])
            ->response()
            ->setStatusCode(201);
    }

    public function show(Batch $batch): BatchResource
    {
        return new BatchResource($batch->load('product'));
    }

    public function update(UpdateBatchRequest $request, Batch $batch): BatchResource
    {
        $batch->update($request->validated());

        return (new BatchResource($batch->refresh()->load('product')))
            ->additional(['message' => 'Batch updated successfully.']);
    }

    public function destroy(Batch $batch): JsonResponse
    {
        if (
            $batch->orderItems()->exists()
            || $batch->qualityChecks()->exists()
            || $batch->stockMovements()->exists()
        ) {
            return response()->json([
                'message' => 'This batch cannot be deleted because it is used by order items, quality checks, or stock movements.',
            ], 409);
        }

        $batch->delete();

        return response()->json([
            'message' => 'Batch deleted successfully.',
        ], 200);
    }

    public function export(Request $request): StreamedResponse
    {
        return $this->exportTable(
            request: $request,
            query: Batch::query()->with('product')->orderBy('id'),
            filePrefix: 'Batch',
            sheetName: 'Batches',
            headers: [
                'ID',
                'Product Code',
                'Product Name',
                'Batch Code',
                'Origin',
                'Harvest Date',
                'Production Date',
                'Initial Quantity (kg)',
                'Available Quantity (kg)',
                'Notes',
                'Created At',
                'Updated At',
            ],
            rowMapper: static fn (Batch $batch): array => [
                $batch->id,
                $batch->product?->product_code,
                $batch->product?->product_name,
                $batch->batch_code,
                $batch->origin,
                $batch->harvest_date?->toDateString(),
                $batch->production_date?->toDateString(),
                $batch->initial_quantity_kg,
                $batch->available_quantity_kg,
                $batch->notes,
                $batch->created_at?->toDateTimeString(),
                $batch->updated_at?->toDateTimeString(),
            ],
        );
    }
}
