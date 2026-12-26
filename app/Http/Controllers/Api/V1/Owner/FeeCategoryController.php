<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Http\Resources\FeeCategoryResource;
use App\Models\FeeCategory;
use App\Traits\ApiResponse;
use App\Traits\ResolvesSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FeeCategoryController extends Controller
{
    use ApiResponse, ResolvesSchool;

    /**
     * Generate next FEE-XX code for the school.
     */
    private function generateCode(int $schoolId): string
    {
        $sequence = FeeCategory::where('school_id', $schoolId)->count() + 1;

        do {
            $code = 'FEE-'.str_pad((string) $sequence, 2, '0', STR_PAD_LEFT);
            $exists = FeeCategory::where('school_id', $schoolId)
                ->where('code', $code)
                ->exists();
            $sequence++;
        } while ($exists);

        return $code;
    }

    public function index(Request $request): JsonResponse
    {
        $query = FeeCategory::where('school_id', $this->schoolId($request));

        if ($request->filled('isActive')) {
            $query->where('is_active', filter_var($request->query('isActive'), FILTER_VALIDATE_BOOLEAN));
        }

        $categories = $query->orderBy('code')->get();

        return $this->success(FeeCategoryResource::collection($categories)->resolve(), 'Fee categories retrieved');
    }

    public function store(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'nameBn' => ['nullable', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:30'],
            'isDefault' => ['nullable', 'boolean'],
            'isActive' => ['nullable', 'boolean'],
        ]);

        $code = ! empty($validated['code'])
            ? strtoupper(trim($validated['code']))
            : $this->generateCode($schoolId);

        $category = FeeCategory::create([
            'school_id' => $schoolId,
            'code' => $code,
            'name' => $validated['name'],
            'name_bn' => $validated['nameBn'] ?? null,
            'is_default' => $validated['isDefault'] ?? false,
            'is_active' => $validated['isActive'] ?? true,
        ]);

        return $this->success((new FeeCategoryResource($category))->resolve(), 'Fee category created', 201);
    }

    public function show(Request $request, FeeCategory $category): JsonResponse
    {
        abort_if($category->school_id !== $this->schoolId($request), 404);

        return $this->success((new FeeCategoryResource($category))->resolve(), 'Fee category retrieved');
    }

    public function update(Request $request, FeeCategory $category): JsonResponse
    {
        abort_if($category->school_id !== $this->schoolId($request), 404);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:150'],
            'nameBn' => ['sometimes', 'nullable', 'string', 'max:150'],
            'code' => ['sometimes', 'string', 'max:30'],
            'isActive' => ['sometimes', 'boolean'],
        ]);

        $category->update([
            'name' => $validated['name'] ?? $category->name,
            'name_bn' => array_key_exists('nameBn', $validated) ? $validated['nameBn'] : $category->name_bn,
            'code' => isset($validated['code']) ? strtoupper(trim($validated['code'])) : $category->code,
            'is_active' => $validated['isActive'] ?? $category->is_active,
        ]);

        return $this->success((new FeeCategoryResource($category))->resolve(), 'Fee category updated');
    }

    public function destroy(Request $request, FeeCategory $category): JsonResponse
    {
        abort_if($category->school_id !== $this->schoolId($request), 404);

        if ($category->is_default) {
            return $this->error('Default fee categories cannot be deleted.', 422, null, 'DEFAULT_CATEGORY');
        }

        $category->delete();

        return $this->success(null, 'Fee category deleted');
    }
}
