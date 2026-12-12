<?php

namespace Modules\Student\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class StudentAccessMiddleware
{
    /**
     * Enforce role- and permission-based access control on Student Portal endpoints.
     *
     * - Only 'student' and 'admin' roles may access /api/student/* endpoints.
     * - NULL (unconfigured) permissions fall back to role defaults.
     * - Explicit permission arrays (including []) are strictly enforced.
     * - system.admin grants access for Admin users unless permissions are explicitly revoked ([]).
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

        if (!in_array($role, ['student', 'admin'], true)) {
            return response()->json([
                'error' => 'Forbidden: Student Portal access required.'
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

        $required = empty($requiredAnyPermissions) ? ['view-student'] : $requiredAnyPermissions;
        foreach ($required as $perm) {
            if ($perm !== '' && in_array($perm, $permissions, true)) {
                return $next($request);
            }
        }

        return response()->json([
            'error' => 'Forbidden: Missing required Student permission.'
        ], 403);
    }
}
