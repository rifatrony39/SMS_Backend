<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\BranchResource;
use App\Http\Resources\SchoolResource;
use App\Models\School;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TenantController extends Controller
{
    use ApiResponse;

    public function resolve(Request $request): JsonResponse
    {
        $domain = $request->query('domain');

        $school = null;
        if ($domain && ! in_array($domain, ['localhost', '127.0.0.1'], true)) {
            $school = School::where('domain', $domain)
                ->orWhere('custom_domain', $domain)
                ->orWhere('subdomain', $domain)
                ->first();
        }

        if (! $school) {
            $school = School::where('status', 'active')->first();
        }

        if (! $school) {
            return $this->error('Tenant not found.', 404, null, 'TENANT_NOT_FOUND');
        }

        return $this->success((new SchoolResource($school))->resolve(), 'Tenant resolved');
    }

    public function settings(School $school): JsonResponse
    {
        return $this->success($school->settings ?? [], 'School settings retrieved');
    }

    public function updateSettings(Request $request, School $school): JsonResponse
    {
        $validated = $request->validate([
            'currency' => ['sometimes', 'string', 'max:10'],
            'currencySymbol' => ['sometimes', 'string', 'max:5'],
            'timezone' => ['sometimes', 'string', 'max:64'],
            'dateFormat' => ['sometimes', 'string', 'max:32'],
            'academicYearId' => ['sometimes', 'nullable', 'string'],
            'language' => ['sometimes', 'in:en,bn'],
        ]);

        $settings = array_merge($school->settings ?? [], $validated);
        $school->update(['settings' => $settings]);

        return $this->success($school->settings, 'School settings updated');
    }

    public function branches(School $school): JsonResponse
    {
        $branches = $school->branches()->orderByDesc('is_main')->orderBy('name')->get();

        return $this->success(BranchResource::collection($branches)->resolve(), 'Branches retrieved');
    }
}
