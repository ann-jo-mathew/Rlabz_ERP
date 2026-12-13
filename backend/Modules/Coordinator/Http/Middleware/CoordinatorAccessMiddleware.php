<?php

namespace Modules\Coordinator\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class CoordinatorAccessMiddleware
{
    /**
     * Enforce role- and permission-based access control on Coordinator endpoints.
     *
     * - Student, Faculty, and non-Coordinator/non-Admin roles are denied (403).
     * - NULL (unconfigured) permissions fall back to role defaults.
     * - Explicit permission arrays (including []) are strictly enforced.
     * - system.admin grants access for Admin users unless permissions are explicitly revoked ([]).
     * - Fails closed if no required permissions are specified.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @param  string  ...$requiredAnyPermissions
     * @return mixed
     */
    public function handle(Request $request, Closure $next, string ...$requiredAnyPermissions)
    {
        $authUser = $request->auth_user;

        if (!$authUser) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $role = strtolower((string) ($authUser['role'] ?? ''));

        if (!in_array($role, ['coordinator', 'admin'], true)) {
            return response()->json([
                'error' => 'Forbidden: Coordinator privileges required.'
            ], 403);
        }

        $permissionsConfigured = array_key_exists('permissions_configured', $authUser)
            ? (bool) $authUser['permissions_configured']
            : (array_key_exists('permissions', $authUser) && $authUser['permissions'] !== null);

        if (!$permissionsConfigured) {
            return $next($request);
        }

        $rawPermissions = $authUser['permissions'] ?? [];
        $permissions = is_array($rawPermissions) ? $rawPermissions : [];

        if (in_array('system.admin', $permissions, true)) {
            return $next($request);
        }

        if (empty($requiredAnyPermissions)) {
            return response()->json([
                'error' => 'Forbidden: Missing required Coordinator permission.'
            ], 403);
        }

        foreach ($requiredAnyPermissions as $perm) {
            if ($perm !== '' && in_array($perm, $permissions, true)) {
                return $next($request);
            }
        }

        return response()->json([
            'error' => 'Forbidden: Missing required Coordinator permission.'
        ], 403);
    }
}
