<?php

namespace App\Http\Middleware;

use App\Traits\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    use ApiResponse;

    /**
     * Ensure the authenticated user has one of the allowed roles.
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return $this->error('Unauthenticated.', 401, null, 'UNAUTHENTICATED');
        }

        if (! $user->is_active) {
            return $this->error('Your account is inactive.', 403, null, 'ACCOUNT_INACTIVE');
        }

        if (! empty($roles) && ! in_array($user->role, $roles, true)) {
            return $this->error('Forbidden. Insufficient role permissions.', 403, null, 'FORBIDDEN');
        }

        return $next($request);
    }
}
