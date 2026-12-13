<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DeveloperAuthorizationTest extends TestCase
{
    private array $createdUserIds = [];
    private array $tokens = [];
    private array $userIds = [];

    private const READ_ENDPOINTS = [
        '/api/developer/overview',
        '/api/developer/projects',
        '/api/developer/proposals',
        '/api/developer/finance',
        '/api/developer/audit-logs',
        '/api/developer/faculties',
        '/api/developer/client-requirements',
        '/api/developer/students',
    ];

    private const WRITE_ENDPOINTS = [
        '/api/developer/proposals/999999/status',
        '/api/developer/projects/999999/start',
        '/api/developer/projects/999999/assign-faculty',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

        $rolePermissions = [
            'developer' => [
                'view-dashboard', 'view-finance-readonly', 'view-projects', 'view-github',
                'view-audit-notifications', 'project.assign_faculty', 'project.view_global',
                'project.client_requirements.view', 'project.create',
            ],
            'admin'       => ['system.admin', 'admin.manage_users', 'view-dashboard'],
            'director'    => ['view-dashboard', 'view-finance-readonly', 'view-projects'],
            'coordinator' => ['view-coordinator', 'view-finance-readonly', 'view-projects'],
            'finance'     => ['view-finance', 'view-projects'],
            'design_head' => ['view-design', 'view-projects', 'view-dashboard'],
            'faculty'     => ['view-faculty', 'view-projects'],
            'student'     => ['view-student', 'view-projects'],
        ];

        foreach ($rolePermissions as $role => $perms) {
            [$id, $token] = $this->createUserAndLogin($role, json_encode($perms));
            $this->userIds[$role] = $id;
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

    private function createUserAndLogin(string $role, mixed $rawPermissions): array
    {
        $email = "dev_auth_{$role}_" . uniqid() . '@rajagiri.edu';
        $password = 'testpass123';
        $id = DB::table('users')->insertGetId([
            'name'        => "Dev Test {$role}",
            'email'       => $email,
            'password'    => Hash::make($password),
            'role'        => $role,
            'permissions' => $rawPermissions,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
        $this->createdUserIds[] = $id;

        $token = $this->postJson('/api/auth/login', ['email' => $email, 'password' => $password])
            ->assertStatus(200)
            ->json('access_token');

        return [$id, $token];
    }

    public function test_unauthenticated_requests_return_401(): void
    {
        foreach (self::READ_ENDPOINTS as $endpoint) {
            $this->getJson($endpoint)->assertStatus(401);
        }
        $this->getJson('/api/developer/students/1')->assertStatus(401);
        foreach (self::WRITE_ENDPOINTS as $endpoint) {
            $this->postJson($endpoint, [])->assertStatus(401);
        }
    }

    public function test_developer_and_admin_can_access_developer_endpoints(): void
    {
        $studentId = $this->userIds['student'];

        foreach (['developer', 'admin'] as $role) {
            $headers = ['Authorization' => 'Bearer ' . $this->tokens[$role]];

            foreach (self::READ_ENDPOINTS as $endpoint) {
                $response = $this->withHeaders($headers)->getJson($endpoint);
                if ($endpoint === '/api/developer/client-requirements') {
                    $this->assertNotContains($response->status(), [401, 403], "{$role} should be authorized on GET {$endpoint}");
                } else {
                    $this->assertEquals(200, $response->status(), "{$role} should get 200 on GET {$endpoint}");
                }
            }

            $detail = $this->withHeaders($headers)->getJson("/api/developer/students/{$studentId}");
            $this->assertNotContains($detail->status(), [401, 403], "{$role} should be authorized on GET /api/developer/students/{$studentId}");

            foreach (self::WRITE_ENDPOINTS as $endpoint) {
                $response = $this->withHeaders($headers)->postJson($endpoint, []);
                $this->assertNotContains($response->status(), [401, 403], "{$role} should be authorized on POST {$endpoint}");
            }
        }
    }

    public function test_non_developer_roles_receive_403_on_all_developer_endpoints(): void
    {
        $studentId = $this->userIds['student'];

        foreach (['design_head', 'director', 'coordinator', 'finance', 'faculty', 'student'] as $role) {
            $headers = ['Authorization' => 'Bearer ' . $this->tokens[$role]];

            foreach (self::READ_ENDPOINTS as $endpoint) {
                $this->withHeaders($headers)->getJson($endpoint)->assertStatus(403);
            }
            $this->withHeaders($headers)->getJson("/api/developer/students/{$studentId}")->assertStatus(403);

            foreach (self::WRITE_ENDPOINTS as $endpoint) {
                $this->withHeaders($headers)->postJson($endpoint, [])->assertStatus(403);
            }
        }
    }

    public function test_null_permissions_use_role_defaults_and_empty_revokes_access(): void
    {
        foreach (['developer', 'admin'] as $role) {
            [, $nullToken] = $this->createUserAndLogin($role, null);
            $headers = ['Authorization' => 'Bearer ' . $nullToken];

            $this->withHeaders($headers)->getJson('/api/developer/overview')->assertStatus(200);
            $write = $this->withHeaders($headers)->postJson('/api/developer/projects/999999/start', []);
            $this->assertNotContains($write->status(), [401, 403]);
        }

        foreach (['developer', 'admin'] as $role) {
            [, $emptyToken] = $this->createUserAndLogin($role, json_encode([]));
            $headers = ['Authorization' => 'Bearer ' . $emptyToken];

            foreach (self::READ_ENDPOINTS as $endpoint) {
                $this->withHeaders($headers)->getJson($endpoint)->assertStatus(403);
            }
            foreach (self::WRITE_ENDPOINTS as $endpoint) {
                $this->withHeaders($headers)->postJson($endpoint, [])->assertStatus(403);
            }
        }
    }

    public function test_read_only_permissions_cannot_authorize_developer_writes(): void
    {
        [, $readOnlyDev] = $this->createUserAndLogin('developer', json_encode([
            'view-dashboard',
            'view-projects',
            'view-finance-readonly',
            'project.view_global',
            'project.client_requirements.view',
        ]));
        $headers = ['Authorization' => 'Bearer ' . $readOnlyDev];

        // view-dashboard allows GET dashboard & read endpoints
        $this->withHeaders($headers)->getJson('/api/developer/overview')->assertStatus(200);
        $this->withHeaders($headers)->getJson('/api/developer/projects')->assertStatus(200);
        $this->withHeaders($headers)->getJson('/api/developer/finance')->assertStatus(200);
        $clientReq = $this->withHeaders($headers)->getJson('/api/developer/client-requirements');
        $this->assertNotContains($clientReq->status(), [401, 403]);

        // view-dashboard alone must NEVER authorize Developer or Project write operations
        foreach (self::WRITE_ENDPOINTS as $endpoint) {
            $this->withHeaders($headers)->postJson($endpoint, [])->assertStatus(403);
        }
        $this->withHeaders($headers)->postJson('/api/projects/999999/proposal-status', [])->assertStatus(403);
        $this->withHeaders($headers)->postJson('/api/projects/999999/start', [])->assertStatus(403);
        $this->withHeaders($headers)->postJson('/api/projects', [])->assertStatus(403);
    }

    public function test_granular_project_create_and_assign_faculty_permissions(): void
    {
        // Developer with project.create only: proposal/project lifecycle writes allowed, assign-faculty denied
        [, $createToken] = $this->createUserAndLogin('developer', json_encode(['project.create']));
        $createHeaders = ['Authorization' => 'Bearer ' . $createToken];

        $this->assertNotContains(
            $this->withHeaders($createHeaders)->postJson('/api/developer/proposals/999999/status', [])->status(),
            [401, 403]
        );
        $this->assertNotContains(
            $this->withHeaders($createHeaders)->postJson('/api/developer/projects/999999/start', [])->status(),
            [401, 403]
        );
        $this->assertNotContains(
            $this->withHeaders($createHeaders)->postJson('/api/projects/999999/proposal-status', [])->status(),
            [401, 403]
        );
        $this->assertNotContains(
            $this->withHeaders($createHeaders)->postJson('/api/projects/999999/start', [])->status(),
            [401, 403]
        );
        $this->withHeaders($createHeaders)->postJson('/api/developer/projects/999999/assign-faculty', [])->assertStatus(403);

        // Developer with project.assign_faculty only: faculty assignment allowed, proposal/start denied
        [, $assignToken] = $this->createUserAndLogin('developer', json_encode(['project.assign_faculty']));
        $assignHeaders = ['Authorization' => 'Bearer ' . $assignToken];

        $this->assertNotContains(
            $this->withHeaders($assignHeaders)->postJson('/api/developer/projects/999999/assign-faculty', [])->status(),
            [401, 403]
        );
        $this->withHeaders($assignHeaders)->postJson('/api/developer/proposals/999999/status', [])->assertStatus(403);
        $this->withHeaders($assignHeaders)->postJson('/api/developer/projects/999999/start', [])->assertStatus(403);
    }

    public function test_developer_retains_legitimate_finance_readonly_access(): void
    {
        $this->withHeaders(['Authorization' => 'Bearer ' . $this->tokens['developer']])
            ->getJson('/api/finance/dashboard')
            ->assertStatus(200);
    }
}
