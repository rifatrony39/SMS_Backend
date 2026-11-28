<?php

namespace App\Traits;

use App\Services\TenantContext;
use Illuminate\Http\Request;

trait ResolvesSchool
{
    protected function schoolId(Request $request): int
    {
        $user = $request->user();
        if ($user && $user->school_id) {
            return (int) $user->school_id;
        }

        $tenantSchoolId = app(TenantContext::class)->getSchoolId();
        if ($tenantSchoolId) {
            return $tenantSchoolId;
        }

        abort(422, 'No active school tenant could be resolved.');
    }
}
