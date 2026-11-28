<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Http\Resources\BranchResource;
use App\Models\Branch;
use App\Traits\ApiResponse;
use App\Traits\ResolvesSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BranchController extends Controller
{
    use ApiResponse, ResolvesSchool;

    public function index(Request $request): JsonResponse
    {
        $branches = Branch::where('school_id', $this->schoolId($request))
            ->orderByDesc('is_main')
            ->orderBy('name')
            ->get();

        return $this->success(BranchResource::collection($branches)->resolve(), 'Branches retrieved');
    }

    public function store(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'nameBn' => ['nullable', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50'],
            'address' => ['nullable', 'string'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'isMain' => ['nullable', 'boolean'],
            'isActive' => ['nullable', 'boolean'],
        ]);

        $branch = Branch::create([
            'school_id' => $schoolId,
            'name' => $validated['name'],
            'name_bn' => $validated['nameBn'] ?? null,
            'code' => $validated['code'],
            'address' => $validated['address'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'is_main' => $validated['isMain'] ?? false,
            'is_active' => $validated['isActive'] ?? true,
        ]);

        return $this->success((new BranchResource($branch))->resolve(), 'Branch created', 201);
    }

    public function show(Request $request, Branch $branch): JsonResponse
    {
        abort_if($branch->school_id !== $this->schoolId($request), 404);

        return $this->success((new BranchResource($branch))->resolve(), 'Branch retrieved');
    }

    public function update(Request $request, Branch $branch): JsonResponse
    {
        abort_if($branch->school_id !== $this->schoolId($request), 404);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'nameBn' => ['sometimes', 'nullable', 'string', 'max:255'],
            'code' => ['sometimes', 'string', 'max:50'],
            'address' => ['sometimes', 'nullable', 'string'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'isMain' => ['sometimes', 'boolean'],
            'isActive' => ['sometimes', 'boolean'],
        ]);

        $branch->update([
            'name' => $validated['name'] ?? $branch->name,
            'name_bn' => array_key_exists('nameBn', $validated) ? $validated['nameBn'] : $branch->name_bn,
            'code' => $validated['code'] ?? $branch->code,
            'address' => array_key_exists('address', $validated) ? $validated['address'] : $branch->address,
            'phone' => array_key_exists('phone', $validated) ? $validated['phone'] : $branch->phone,
            'email' => array_key_exists('email', $validated) ? $validated['email'] : $branch->email,
            'is_main' => $validated['isMain'] ?? $branch->is_main,
            'is_active' => $validated['isActive'] ?? $branch->is_active,
        ]);

        return $this->success((new BranchResource($branch))->resolve(), 'Branch updated');
    }

    public function destroy(Request $request, Branch $branch): JsonResponse
    {
        abort_if($branch->school_id !== $this->schoolId($request), 404);
        $branch->delete();

        return $this->success(null, 'Branch deleted');
    }
}
