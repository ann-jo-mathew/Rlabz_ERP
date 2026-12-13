<?php

namespace Modules\Auth\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class JwtMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $token = $request->bearerToken();
        if (!$token) {
            return response()->json(['status' => 'Authorization Token not found'], 401);
        }

        $parts = explode('.', $token);
        if (count($parts) === 3) {
            $signature = hash_hmac('sha256', $parts[0] . "." . $parts[1], config('app.key'), true);
            $base64UrlSignature = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($signature));
            
            if (hash_equals($base64UrlSignature, $parts[2])) {
                $payload = json_decode(base64_decode(str_replace(['-', '_'], ['+', '/'], $parts[1])), true);
                
                if (isset($payload['exp']) && $payload['exp'] >= time()) {
                    $userId = $payload['sub'] ?? null;
                    if ($userId) {
                        $freshUser = DB::table('users')
                            ->select('id', 'role', 'status', 'permissions')
                            ->where('id', $userId)
                            ->first();

                        if (!$freshUser) {
                            return response()->json(['status' => 'User no longer exists', 'error' => 'Unauthorized'], 401);
                        }

                        if (isset($freshUser->status) && $freshUser->status === 'suspended') {
                            return response()->json(['status' => 'Account is suspended', 'error' => 'Account is suspended. Please contact administrator.'], 403);
                        }

                        // Ensure changes to permissions, role, and status take effect immediately.
                        // Distinguish NULL (unconfigured -> role defaults) from explicit [] (revoked).
                        $payload['role'] = $freshUser->role ?? ($payload['role'] ?? null);
                        $payload['status'] = $freshUser->status ?? 'active';
                        if ($freshUser->permissions === null) {
                            $payload['permissions_configured'] = false;
                            $payload['permissions'] = [];
                        } else {
                            $payload['permissions_configured'] = true;
                            if (is_string($freshUser->permissions)) {
                                $decoded = json_decode($freshUser->permissions, true);
                                $payload['permissions'] = is_array($decoded) ? $decoded : [];
                            } elseif (is_array($freshUser->permissions)) {
                                $payload['permissions'] = $freshUser->permissions;
                            } else {
                                $payload['permissions'] = [];
                            }
                        }
                    }

                    $request->merge([
                        'auth_user' => $payload
                    ]);
                    return $next($request);
                }
                return response()->json(['status' => 'Token is Expired'], 401);
            }
        }

        return response()->json(['status' => 'Token is Invalid'], 401);
    }
}
