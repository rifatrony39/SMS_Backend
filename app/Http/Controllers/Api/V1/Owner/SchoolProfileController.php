<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Http\Resources\SchoolResource;
use App\Models\School;
use App\Traits\ApiResponse;
use App\Traits\ResolvesSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SchoolProfileController extends Controller
{
    use ApiResponse, ResolvesSchool;

    public function show(Request $request): JsonResponse
    {
        $school = School::findOrFail($this->schoolId($request));

        return $this->success((new SchoolResource($school))->resolve(), 'School profile retrieved');
    }

    public function update(Request $request): JsonResponse
    {
        $school = School::findOrFail($this->schoolId($request));

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'nameBn' => ['sometimes', 'nullable', 'string', 'max:255'],
            'eiinNumber' => ['sometimes', 'nullable', 'string', 'max:50'],
            'board' => ['sometimes', 'nullable', 'string', 'max:100'],
            'email' => ['sometimes', 'email', 'max:255'],
            'phone' => ['sometimes', 'string', 'max:30'],
            'address' => ['sometimes', 'nullable', 'string'],
            'branding' => ['sometimes', 'array'],
            'settings' => ['sometimes', 'array'],
        ]);

        $school->update([
            'name' => $validated['name'] ?? $school->name,
            'name_bn' => array_key_exists('nameBn', $validated) ? $validated['nameBn'] : $school->name_bn,
            'eiin_number' => array_key_exists('eiinNumber', $validated) ? $validated['eiinNumber'] : $school->eiin_number,
            'board' => array_key_exists('board', $validated) ? $validated['board'] : $school->board,
            'email' => $validated['email'] ?? $school->email,
            'phone' => $validated['phone'] ?? $school->phone,
            'address' => array_key_exists('address', $validated) ? $validated['address'] : $school->address,
            'branding' => isset($validated['branding']) ? array_merge($school->branding ?? [], $validated['branding']) : $school->branding,
            'settings' => isset($validated['settings']) ? array_merge($school->settings ?? [], $validated['settings']) : $school->settings,
        ]);

        return $this->success((new SchoolResource($school))->resolve(), 'School profile updated');
    }
}
