<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = User::query()->latest();

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($subQuery) use ($search): void {
                $subQuery->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone_number', 'like', "%{$search}%");
            });
        }

        if ($request->filled('role')) {
            $query->where('role', $request->string('role')->toString());
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        return UserResource::collection($query->paginate($this->perPage($request)));
    }

    public function show(User $user): UserResource
    {
        return new UserResource($user);
    }

    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $validated = $request->validated();

        DB::transaction(function () use ($user, $validated): void {
            $user->update($validated);

            if (array_key_exists('is_active', $validated) && ! $validated['is_active']) {
                $user->tokens()->delete();
            }
        });

        return (new UserResource($user->refresh()))
            ->additional(['message' => 'User updated successfully.']);
    }

    public function export(Request $request): StreamedResponse
    {
        return $this->exportTable(
            request: $request,
            query: User::query()->orderBy('id'),
            filePrefix: 'User',
            sheetName: 'Users',
            headers: [
                'ID',
                'Name',
                'Email',
                'Phone Number',
                'Role',
                'Is Active',
                'SSO Provider',
                'Created At',
                'Updated At',
            ],
            rowMapper: static fn (User $user): array => [
                $user->id,
                $user->name,
                $user->email,
                $user->phone_number,
                $user->role,
                $user->is_active ? 'Yes' : 'No',
                $user->sso_provider,
                $user->created_at?->toDateTimeString(),
                $user->updated_at?->toDateTimeString(),
            ],
        );
    }
}
