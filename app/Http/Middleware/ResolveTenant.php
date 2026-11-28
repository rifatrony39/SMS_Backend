<?php

namespace App\Http\Middleware;

use App\Models\School;
use App\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    public function __construct(protected TenantContext $tenantContext) {}

    /**
     * Resolve the current school tenant from authenticated user or X-Tenant-Domain header.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $school = null;
        $user = $request->user();

        if ($user && $user->school_id) {
            $school = School::find($user->school_id);
        }

        if (! $school && $request->hasHeader('X-Tenant-Domain')) {
            $domain = $request->header('X-Tenant-Domain');
            if ($domain && ! in_array($domain, ['localhost', '127.0.0.1'], true)) {
                $school = School::where('domain', $domain)
                    ->orWhere('custom_domain', $domain)
                    ->orWhere('subdomain', $domain)
                    ->first();
            }
        }

        if (! $school) {
            $school = School::where('status', 'active')->first();
        }

        $this->tenantContext->setSchool($school);

        return $next($request);
    }
}
