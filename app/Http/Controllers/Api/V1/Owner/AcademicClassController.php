<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Http\Resources\AcademicClassResource;
use App\Models\AcademicClass;
use App\Traits\ApiResponse;
use App\Traits\ResolvesSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AcademicClassController extends Controller
{
    use ApiResponse, ResolvesSchool;

    public function index(Request $request): JsonResponse
    {
        $query = AcademicClass::where('school_id', $this->schoolId($request));

        if ($request->filled('isActive')) {
            $query->where('is_active', filter_var($request->query('isActive'), FILTER_VALIDATE_BOOLEAN));
        }

        $classes = $query->orderByDesc('id')->get();

        return $this->success(AcademicClassResource::collection($classes)->resolve(), 'Classes retrieved');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'nameBn' => ['nullable', 'string', 'max:100'],
            'numericOrder' => ['required', 'integer', 'min:0'],
            'category' => ['required', 'in:Primary,Secondary,Higher Secondary'],
            'group' => ['nullable', 'in:General,Science,Business Studies,Humanities'],
            'groups' => ['nullable', 'array'],
            'groups.*' => ['string', 'in:General,Science,Business Studies,Humanities'],
            'tuitionFeeDefault' => ['nullable', 'numeric', 'min:0'],
            'admissionFeeDefault' => ['required', 'numeric', 'min:0'],
            'description' => ['nullable', 'string'],
            'isActive' => ['nullable', 'boolean'],
        ]);

        $groups = isset($validated['groups'])
            ? array_values(array_unique($validated['groups']))
            : (! empty($validated['group']) ? [$validated['group']] : []);

        $cls = AcademicClass::create([
            'school_id' => $this->schoolId($request),
            'name' => $validated['name'],
            'name_bn' => $validated['nameBn'] ?? null,
            'numeric_order' => $validated['numericOrder'],
            'category' => $validated['category'],
            'group' => $groups[0] ?? null,
            'groups' => $groups,
            'tuition_fee_default' => $validated['tuitionFeeDefault'] ?? null,
            'admission_fee_default' => $validated['admissionFeeDefault'],
            'description' => $validated['description'] ?? null,
            'is_active' => $validated['isActive'] ?? true,
        ]);

        return $this->success((new AcademicClassResource($cls))->resolve(), 'Class created', 201);
    }

    public function show(Request $request, AcademicClass $academicClass): JsonResponse
    {
        abort_if($academicClass->school_id !== $this->schoolId($request), 404);

        return $this->success((new AcademicClassResource($academicClass))->resolve(), 'Class retrieved');
    }

    public function update(Request $request, AcademicClass $academicClass): JsonResponse
    {
        abort_if($academicClass->school_id !== $this->schoolId($request), 404);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'nameBn' => ['sometimes', 'nullable', 'string', 'max:100'],
            'numericOrder' => ['sometimes', 'integer', 'min:0'],
            'category' => ['sometimes', 'in:Primary,Secondary,Higher Secondary'],
            'group' => ['sometimes', 'nullable', 'in:General,Science,Business Studies,Humanities'],
            'groups' => ['sometimes', 'nullable', 'array'],
            'groups.*' => ['string', 'in:General,Science,Business Studies,Humanities'],
            'tuitionFeeDefault' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'admissionFeeDefault' => ['sometimes', 'numeric', 'min:0'],
            'description' => ['sometimes', 'nullable', 'string'],
            'isActive' => ['sometimes', 'boolean'],
        ]);

        $groups = $academicClass->groups ?? ($academicClass->group ? [$academicClass->group] : []);
        if (array_key_exists('groups', $validated)) {
            $groups = array_values(array_unique($validated['groups'] ?? []));
        } elseif (array_key_exists('group', $validated)) {
            $groups = ! empty($validated['group']) ? [$validated['group']] : [];
        }

        $academicClass->update([
            'name' => $validated['name'] ?? $academicClass->name,
            'name_bn' => array_key_exists('nameBn', $validated) ? $validated['nameBn'] : $academicClass->name_bn,
            'numeric_order' => $validated['numericOrder'] ?? $academicClass->numeric_order,
            'category' => $validated['category'] ?? $academicClass->category,
            'group' => $groups[0] ?? null,
            'groups' => $groups,
            'tuition_fee_default' => array_key_exists('tuitionFeeDefault', $validated) ? $validated['tuitionFeeDefault'] : $academicClass->tuition_fee_default,
            'admission_fee_default' => array_key_exists('admissionFeeDefault', $validated) ? $validated['admissionFeeDefault'] : $academicClass->admission_fee_default,
            'description' => array_key_exists('description', $validated) ? $validated['description'] : $academicClass->description,
            'is_active' => $validated['isActive'] ?? $academicClass->is_active,
        ]);

        return $this->success((new AcademicClassResource($academicClass))->resolve(), 'Class updated');
    }

    public function toggleStatus(Request $request, AcademicClass $academicClass): JsonResponse
    {
        abort_if($academicClass->school_id !== $this->schoolId($request), 404);

        $validated = $request->validate([
            'isActive' => ['sometimes', 'boolean'],
        ]);

        $academicClass->update([
            'is_active' => $validated['isActive'] ?? ! $academicClass->is_active,
        ]);

        return $this->success(
            (new AcademicClassResource($academicClass))->resolve(),
            $academicClass->is_active ? 'Class activated' : 'Class deactivated'
        );
    }

    public function destroy(Request $request, AcademicClass $academicClass): JsonResponse
    {
        abort_if($academicClass->school_id !== $this->schoolId($request), 404);
        $academicClass->delete();

        return $this->success(null, 'Class deleted');
    }
}
