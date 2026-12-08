<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateCustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CustomerController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Customer::query()->with('user')->latest();

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($subQuery) use ($search): void {
                $subQuery->where('company_name', 'like', "%{$search}%")
                    ->orWhere('tax_id', 'like', "%{$search}%");
            });
        }

        if ($request->has('is_active')) {
            $isActive = $request->boolean('is_active');
            $query->whereHas('user', fn ($userQuery) => $userQuery->where('is_active', $isActive));
        }

        if ($request->has('allow_public_company_name')) {
            $query->where('allow_public_company_name', $request->boolean('allow_public_company_name'));
        }

        return CustomerResource::collection($query->paginate());
    }

    public function show(Customer $customer): CustomerResource
    {
        return new CustomerResource($customer->load('user'));
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): CustomerResource
    {
        $customer->update($request->validated());

        return (new CustomerResource($customer->refresh()->load('user')))
            ->additional(['message' => 'Customer updated successfully.']);
    }
}
