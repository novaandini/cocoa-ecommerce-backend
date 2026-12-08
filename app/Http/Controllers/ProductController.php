<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Product::query()->latest();

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($subQuery) use ($search): void {
                $subQuery->where('product_name', 'like', "%{$search}%")
                    ->orWhere('product_code', 'like', "%{$search}%");
            });
        }

        if ($request->filled('product_type')) {
            $query->where('product_type', $request->string('product_type')->toString());
        }

        if ($request->filled('grade')) {
            $query->where('grade', $request->string('grade')->toString());
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        return ProductResource::collection($query->paginate($this->perPage($request)));
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $product = Product::create($request->validated());

        return (new ProductResource($product))
            ->additional(['message' => 'Product created successfully.'])
            ->response()
            ->setStatusCode(201);
    }

    public function show(Product $product): ProductResource
    {
        return new ProductResource($product);
    }

    public function update(UpdateProductRequest $request, Product $product): ProductResource
    {
        $product->update([
            ...$request->validated(),
            'updated_by' => $request->user()->id,
        ]);

        return (new ProductResource($product->refresh()))
            ->additional(['message' => 'Product updated successfully.']);
    }

    public function destroy(Product $product): JsonResponse
    {
        if ($product->batches()->exists() || $product->orderItems()->exists()) {
            return response()->json([
                'message' => 'This product cannot be deleted because it is used by batches or order items.',
            ], 409);
        }

        $product->delete();

        return response()->json(null, 204);
    }

    public function export(Request $request): StreamedResponse
    {
        return $this->exportTable(
            request: $request,
            query: Product::query()->orderBy('id'),
            filePrefix: 'Product',
            sheetName: 'Products',
            headers: [
                'ID',
                'Product Code',
                'Product Name',
                'Product Type',
                'Grade',
                'Description',
                'Price Per Kg',
                'Image URL',
                'Is Active',
                'Updated By',
                'Created At',
                'Updated At',
            ],
            rowMapper: static fn (Product $product): array => [
                $product->id,
                $product->product_code,
                $product->product_name,
                $product->product_type,
                $product->grade,
                $product->description,
                $product->price_per_kg,
                $product->image_url,
                $product->is_active ? 'Yes' : 'No',
                $product->updated_by,
                $product->created_at?->toDateTimeString(),
                $product->updated_at?->toDateTimeString(),
            ],
        );
    }
}
