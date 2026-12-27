<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Http\Resources\AcademicSessionResource;
use App\Models\AcademicSession;
use App\Traits\ApiResponse;
use App\Traits\ResolvesSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AcademicSessionController extends Controller
{
    use ApiResponse, ResolvesSchool;

    public function index(Request $request): JsonResponse
    {
        $sessions = AcademicSession::where('school_id', $this->schoolId($request))
            ->orderByDesc('is_current')
            ->orderByDesc('name')
            ->get();

        return $this->success(AcademicSessionResource::collection($sessions)->resolve(), 'Academic sessions retrieved');
    }

    public function store(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:50',
                Rule::unique('academic_sessions', 'name')->where('school_id', $schoolId),
            ],
            'startDate' => ['nullable', 'date'],
            'endDate' => ['nullable', 'date', 'after_or_equal:startDate'],
            'isCurrent' => ['nullable', 'boolean'],
            'status' => ['nullable', 'in:active,archived,upcoming'],
        ]);

        $session = DB::transaction(function () use ($schoolId, $validated): AcademicSession {
            if (! empty($validated['isCurrent'])) {
                AcademicSession::where('school_id', $schoolId)->update(['is_current' => false]);
            }

            return AcademicSession::create([
                'school_id' => $schoolId,
                'name' => $validated['name'],
                'start_date' => $validated['startDate'] ?? null,
                'end_date' => $validated['endDate'] ?? null,
                'is_current' => $validated['isCurrent'] ?? false,
                'status' => $validated['status'] ?? 'active',
            ]);
        });

        return $this->success((new AcademicSessionResource($session))->resolve(), 'Academic session created', 201);
    }

    public function update(Request $request, AcademicSession $session): JsonResponse
    {
        abort_if($session->school_id !== $this->schoolId($request), 404);

        $validated = $request->validate([
            'name' => [
                'sometimes',
                'string',
                'max:50',
                Rule::unique('academic_sessions', 'name')
                    ->where('school_id', $session->school_id)
                    ->ignore($session->id),
            ],
            'startDate' => ['sometimes', 'nullable', 'date'],
            'endDate' => ['sometimes', 'nullable', 'date'],
            'isCurrent' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'in:active,archived,upcoming'],
        ]);

        DB::transaction(function () use ($session, $validated): void {
            if (! empty($validated['isCurrent'])) {
                AcademicSession::where('school_id', $session->school_id)->update(['is_current' => false]);
            }

            $session->update([
                'name' => $validated['name'] ?? $session->name,
                'start_date' => array_key_exists('startDate', $validated) ? $validated['startDate'] : $session->start_date,
                'end_date' => array_key_exists('endDate', $validated) ? $validated['endDate'] : $session->end_date,
                'is_current' => $validated['isCurrent'] ?? $session->is_current,
                'status' => $validated['status'] ?? $session->status,
            ]);
        });

        return $this->success((new AcademicSessionResource($session))->resolve(), 'Academic session updated');
    }

    public function setCurrent(Request $request, AcademicSession $session): JsonResponse
    {
        abort_if($session->school_id !== $this->schoolId($request), 404);

        DB::transaction(function () use ($session): void {
            AcademicSession::where('school_id', $session->school_id)->update(['is_current' => false]);
            $session->update(['is_current' => true, 'status' => 'active']);
        });

        return $this->success((new AcademicSessionResource($session))->resolve(), 'Current academic session updated');
    }

    public function destroy(Request $request, AcademicSession $session): JsonResponse
    {
        abort_if($session->school_id !== $this->schoolId($request), 404);
        $session->delete();

        return $this->success(null, 'Academic session deleted');
    }
}
