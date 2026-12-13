<?php

namespace Modules\Director\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class DirectorAccessMiddleware
{
    /**
     * Enforce role- and permission-based access control on Director endpoints.
     *
     * Only 'director' and 'admin' roles may access /api/director/* endpoints.
     * - NULL (unconfigured) permissions fall back to role defaults.
     * - Explicit permission arrays (including []) are strictly enforced.
     * - system.admin grants full access for Admin users.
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

        // Student, Faculty, and non-Director/non-Admin roles must not access Director-only endpoints.
        if (!in_array($role, ['director', 'admin'], true)) {
            return response()->json([
                'error' => 'Forbidden: Director privileges required.'
            ], 403);
        }

        $permissionsConfigured = array_key_exists('permissions_configured', $authUser)
            ? (bool) $authUser['permissions_configured']
            : (array_key_exists('permissions', $authUser) && $authUser['permissions'] !== null);

        if (!$permissionsConfigured) {
            // NULL (unconfigured) permissions fall back to role defaults for director/admin.
            return $next($request);
        }

        $rawPermissions = $authUser['permissions'] ?? [];
        $permissions = is_array($rawPermissions) ? $rawPermissions : [];

        if (in_array('system.admin', $permissions, true)) {
            return $next($request);
        }

        if (empty($requiredAnyPermissions)) {
            return response()->json([
                'error' => 'Forbidden: Missing required Director permission.'
            ], 403);
        }

        foreach ($requiredAnyPermissions as $perm) {
            if ($perm !== '' && in_array($perm, $permissions, true)) {
                return $next($request);
            }
        }

        return response()->json([
            'error' => 'Forbidden: Missing required Director permission.'
        ], 403);
    }
}
