<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Http\Resources\ClassSectionResource;
use App\Models\ClassSection;
use App\Traits\ApiResponse;
use App\Traits\ResolvesSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClassSectionController extends Controller
{
    use ApiResponse, ResolvesSchool;

    public function index(Request $request): JsonResponse
    {
        $query = ClassSection::where('school_id', $this->schoolId($request));

        if ($request->filled('classId')) {
            $query->where('class_id', $request->query('classId'));
        }

        $sections = $query->orderBy('class_id')->orderBy('name')->get();

        return $this->success(ClassSectionResource::collection($sections)->resolve(), 'Sections retrieved');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'classId' => ['required', 'integer', 'exists:academic_classes,id'],
            'name' => ['required', 'string', 'max:100'],
            'nameBn' => ['nullable', 'string', 'max:100'],
            'roomNumber' => ['nullable', 'string', 'max:50'],
            'capacity' => ['required', 'integer', 'min:1'],
            'classTeacherId' => ['nullable', 'integer', 'exists:teachers,id'],
        ]);

        $section = ClassSection::create([
            'school_id' => $this->schoolId($request),
            'class_id' => $validated['classId'],
            'name' => $validated['name'],
            'name_bn' => $validated['nameBn'] ?? null,
            'room_number' => $validated['roomNumber'] ?? null,
            'capacity' => $validated['capacity'],
            'class_teacher_id' => $validated['classTeacherId'] ?? null,
        ]);

        return $this->success((new ClassSectionResource($section))->resolve(), 'Section created', 201);
    }

    public function show(Request $request, ClassSection $section): JsonResponse
    {
        abort_if($section->school_id !== $this->schoolId($request), 404);

        return $this->success((new ClassSectionResource($section))->resolve(), 'Section retrieved');
    }

    public function update(Request $request, ClassSection $section): JsonResponse
    {
        abort_if($section->school_id !== $this->schoolId($request), 404);

        $validated = $request->validate([
            'classId' => ['sometimes', 'integer', 'exists:academic_classes,id'],
            'name' => ['sometimes', 'string', 'max:100'],
            'nameBn' => ['sometimes', 'nullable', 'string', 'max:100'],
            'roomNumber' => ['sometimes', 'nullable', 'string', 'max:50'],
            'capacity' => ['sometimes', 'integer', 'min:1'],
            'classTeacherId' => ['sometimes', 'nullable', 'integer', 'exists:teachers,id'],
        ]);

        $section->update([
            'class_id' => $validated['classId'] ?? $section->class_id,
            'name' => $validated['name'] ?? $section->name,
            'name_bn' => array_key_exists('nameBn', $validated) ? $validated['nameBn'] : $section->name_bn,
            'room_number' => array_key_exists('roomNumber', $validated) ? $validated['roomNumber'] : $section->room_number,
            'capacity' => $validated['capacity'] ?? $section->capacity,
            'class_teacher_id' => array_key_exists('classTeacherId', $validated) ? $validated['classTeacherId'] : $section->class_teacher_id,
        ]);

        return $this->success((new ClassSectionResource($section))->resolve(), 'Section updated');
    }

    public function destroy(Request $request, ClassSection $section): JsonResponse
    {
        abort_if($section->school_id !== $this->schoolId($request), 404);
        $section->delete();

        return $this->success(null, 'Section deleted');
    }
}
