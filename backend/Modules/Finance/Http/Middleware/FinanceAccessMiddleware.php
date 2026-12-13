<?php

namespace Modules\Finance\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class FinanceAccessMiddleware
{
    /**
     * Enforce role- and permission-based access control on Finance endpoints.
     *
     * Modes:
     * - 'read'  : Allows finance, admin, director, developer, coordinator, or users with
     *             view-finance / view-finance-readonly / system.admin.
     * - 'write' : Allows finance, admin, or users with view-finance / system.admin.
     *
     * Student and Faculty roles are always denied access to Finance endpoints.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @param  string  $mode
     * @return mixed
     */
    public function handle(Request $request, Closure $next, string $mode = 'read')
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

        // Student and Faculty users must never access Finance-only data or write operations.
        if (in_array($role, ['student', 'faculty'], true)) {
            return response()->json([
                'error' => 'Forbidden: Student and Faculty users cannot access Finance endpoints.'
            ], 403);
        }

        if ($permissionsConfigured) {
            // Explicit permissions array (including []) governs access without role fallback.
            $hasFullFinance = in_array('view-finance', $permissions, true)
                || in_array('system.admin', $permissions, true);
            $hasReadFinance = $hasFullFinance
                || in_array('view-finance-readonly', $permissions, true);
        } else {
            // NULL (unconfigured) permissions fall back to existing role defaults.
            $hasFullFinance = in_array($role, ['finance', 'admin'], true);
            $hasReadFinance = $hasFullFinance
                || in_array($role, ['director', 'developer', 'coordinator'], true);
        }

        if ($mode === 'write') {
            if (!$hasFullFinance) {
                return response()->json([
                    'error' => 'Forbidden: Full Finance permission required for write operations.'
                ], 403);
            }
            return $next($request);
        }

        if ($mode !== 'read') {
            return response()->json([
                'error' => 'Forbidden: Invalid Finance access mode.'
            ], 403);
        }

        if (!$hasReadFinance) {
            return response()->json([
                'error' => 'Forbidden: Finance read permission required.'
            ], 403);
        }

        return $next($request);
    }
}
