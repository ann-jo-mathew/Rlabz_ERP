<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Director\Models\Notification;
use Tests\TestCase;

class DirectorAuthorizationTest extends TestCase
{
    private array $createdUserIds = [];
    private array $createdNotificationIds = [];
    private array $tokens = [];
    private array $userIds = [];

    private const DIRECTOR_ENDPOINTS = [
        '/api/director/overview',
        '/api/director/projects',
        '/api/director/proposals',
        '/api/director/finance',
        '/api/director/audit-logs',
        '/api/director/faculties',
        '/api/director/client-requirements',
        '/api/director/students',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

        $rolePermissions = [
            'director' => [
                'view-dashboard', 'view-finance-readonly', 'view-projects', 'view-github',
                'view-audit-notifications', 'project.assign_faculty', 'project.view_global',
                'project.client_requirements.view', 'project.history.view', 'project.team.view',
            ],
            'admin'       => ['system.admin', 'admin.manage_users', 'view-dashboard', 'view-finance-readonly'],
            'finance'     => ['view-finance', 'view-projects'],
            'coordinator' => ['view-coordinator', 'view-finance-readonly', 'view-projects'],
            'developer'   => ['view-dashboard', 'view-finance-readonly', 'view-projects', 'view-audit-notifications'],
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
        $email = "dir_auth_{$role}_" . uniqid() . '@rajagiri.edu';
        $password = 'testpass123';
        $id = DB::table('users')->insertGetId([
            'name'        => "Director Test {$role}",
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
        foreach (self::DIRECTOR_ENDPOINTS as $endpoint) {
            $this->getJson($endpoint)->assertStatus(401);
        }
        $this->getJson('/api/director/students/1')->assertStatus(401);
        $this->getJson('/api/notifications')->assertStatus(401);
    }

    public function test_director_and_admin_can_access_director_endpoints(): void
    {
        $studentId = $this->userIds['student'];

        foreach (['director', 'admin'] as $role) {
            $headers = ['Authorization' => 'Bearer ' . $this->tokens[$role]];

            foreach (self::DIRECTOR_ENDPOINTS as $endpoint) {
                $response = $this->withHeaders($headers)->getJson($endpoint);
                $this->assertEquals(200, $response->status(), "{$role} should get 200 on GET {$endpoint}");
            }

            $detail = $this->withHeaders($headers)->getJson("/api/director/students/{$studentId}");
            $this->assertNotContains($detail->status(), [401, 403], "{$role} should be authorized on GET /api/director/students/{$studentId}, got {$detail->status()}");
        }
    }

    public function test_non_director_roles_receive_403_on_all_director_endpoints(): void
    {
        $studentId = $this->userIds['student'];

        foreach (['finance', 'coordinator', 'developer', 'design_head', 'faculty', 'student'] as $role) {
            $headers = ['Authorization' => 'Bearer ' . $this->tokens[$role]];

            foreach (self::DIRECTOR_ENDPOINTS as $endpoint) {
                $response = $this->withHeaders($headers)->getJson($endpoint);
                $this->assertEquals(403, $response->status(), "{$role} must receive 403 on GET {$endpoint}");
            }

            $this->withHeaders($headers)->getJson("/api/director/students/{$studentId}")->assertStatus(403);
        }
    }

    public function test_student_and_faculty_blocked_even_with_escalated_permissions(): void
    {
        foreach (['student', 'faculty'] as $role) {
            [, $token] = $this->createUserAndLogin($role, json_encode(['system.admin', 'view-dashboard', 'view-finance-readonly']));
            $headers = ['Authorization' => 'Bearer ' . $token];

            $this->withHeaders($headers)->getJson('/api/director/overview')->assertStatus(403);
            $this->withHeaders($headers)->getJson('/api/director/finance')->assertStatus(403);
            $this->withHeaders($headers)->getJson('/api/director/students')->assertStatus(403);
        }
    }

    public function test_null_permissions_use_role_defaults_and_empty_revokes_access(): void
    {
        // NULL permissions -> role defaults allow director and admin
        foreach (['director', 'admin'] as $role) {
            [, $nullToken] = $this->createUserAndLogin($role, null);
            $this->withHeaders(['Authorization' => 'Bearer ' . $nullToken])
                ->getJson('/api/director/overview')->assertStatus(200);
            $this->withHeaders(['Authorization' => 'Bearer ' . $nullToken])
                ->getJson('/api/director/finance')->assertStatus(200);
        }

        // Explicit [] -> revokes all Director access
        foreach (['director', 'admin'] as $role) {
            [, $emptyToken] = $this->createUserAndLogin($role, json_encode([]));
            $headers = ['Authorization' => 'Bearer ' . $emptyToken];

            foreach (self::DIRECTOR_ENDPOINTS as $endpoint) {
                $this->withHeaders($headers)->getJson($endpoint)->assertStatus(403);
            }
        }
    }

    public function test_missing_granular_permission_blocks_specific_director_endpoint(): void
    {
        // Director with only view-dashboard cannot access finance or client-requirements
        [, $partialToken] = $this->createUserAndLogin('director', json_encode(['view-dashboard']));
        $headers = ['Authorization' => 'Bearer ' . $partialToken];

        $this->withHeaders($headers)->getJson('/api/director/overview')->assertStatus(200);
        $this->withHeaders($headers)->getJson('/api/director/finance')->assertStatus(403);
        $this->withHeaders($headers)->getJson('/api/director/client-requirements')->assertStatus(403);
    }

    public function test_director_write_operations_are_blocked(): void
    {
        $controller = new \Modules\Director\Controllers\DirectorController();
        $req = \Illuminate\Http\Request::create('/api/director/proposals/1/status', 'POST');

        $this->assertEquals(403, $controller->updateProposalStatus($req, 1)->getStatusCode());
        $this->assertEquals(403, $controller->startProject($req, 1)->getStatusCode());
        $this->assertEquals(403, $controller->assignFaculty($req, 1)->getStatusCode());
    }

    public function test_notifications_and_finance_readonly_cross_module_access_preserved(): void
    {
        // Generic notifications remain accessible to all authenticated users, scoped by JWT sub
        foreach (['director', 'admin', 'finance', 'coordinator', 'developer', 'design_head', 'faculty', 'student'] as $role) {
            $this->withHeaders(['Authorization' => 'Bearer ' . $this->tokens[$role]])
                ->getJson('/api/notifications')
                ->assertStatus(200);
        }

        // Ownership enforced on markRead (spoofed user_id in body ignored)
        $notif = Notification::create([
            'user_id' => $this->userIds['student'],
            'type'    => 'info',
            'message' => 'Test notification',
            'urgency' => 'normal',
            'is_read' => false,
        ]);
        $this->createdNotificationIds[] = $notif->id;

        // Director cannot mark student's notification read even if passing user_id
        $this->withHeaders(['Authorization' => 'Bearer ' . $this->tokens['director']])
            ->postJson("/api/notifications/{$notif->id}/read", ['user_id' => $this->userIds['student']])
            ->assertStatus(403);

        // Student can mark their own notification read
        $this->withHeaders(['Authorization' => 'Bearer ' . $this->tokens['student']])
            ->postJson("/api/notifications/{$notif->id}/read")
            ->assertStatus(200);

        // Finance read-only access remains intact for director, coordinator, developer
        foreach (['director', 'coordinator', 'developer'] as $role) {
            $this->withHeaders(['Authorization' => 'Bearer ' . $this->tokens[$role]])
                ->getJson('/api/finance/dashboard')
                ->assertStatus(200);
        }
    }
}
