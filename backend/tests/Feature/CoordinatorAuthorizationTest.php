<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Director\Models\Notification;
use Tests\TestCase;

class CoordinatorAuthorizationTest extends TestCase
{
    private array $createdUserIds = [];
    private array $createdNotificationIds = [];
    private array $tokens = [];
    private array $userIds = [];

    private const READ_ENDPOINTS = [
        '/api/coordinator/projects',
        '/api/coordinator/students/eligible',
        '/api/coordinator/students',
        '/api/coordinator/faculty',
        '/api/coordinator/meetings',
        '/api/coordinator/reports',
        '/api/coordinator/notifications',
        '/api/coordinator/profile',
    ];

    private const WRITE_ENDPOINTS = [
        ['POST', '/api/coordinator/projects'],
        ['POST', '/api/coordinator/projects/1/start'],
        ['POST', '/api/coordinator/projects/1/close'],
        ['POST', '/api/coordinator/projects/1/students'],
        ['DELETE', '/api/coordinator/projects/1/students/1'],
        ['POST', '/api/coordinator/projects/1/requirements'],
        ['POST', '/api/coordinator/projects/1/requirement-changes'],
        ['POST', '/api/coordinator/students'],
        ['POST', '/api/coordinator/meetings'],
        ['POST', '/api/coordinator/meetings/1/status'],
        ['POST', '/api/coordinator/reports/1/review'],
        ['POST', '/api/coordinator/reports/weekly/generate'],
        ['POST', '/api/coordinator/notifications/1/read'],
        ['POST', '/api/coordinator/notifications/mark-all-read'],
        ['PUT', '/api/coordinator/profile'],
        ['POST', '/api/coordinator/change-password'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

        $rolePermissions = [
            'coordinator' => [
                'view-coordinator', 'view-finance-readonly', 'view-projects', 'view-communication',
                'view-github', 'view-certificates', 'project.create', 'project.assign_students',
                'project.view_global', 'project.client_requirements.create',
                'project.client_requirements.view', 'project.close',
            ],
            'admin'       => ['system.admin', 'admin.manage_users', 'view-coordinator'],
            'director'    => ['view-dashboard', 'view-finance-readonly', 'view-projects'],
            'developer'   => ['view-dashboard', 'view-finance-readonly', 'view-projects'],
            'finance'     => ['view-finance', 'view-projects'],
            'design_head' => ['view-design', 'view-projects', 'view-dashboard', 'view-communication'],
            'faculty'     => ['view-faculty', 'view-projects', 'view-communication'],
            'student'     => ['view-student', 'view-projects', 'view-communication'],
        ];

        foreach ($rolePermissions as $role => $perms) {
            [$id, $token] = $this->createUserAndLogin($role, json_encode($perms));
            $this->userIds[$role] = $id;
            $this->tokens[$role] = $token;
        }
    }

    protected function tearDown(): void
    {
        if (!empty($this->createdNotificationIds)) {
            DB::table('notifications')->whereIn('id', $this->createdNotificationIds)->delete();
        }
        if (!empty($this->createdUserIds)) {
            DB::table('users')->whereIn('id', $this->createdUserIds)->delete();
        }
        parent::tearDown();
    }

    private function createUserAndLogin(string $role, mixed $rawPermissions): array
    {
        $email = "coord_auth_{$role}_" . uniqid() . '@rajagiri.edu';
        $password = 'testpass123';
        $id = DB::table('users')->insertGetId([
            'name'        => "Coord Test {$role}",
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
        foreach (self::WRITE_ENDPOINTS as [$method, $endpoint]) {
            $this->json($method, $endpoint, [])->assertStatus(401);
        }
    }

    public function test_authorized_coordinator_and_admin_can_access_read_and_write_endpoints(): void
    {
        $project = DB::table('projects')->first();
        $projectId = $project ? $project->id : 999999;

        foreach (['coordinator', 'admin'] as $role) {
            $headers = ['Authorization' => 'Bearer ' . $this->tokens[$role]];

            foreach (self::READ_ENDPOINTS as $endpoint) {
                $response = $this->withHeaders($headers)->getJson($endpoint);
                $this->assertEquals(200, $response->status(), "{$role} should get 200 on GET {$endpoint}");
            }

            // Empty payloads verify authorization passes (422/404/400) without mutating records.
            foreach ([
                ['POST', '/api/coordinator/projects'],
                ['POST', "/api/coordinator/projects/{$projectId}/students"],
                ['POST', "/api/coordinator/projects/{$projectId}/requirements"],
                ['POST', "/api/coordinator/projects/{$projectId}/requirement-changes"],
                ['POST', '/api/coordinator/students'],
                ['POST', '/api/coordinator/meetings'],
                ['PUT', '/api/coordinator/profile'],
                ['POST', '/api/coordinator/change-password'],
            ] as [$method, $endpoint]) {
                $response = $this->withHeaders($headers)->json($method, $endpoint, []);
                $this->assertNotContains(
                    $response->status(),
                    [401, 403],
                    "{$role} should be authorized on {$method} {$endpoint}, got {$response->status()}"
                );
            }
        }
    }

    public function test_non_coordinator_roles_receive_403_on_all_coordinator_endpoints(): void
    {
        foreach (['student', 'faculty', 'director', 'developer', 'finance', 'design_head'] as $role) {
            $headers = ['Authorization' => 'Bearer ' . $this->tokens[$role]];

            foreach (self::READ_ENDPOINTS as $endpoint) {
                $this->withHeaders($headers)->getJson($endpoint)->assertStatus(403);
            }

            foreach (self::WRITE_ENDPOINTS as [$method, $endpoint]) {
                $response = $this->withHeaders($headers)->json($method, $endpoint, []);
                $this->assertEquals(403, $response->status(), "{$role} must receive 403 on {$method} {$endpoint}");
            }
        }
    }

    public function test_student_and_faculty_blocked_even_with_escalated_permissions(): void
    {
        foreach (['student', 'faculty'] as $role) {
            [, $token] = $this->createUserAndLogin($role, json_encode(['system.admin', 'view-coordinator', 'project.create']));
            $headers = ['Authorization' => 'Bearer ' . $token];

            $this->withHeaders($headers)->getJson('/api/coordinator/projects')->assertStatus(403);
            $this->withHeaders($headers)->postJson('/api/coordinator/projects', [])->assertStatus(403);
            $this->withHeaders($headers)->postJson('/api/coordinator/students', [])->assertStatus(403);
        }
    }

    public function test_null_permissions_use_role_defaults_and_empty_revokes_access(): void
    {
        // NULL permissions -> coordinator and admin retain access
        foreach (['coordinator', 'admin'] as $role) {
            [, $nullToken] = $this->createUserAndLogin($role, null);
            $headers = ['Authorization' => 'Bearer ' . $nullToken];

            $this->withHeaders($headers)->getJson('/api/coordinator/projects')->assertStatus(200);
            $post = $this->withHeaders($headers)->postJson('/api/coordinator/projects', []);
            $this->assertNotContains($post->status(), [401, 403]);
        }

        // Explicit [] -> denies all access
        foreach (['coordinator', 'admin'] as $role) {
            [, $emptyToken] = $this->createUserAndLogin($role, json_encode([]));
            $headers = ['Authorization' => 'Bearer ' . $emptyToken];

            foreach (self::READ_ENDPOINTS as $endpoint) {
                $this->withHeaders($headers)->getJson($endpoint)->assertStatus(403);
            }
            foreach (self::WRITE_ENDPOINTS as [$method, $endpoint]) {
                $this->withHeaders($headers)->json($method, $endpoint, [])->assertStatus(403);
            }
        }
    }

    public function test_view_only_permissions_never_authorize_write_operations(): void
    {
        $project = DB::table('projects')->first();
        $projectId = $project ? $project->id : 1;

        [, $viewOnlyToken] = $this->createUserAndLogin('coordinator', json_encode([
            'view-projects',
            'view-student',
            'view-communication',
            'project.client_requirements.view',
        ]));
        $headers = ['Authorization' => 'Bearer ' . $viewOnlyToken];

        // Read endpoints matching those view permissions succeed
        $this->withHeaders($headers)->getJson('/api/coordinator/projects')->assertStatus(200);
        $this->withHeaders($headers)->getJson('/api/coordinator/students')->assertStatus(200);
        $this->withHeaders($headers)->getJson('/api/coordinator/meetings')->assertStatus(200);
        $this->withHeaders($headers)->getJson("/api/coordinator/projects/{$projectId}/requirements")->assertStatus(200);

        // Every write endpoint is denied (403)
        foreach (self::WRITE_ENDPOINTS as [$method, $endpoint]) {
            $response = $this->withHeaders($headers)->json($method, $endpoint, []);
            $this->assertEquals(403, $response->status(), "View-only coordinator must get 403 on {$method} {$endpoint}");
        }
    }

    public function test_partial_coordinator_cannot_perform_ungranted_privileged_writes(): void
    {
        // Coordinator with only project.create cannot close projects, assign/remove students, or add requirements
        [, $partialToken] = $this->createUserAndLogin('coordinator', json_encode(['project.create', 'view-projects']));
        $headers = ['Authorization' => 'Bearer ' . $partialToken];

        $this->withHeaders($headers)->getJson('/api/coordinator/projects')->assertStatus(200);
        $createResp = $this->withHeaders($headers)->postJson('/api/coordinator/projects', []);
        $this->assertNotContains($createResp->status(), [401, 403]);

        $this->withHeaders($headers)->postJson('/api/coordinator/projects/1/close', [])->assertStatus(403);
        $this->withHeaders($headers)->postJson('/api/coordinator/projects/1/students', [])->assertStatus(403);
        $this->withHeaders($headers)->deleteJson('/api/coordinator/projects/1/students/1')->assertStatus(403);
        $this->withHeaders($headers)->postJson('/api/coordinator/projects/1/requirements', [])->assertStatus(403);
        $this->withHeaders($headers)->postJson('/api/coordinator/students', [])->assertStatus(403);
    }

    public function test_identity_derived_from_jwt_and_idor_prevented(): void
    {
        $coordId = $this->userIds['coordinator'];
        $otherId = $this->userIds['student'];
        $headers = ['Authorization' => 'Bearer ' . $this->tokens['coordinator']];

        // Spoofed user_id in query/body must not return another user's profile
        $profileResp = $this->withHeaders($headers)
            ->getJson("/api/coordinator/profile?user_id={$otherId}")
            ->assertStatus(200);
        $this->assertEquals($coordId, (int) $profileResp->json('id'));

        // IDOR check: coordinator cannot mark another user's notification as read
        $notif = Notification::create([
            'user_id' => $otherId,
            'type'    => 'info',
            'message' => 'Other user notification',
            'urgency' => 'normal',
            'is_read' => false,
        ]);
        $this->createdNotificationIds[] = $notif->id;

        $this->withHeaders($headers)
            ->postJson("/api/coordinator/notifications/{$notif->id}/read", ['user_id' => $otherId])
            ->assertStatus(403);
    }

    public function test_coordinator_retains_legitimate_finance_readonly_access(): void
    {
        $this->withHeaders(['Authorization' => 'Bearer ' . $this->tokens['coordinator']])
            ->getJson('/api/finance/dashboard')
            ->assertStatus(200);
    }
}
