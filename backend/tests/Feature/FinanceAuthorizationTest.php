<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FinanceAuthorizationTest extends TestCase
{
    private array $createdUserIds = [];
    private array $tokens = [];

    private const READ_ENDPOINTS = [
        '/api/finance/dashboard',
        '/api/finance/projects',
        '/api/finance/student-payments',
        '/api/finance/faculty-payments',
        '/api/finance/invoices',
        '/api/finance/transactions',
        '/api/finance/student-hourly-rate',
        '/api/finance/student-hourly-rate/history',
        '/api/finance/ssl-renewal-history',
        '/api/finance/design-budget',
        '/api/finance/design-rates',
        '/api/finance/design-payments',
        '/api/finance/design-tickets',
    ];

    private const WRITE_ENDPOINTS = [
        '/api/finance/projects',
        '/api/finance/projects/1/allocations',
        '/api/finance/client-payments',
        '/api/finance/student-payments',
        '/api/finance/faculty-payments',
        '/api/finance/hosting-charges',
        '/api/finance/maintenance-charges',
        '/api/finance/design-rates',
        '/api/finance/design-payments',
        '/api/finance/invoices',
        '/api/finance/student-hourly-rate',
        '/api/finance/hosting-charges/1/renew',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

        $rolePermissions = [
            'finance'     => ['view-finance', 'view-projects'],
            'admin'       => ['system.admin', 'view-finance', 'view-finance-readonly'],
            'director'    => ['view-dashboard', 'view-finance-readonly', 'view-projects'],
            'coordinator' => ['view-coordinator', 'view-finance-readonly', 'view-projects'],
            'developer'   => ['view-dashboard', 'view-finance-readonly', 'view-projects'],
            'faculty'     => ['view-faculty', 'view-projects'],
            'student'     => ['view-student', 'view-projects'],
            'design_head' => ['view-design', 'view-projects'],
        ];

        foreach ($rolePermissions as $role => $perms) {
            $email = "fin_auth_{$role}_" . uniqid() . '@rajagiri.edu';
            $password = 'testpass123';
            $id = DB::table('users')->insertGetId([
                'name'        => "Auth Test {$role}",
                'email'       => $email,
                'password'    => Hash::make($password),
                'role'        => $role,
                'permissions' => json_encode($perms),
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
            $this->createdUserIds[] = $id;

            $login = $this->postJson('/api/auth/login', [
                'email'    => $email,
                'password' => $password,
            ]);
            $login->assertStatus(200);
            $token = $login->json('access_token');
            $this->assertNotEmpty($token, "Expected JWT access_token for {$role}");
            $this->tokens[$role] = $token;
        }
    }

    protected function tearDown(): void
    {
        if (!empty($this->createdUserIds)) {
            DB::table('users')->whereIn('id', $this->createdUserIds)->delete();
        }
        parent::tearDown();
    }

    public function test_unauthenticated_requests_return_401(): void
    {
        foreach (self::READ_ENDPOINTS as $endpoint) {
            $this->getJson($endpoint)->assertStatus(401);
        }
        foreach (self::WRITE_ENDPOINTS as $endpoint) {
            $this->postJson($endpoint, [])->assertStatus(401);
        }
    }

    public function test_finance_and_admin_retain_full_read_and_write_access(): void
    {
        foreach (['finance', 'admin'] as $role) {
            $headers = ['Authorization' => 'Bearer ' . $this->tokens[$role]];

            foreach (self::READ_ENDPOINTS as $endpoint) {
                $response = $this->withHeaders($headers)->getJson($endpoint);
                $this->assertEquals(200, $response->status(), "{$role} should get 200 on GET {$endpoint}");
            }

            // Use empty payload so validation (422) triggers without modifying any financial records.
            foreach (self::WRITE_ENDPOINTS as $endpoint) {
                $response = $this->withHeaders($headers)->postJson($endpoint, []);
                $this->assertNotContains(
                    $response->status(),
                    [401, 403],
                    "{$role} must be authorized on POST {$endpoint}, got {$response->status()}"
                );
            }
        }
    }

    public function test_director_coordinator_and_developer_have_readonly_access(): void
    {
        foreach (['director', 'coordinator', 'developer'] as $role) {
            $headers = ['Authorization' => 'Bearer ' . $this->tokens[$role]];

            foreach (self::READ_ENDPOINTS as $endpoint) {
                $response = $this->withHeaders($headers)->getJson($endpoint);
                $this->assertEquals(200, $response->status(), "{$role} should retain read-only 200 on GET {$endpoint}");
            }

            foreach (self::WRITE_ENDPOINTS as $endpoint) {
                $response = $this->withHeaders($headers)->postJson($endpoint, []);
                $this->assertEquals(403, $response->status(), "{$role} must receive 403 on POST {$endpoint}");
            }
        }
    }

    public function test_student_faculty_and_design_head_are_denied_all_finance_routes(): void
    {
        foreach (['student', 'faculty', 'design_head'] as $role) {
            $headers = ['Authorization' => 'Bearer ' . $this->tokens[$role]];

            foreach (self::READ_ENDPOINTS as $endpoint) {
                $response = $this->withHeaders($headers)->getJson($endpoint);
                $this->assertEquals(403, $response->status(), "{$role} must receive 403 on GET {$endpoint}");
            }

            foreach (self::WRITE_ENDPOINTS as $endpoint) {
                $response = $this->withHeaders($headers)->postJson($endpoint, []);
                $this->assertEquals(403, $response->status(), "{$role} must receive 403 on POST {$endpoint}");
            }
        }
    }

    public function test_project_details_and_billing_limits_enforce_role_permissions(): void
    {
        $project = DB::table('projects')->first();
        $projectId = $project ? $project->id : 999999;

        foreach (['finance', 'admin', 'director', 'coordinator', 'developer'] as $role) {
            $headers = ['Authorization' => 'Bearer ' . $this->tokens[$role]];
            $details = $this->withHeaders($headers)->getJson("/api/finance/projects/{$projectId}");
            $this->assertNotContains($details->status(), [401, 403], "{$role} should be authorized on GET /api/finance/projects/{$projectId}");

            $limits = $this->withHeaders($headers)->getJson("/api/finance/projects/{$projectId}/billing-limits");
            $this->assertNotContains($limits->status(), [401, 403], "{$role} should be authorized on GET /api/finance/projects/{$projectId}/billing-limits");
        }

        foreach (['student', 'faculty', 'design_head'] as $role) {
            $headers = ['Authorization' => 'Bearer ' . $this->tokens[$role]];
            $this->withHeaders($headers)->getJson("/api/finance/projects/{$projectId}")->assertStatus(403);
            $this->withHeaders($headers)->getJson("/api/finance/projects/{$projectId}/billing-limits")->assertStatus(403);
        }
    }

    public function test_student_and_faculty_remain_blocked_even_if_finance_permission_is_present(): void
    {
        foreach (['student', 'faculty'] as $role) {
            $email = "fin_escalated_{$role}_" . uniqid() . '@rajagiri.edu';
            $password = 'testpass123';
            $id = DB::table('users')->insertGetId([
                'name'        => "Escalated {$role}",
                'email'       => $email,
                'password'    => Hash::make($password),
                'role'        => $role,
                'permissions' => json_encode(['view-finance', 'view-finance-readonly']),
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
            $this->createdUserIds[] = $id;

            $token = $this->postJson('/api/auth/login', ['email' => $email, 'password' => $password])
                ->assertStatus(200)
                ->json('access_token');

            $headers = ['Authorization' => 'Bearer ' . $token];
            $this->withHeaders($headers)->getJson('/api/finance/dashboard')->assertStatus(403);
            $this->withHeaders($headers)->postJson('/api/finance/invoices', [])->assertStatus(403);
        }
    }

    private function createUserAndLogin(string $role, mixed $rawPermissions): string
    {
        $email = "fin_reg_{$role}_" . uniqid() . '@rajagiri.edu';
        $password = 'testpass123';
        $id = DB::table('users')->insertGetId([
            'name'        => "Regression {$role}",
            'email'       => $email,
            'password'    => Hash::make($password),
            'role'        => $role,
            'permissions' => $rawPermissions,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
        $this->createdUserIds[] = $id;

        return $this->postJson('/api/auth/login', ['email' => $email, 'password' => $password])
            ->assertStatus(200)
            ->json('access_token');
    }

    public function test_null_permissions_use_role_defaults(): void
    {
        // finance with NULL -> read + write
        $finToken = $this->createUserAndLogin('finance', null);
        $this->withHeaders(['Authorization' => 'Bearer ' . $finToken])
            ->getJson('/api/finance/dashboard')->assertStatus(200);
        $finPost = $this->withHeaders(['Authorization' => 'Bearer ' . $finToken])
            ->postJson('/api/finance/invoices', []);
        $this->assertNotContains($finPost->status(), [401, 403]);

        // admin with NULL -> read + write
        $adminToken = $this->createUserAndLogin('admin', null);
        $this->withHeaders(['Authorization' => 'Bearer ' . $adminToken])
            ->getJson('/api/finance/dashboard')->assertStatus(200);
        $adminPost = $this->withHeaders(['Authorization' => 'Bearer ' . $adminToken])
            ->postJson('/api/finance/invoices', []);
        $this->assertNotContains($adminPost->status(), [401, 403]);

        // director with NULL -> read-only
        $dirToken = $this->createUserAndLogin('director', null);
        $this->withHeaders(['Authorization' => 'Bearer ' . $dirToken])
            ->getJson('/api/finance/dashboard')->assertStatus(200);
        $this->withHeaders(['Authorization' => 'Bearer ' . $dirToken])
            ->postJson('/api/finance/invoices', [])->assertStatus(403);
    }

    public function test_explicit_empty_permissions_revoke_all_finance_access(): void
    {
        foreach (['finance', 'director', 'coordinator', 'admin'] as $role) {
            $token = $this->createUserAndLogin($role, json_encode([]));
            $headers = ['Authorization' => 'Bearer ' . $token];

            $this->withHeaders($headers)->getJson('/api/finance/dashboard')->assertStatus(403);
            $this->withHeaders($headers)->postJson('/api/finance/invoices', [])->assertStatus(403);
        }
    }

    public function test_explicit_finance_and_readonly_permissions_are_respected(): void
    {
        // Explicit view-finance on design_head grants read + write
        $fullToken = $this->createUserAndLogin('design_head', json_encode(['view-finance']));
        $this->withHeaders(['Authorization' => 'Bearer ' . $fullToken])
            ->getJson('/api/finance/dashboard')->assertStatus(200);
        $fullPost = $this->withHeaders(['Authorization' => 'Bearer ' . $fullToken])
            ->postJson('/api/finance/invoices', []);
        $this->assertNotContains($fullPost->status(), [401, 403]);

        // Explicit view-finance-readonly on design_head grants read-only
        $roToken = $this->createUserAndLogin('design_head', json_encode(['view-finance-readonly']));
        $this->withHeaders(['Authorization' => 'Bearer ' . $roToken])
            ->getJson('/api/finance/dashboard')->assertStatus(200);
        $this->withHeaders(['Authorization' => 'Bearer ' . $roToken])
            ->postJson('/api/finance/invoices', [])->assertStatus(403);
    }

    public function test_malformed_permissions_fail_safely_without_500(): void
    {
        foreach (['"view-finance"', '123', '{"view-finance":true}', 'true'] as $malformed) {
            $token = $this->createUserAndLogin('finance', $malformed);
            $headers = ['Authorization' => 'Bearer ' . $token];

            $this->withHeaders($headers)->getJson('/api/finance/dashboard')->assertStatus(403);
            $this->withHeaders($headers)->postJson('/api/finance/invoices', [])->assertStatus(403);
        }

        // Direct middleware invocation with non-array permissions
        $middleware = new \Modules\Finance\Http\Middleware\FinanceAccessMiddleware();
        $request = \Illuminate\Http\Request::create('/api/finance/dashboard', 'GET');
        $request->merge([
            'auth_user' => [
                'sub' => 1,
                'role' => 'finance',
                'permissions_configured' => true,
                'permissions' => 'view-finance',
            ],
        ]);
        $response = $middleware->handle($request, fn () => response()->json(['ok' => true]), 'read');
        $this->assertEquals(403, $response->getStatusCode());
    }

    public function test_external_design_invoice_creation_enforces_finance_write_rbac(): void
    {
        $payload = [
            'billing_type'         => 'external_design',
            'external_client_name' => 'External Client Test',
            'invoice_number'       => 'INV-EXT-TEST-' . uniqid(),
            'invoice_date'         => date('Y-m-d'),
            'items'                => [['description' => 'Poster Design', 'rate' => 1000, 'quantity' => 1]],
        ];

        foreach (['director', 'coordinator', 'developer', 'student', 'faculty', 'design_head'] as $role) {
            $headers = ['Authorization' => 'Bearer ' . $this->tokens[$role]];
            $this->withHeaders($headers)
                ->postJson('/api/finance/invoices', $payload)
                ->assertStatus(403);
        }

        foreach (['finance', 'admin'] as $role) {
            $headers = ['Authorization' => 'Bearer ' . $this->tokens[$role]];
            // Missing design_ticket_id triggers 422 validation (proving write authorization passed)
            $response = $this->withHeaders($headers)->postJson('/api/finance/invoices', $payload);
            $this->assertNotContains(
                $response->status(),
                [401, 403],
                "{$role} must be authorized for external_design invoice creation, got {$response->status()}"
            );
            $this->assertEquals(422, $response->status());
        }
    }

    public function test_unknown_middleware_mode_fails_closed(): void
    {
        $middleware = new \Modules\Finance\Http\Middleware\FinanceAccessMiddleware();
        $request = \Illuminate\Http\Request::create('/api/finance/dashboard', 'GET');
        $request->merge([
            'auth_user' => [
                'sub' => 1,
                'role' => 'admin',
                'permissions_configured' => true,
                'permissions' => ['system.admin', 'view-finance'],
            ],
        ]);

        foreach (['', 'admin', 'delete', 'unknown'] as $mode) {
            $response = $middleware->handle($request, fn () => response()->json(['ok' => true]), $mode);
            $this->assertEquals(403, $response->getStatusCode(), "Unknown mode '{$mode}' must fail closed with 403");
        }
    }
}
