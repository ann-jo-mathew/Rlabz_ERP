<?php

namespace Modules\Design\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class DesignAccessMiddleware
{
    /**
     * Enforce role- and permission-based access control on Design Studio endpoints.
     *
     * Modes:
     * - 'head'   : Restricted to 'design_head' and 'admin' roles (or system.admin / view-design
     *              when role is design_head/admin). Used for brand kit writes, designer account
     *              creation, team membership management, and global audit logs.
     * - 'studio' : Allows 'design_head', 'admin', or any user with explicit 'view-design'
     *              (e.g. active designers). NULL permissions fall back to design_head/admin defaults.
     *              Explicit [] denies access.
     *
     * Fails closed for any unknown mode.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @param  string  $mode
     * @return mixed
     */
    public function handle(Request $request, Closure $next, string $mode = 'studio')
    {
        $authUser = $request->auth_user;

        if (!$authUser) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $role = strtolower((string) ($authUser['role'] ?? ''));
        $permissionsConfigured = array_key_exists('permissions_configured', $authUser)
            ? (bool) $authUser['permissions_configured']
            : (array_key_exists('permissions', $authUser) && $authUser['permissions'] !== null);

        $rawPermissions = $authUser['permissions'] ?? [];
        $permissions = is_array($rawPermissions) ? $rawPermissions : [];

        $hasSystemAdmin = $permissionsConfigured && in_array('system.admin', $permissions, true);
        $hasViewDesign = $permissionsConfigured && in_array('view-design', $permissions, true);

        if ($mode === 'head') {
            if (!in_array($role, ['design_head', 'admin'], true)) {
                return response()->json([
                    'error' => 'Forbidden: Design Head privileges required.'
                ], 403);
            }

            if (!$permissionsConfigured || $hasSystemAdmin || $hasViewDesign) {
                return $next($request);
            }

            return response()->json([
                'error' => 'Forbidden: Design Head permission required.'
            ], 403);
        }

        if ($mode !== 'studio') {
            return response()->json([
                'error' => 'Forbidden: Invalid Design access mode.'
            ], 403);
        }

        if (!$permissionsConfigured) {
            if (in_array($role, ['design_head', 'admin'], true)) {
                return $next($request);
            }
            return response()->json([
                'error' => 'Forbidden: Design Studio access required.'
            ], 403);
        }

        if ($hasSystemAdmin || $hasViewDesign) {
            return $next($request);
        }

        return response()->json([
            'error' => 'Forbidden: Missing view-design permission.'
        ], 403);
    }
}
