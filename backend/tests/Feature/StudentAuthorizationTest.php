<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Director\Models\Notification;
use Tests\TestCase;

class StudentAuthorizationTest extends TestCase
{
    private array $createdUserIds = [];
    private array $createdNotificationIds = [];
    private array $createdProjectStudentIds = [];
    private array $createdGithubIds = [];
    private array $tokens = [];
    private array $userIds = [];

    private const STUDENT_READ_ENDPOINTS = [
        '/api/student/projects',
        '/api/student/sprints',
        '/api/student/reports',
        '/api/student/work-logs',
        '/api/student/github',
        '/api/student/certificates',
        '/api/student/meetings',
        '/api/student/calendar-events',
        '/api/student/notifications',
        '/api/student/profile',
        '/api/student/dashboard',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

        $rolePermissions = [
            'student'     => ['view-student', 'view-projects', 'view-communication', 'view-github', 'view-certificates-read'],
            'admin'       => ['system.admin', 'admin.manage_users', 'view-student'],
            'faculty'     => ['view-faculty', 'view-projects'],
            'coordinator' => ['view-coordinator', 'view-projects'],
            'developer'   => ['view-dashboard', 'view-projects'],
            'design_head' => ['view-design', 'view-projects'],
            'director'    => ['view-dashboard', 'view-projects'],
            'finance'     => ['view-finance', 'view-projects'],
        ];

        foreach ($rolePermissions as $role => $perms) {
            [$id, $token] = $this->createUserAndLogin($role, json_encode($perms));
            $this->userIds[$role] = $id;
            $this->tokens[$role] = $token;
        }
    }

    protected function tearDown(): void
    {
        if (!empty($this->createdGithubIds)) {
            DB::table('github_repositories')->whereIn('id', $this->createdGithubIds)->delete();
        }
        if (!empty($this->createdProjectStudentIds)) {
            DB::table('project_student')->whereIn('id', $this->createdProjectStudentIds)->delete();
        }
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
        $email = "stu_auth_{$role}_" . uniqid() . '@rajagiri.edu';
        $password = 'testpass123';
        $id = DB::table('users')->insertGetId([
            'name'        => "Student Test {$role}",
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
        foreach (self::STUDENT_READ_ENDPOINTS as $endpoint) {
            $this->getJson($endpoint)->assertStatus(401);
        }
        $this->postJson('/api/student/sprints', [])->assertStatus(401);
        $this->postJson('/api/student/work-logs', [])->assertStatus(401);
    }

    public function test_student_and_admin_can_access_student_endpoints(): void
    {
        foreach (['student', 'admin'] as $role) {
            $headers = ['Authorization' => 'Bearer ' . $this->tokens[$role]];
            foreach (self::STUDENT_READ_ENDPOINTS as $endpoint) {
                $response = $this->withHeaders($headers)->getJson($endpoint);
                $this->assertEquals(200, $response->status(), "{$role} should get 200 on GET {$endpoint}");
            }
        }
    }

    public function test_non_student_roles_receive_403_on_student_endpoints(): void
    {
        foreach (['faculty', 'coordinator', 'developer', 'design_head', 'director', 'finance'] as $role) {
            $headers = ['Authorization' => 'Bearer ' . $this->tokens[$role]];

            foreach (self::STUDENT_READ_ENDPOINTS as $endpoint) {
                $this->withHeaders($headers)->getJson($endpoint)->assertStatus(403);
            }
            $this->withHeaders($headers)->postJson('/api/student/sprints', [])->assertStatus(403);
            $this->withHeaders($headers)->postJson('/api/student/work-logs', [])->assertStatus(403);
            $this->withHeaders($headers)->postJson('/api/student/tasks/1/github', [])->assertStatus(403);
        }
    }

    public function test_null_permissions_use_role_defaults_and_empty_revokes_access(): void
    {
        foreach (['student', 'admin'] as $role) {
            [, $nullToken] = $this->createUserAndLogin($role, null);
            $this->withHeaders(['Authorization' => 'Bearer ' . $nullToken])
                ->getJson('/api/student/dashboard')->assertStatus(200);
        }

        foreach (['student', 'admin'] as $role) {
            [, $emptyToken] = $this->createUserAndLogin($role, json_encode([]));
            $headers = ['Authorization' => 'Bearer ' . $emptyToken];

            $this->withHeaders($headers)->getJson('/api/student/dashboard')->assertStatus(403);
            $this->withHeaders($headers)->postJson('/api/student/sprints', [])->assertStatus(403);
        }
    }

    public function test_student_idor_and_unassigned_writes_are_blocked(): void
    {
        $studentId = $this->userIds['student'];
        $headers = ['Authorization' => 'Bearer ' . $this->tokens['student']];

        // Find a project this freshly created student is NOT assigned to
        $project = DB::table('projects')->first();
        if ($project) {
            $this->withHeaders($headers)
                ->postJson('/api/student/sprints', ['projectId' => $project->id, 'name' => 'IDOR Sprint'])
                ->assertStatus(403);

            $this->withHeaders($headers)
                ->postJson('/api/student/work-logs', ['projectId' => $project->id, 'hoursWorked' => 2, 'date' => now()->toDateString()])
                ->assertStatus(403);

            // Ensure saveWorkLog did NOT auto-insert student into project_student
            $this->assertFalse(
                DB::table('project_student')->where('project_id', $project->id)->where('student_id', $studentId)->exists()
            );

            $this->withHeaders($headers)
                ->getJson("/api/student/chats/{$project->id}")
                ->assertStatus(403);

            $this->withHeaders($headers)
                ->postJson("/api/student/chats/{$project->id}/messages", ['text' => 'IDOR msg'])
                ->assertStatus(403);
        }

        // Unassigned task GitHub update must return 403
        $otherTask = DB::table('tasks')->where('assigned_to', '!=', $studentId)->first();
        if ($otherTask) {
            $this->withHeaders($headers)
                ->postJson("/api/student/tasks/{$otherTask->id}/github", ['github_pr_url' => 'https://github.com/evil/pr/1'])
                ->assertStatus(403);
        }

        // Resolving design comment without active design membership returns 403
        $this->withHeaders($headers)
            ->patchJson('/api/student/design-comments/1/resolve')
            ->assertStatus(403);
    }

    public function test_notification_ownership_and_mark_all_read_behavior(): void
    {
        $studentId = $this->userIds['student'];
        $otherId = $this->userIds['admin'];
        $headers = ['Authorization' => 'Bearer ' . $this->tokens['student']];

        $otherNotif = Notification::create([
            'user_id' => $otherId,
            'type'    => 'info',
            'message' => 'Admin notification',
            'urgency' => 'normal',
            'is_read' => false,
        ]);
        $ownNotif = Notification::create([
            'user_id' => $studentId,
            'type'    => 'info',
            'message' => 'Student notification',
            'urgency' => 'normal',
            'is_read' => false,
        ]);
        $this->createdNotificationIds[] = $otherNotif->id;
        $this->createdNotificationIds[] = $ownNotif->id;

        // Cannot mark another user's notification read
        $this->withHeaders($headers)
            ->postJson("/api/student/notifications/{$otherNotif->id}/read")
            ->assertStatus(403);

        // markAllNotificationsRead actually marks own unread notifications as read
        $this->withHeaders($headers)
            ->postJson('/api/student/notifications/mark-all-read')
            ->assertStatus(200);

        $this->assertEquals(1, (int) DB::table('notifications')->where('id', $ownNotif->id)->value('is_read'));
        $this->assertEquals(0, (int) DB::table('notifications')->where('id', $otherNotif->id)->value('is_read'));
    }

    public function test_unassigned_student_receives_empty_sprints_and_meetings(): void
    {
        $headers = ['Authorization' => 'Bearer ' . $this->tokens['student']];

        // Freshly created student has zero project_student, module_student, and meeting_participants rows
        $sprintsResp = $this->withHeaders($headers)->getJson('/api/student/sprints')->assertStatus(200);
        $this->assertSame([], $sprintsResp->json());

        $meetingsResp = $this->withHeaders($headers)->getJson('/api/student/meetings')->assertStatus(200);
        $this->assertSame([], $meetingsResp->json());
    }

    public function test_assigned_student_still_receives_own_sprints_and_meetings(): void
    {
        $assigned = DB::table('project_student')
            ->join('users', 'users.id', '=', 'project_student.student_id')
            ->where('users.role', 'student')
            ->select('users.id', 'users.email')
            ->first();

        if (!$assigned) {
            $this->markTestSkipped('No assigned student in DB to verify sprint/meeting retrieval.');
        }

        // Verify a newly assigned student on that project receives sprints/meetings if present
        $studentId = $this->userIds['student'];
        $projectId = DB::table('project_student')->where('student_id', $assigned->id)->value('project_id');
        $this->createdProjectStudentIds[] = DB::table('project_student')->insertGetId([
            'project_id' => $projectId,
            'student_id' => $studentId,
            'role' => 'developer',
            'assigned_date' => now()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $headers = ['Authorization' => 'Bearer ' . $this->tokens['student']];
        $this->withHeaders($headers)->getJson('/api/student/sprints')->assertStatus(200);
        $this->withHeaders($headers)->getJson('/api/student/meetings')->assertStatus(200);
        $projects = $this->withHeaders($headers)->getJson('/api/student/projects')->assertStatus(200)->json();
        $this->assertNotEmpty($projects);
    }

    public function test_student_with_unrelated_explicit_permissions_is_denied(): void
    {
        [, $token] = $this->createUserAndLogin('student', json_encode(['view-projects', 'view-design']));
        $headers = ['Authorization' => 'Bearer ' . $token];

        $this->withHeaders($headers)->getJson('/api/student/dashboard')->assertStatus(403);
        $this->withHeaders($headers)->getJson('/api/student/sprints')->assertStatus(403);
        $this->withHeaders($headers)->getJson('/api/student/meetings')->assertStatus(403);
        $this->withHeaders($headers)->postJson('/api/student/sprints', [])->assertStatus(403);
    }

    public function test_student_cannot_modify_another_students_sprint_branch_or_task_status(): void
    {
        $studentId = $this->userIds['student'];
        $otherStudentId = DB::table('users')->where('role', 'student')->where('id', '!=', $studentId)->value('id')
            ?? $this->userIds['admin'];
        $headers = ['Authorization' => 'Bearer ' . $this->tokens['student']];

        // 1. Cannot update another user's sprint/module even when assigned to the same project
        $otherModule = DB::table('modules')->where('created_by', '!=', $studentId)->first();
        if ($otherModule) {
            $this->createdProjectStudentIds[] = DB::table('project_student')->insertGetId([
                'project_id' => $otherModule->project_id,
                'student_id' => $studentId,
                'role' => 'developer',
                'assigned_date' => now()->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->withHeaders($headers)->postJson('/api/student/sprints', [
                'id' => $otherModule->id,
                'projectId' => $otherModule->project_id,
                'name' => 'Hijacked Sprint',
            ])->assertStatus(403);

            // 2. Non-lead student cannot delete another student's GitHub branch on that project
            $branchId = DB::table('github_repositories')->insertGetId([
                'project_id' => $otherModule->project_id,
                'student_id' => $otherStudentId,
                'repository_name' => 'other-student-repo',
                'repository_url' => 'https://github.com/example/repo',
                'link_type' => 'branch',
                'branch_name' => 'feat/other-student-branch-' . uniqid(),
                'branch_url' => 'https://github.com/example/repo/tree/other',
                'submitted_date' => now()->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->createdGithubIds[] = $branchId;

            $this->withHeaders($headers)
                ->deleteJson("/api/student/github/branch/{$branchId}")
                ->assertStatus(403);
        }

        // 3. Cannot update another student's task status
        $otherTask = DB::table('tasks')->where('assigned_to', '!=', $studentId)->first();
        if ($otherTask) {
            $this->withHeaders($headers)
                ->postJson("/api/student/tasks/{$otherTask->id}/status", ['status' => 'completed'])
                ->assertStatus(403);
        }
    }

    public function test_repeated_get_notifications_does_not_create_records(): void
    {
        $studentId = $this->userIds['student'];
        $headers = ['Authorization' => 'Bearer ' . $this->tokens['student']];

        $beforeCount = DB::table('notifications')->where('user_id', $studentId)->count();

        $this->withHeaders($headers)->getJson('/api/student/notifications')->assertStatus(200);
        $this->withHeaders($headers)->getJson('/api/student/notifications')->assertStatus(200);

        $afterCount = DB::table('notifications')->where('user_id', $studentId)->count();
        $this->assertSame($beforeCount, $afterCount);
    }

    public function test_student_initial_notifications_are_seeded_once_on_login_and_scoped_to_student(): void
    {
        $otherEmail = 'p5b_other_' . uniqid('', true) . '@rajagiri.edu';
        $otherStudentId = DB::table('users')->insertGetId([
            'name' => 'Other Student',
            'email' => $otherEmail,
            'password' => Hash::make('Secret123!'),
            'role' => 'student',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $studentEmail = 'p5b_init_' . uniqid('', true) . '@rajagiri.edu';
        $studentId = DB::table('users')->insertGetId([
            'name' => 'Init Student',
            'email' => $studentEmail,
            'password' => Hash::make('Secret123!'),
            'role' => 'student',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $projectId = DB::table('projects')->insertGetId([
            'title' => 'Phase5B Notif Project',
            'status' => 'in_progress',
            'created_by' => $studentId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $psId = DB::table('project_student')->insertGetId([
            'project_id' => $projectId,
            'student_id' => $studentId,
            'assigned_date' => now()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $moduleId = DB::table('modules')->insertGetId([
            'project_id' => $projectId,
            'module_name' => 'Phase5B Module',
            'status' => 'in_progress',
            'created_by' => $studentId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $taskId = DB::table('tasks')->insertGetId([
            'module_id' => $moduleId,
            'title' => 'Phase5B Task',
            'assigned_to' => $studentId,
            'status' => 'in_progress',
            'created_by' => $studentId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $workLogId = DB::table('student_work_logs')->insertGetId([
            'project_student_id' => $psId,
            'task_id' => $taskId,
            'work_date' => now()->toDateString(),
            'hours_worked' => 2.0,
            'description' => 'Initial work log',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $repoId = DB::table('github_repositories')->insertGetId([
            'project_id' => $projectId,
            'repository_name' => 'phase5b-test',
            'repository_url' => 'https://github.com/example/phase5b-test',
            'branch_name' => 'main',
            'submitted_date' => now()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            // First login seeds initial notifications for $studentId only
            $login1 = $this->postJson('/api/auth/login', [
                'email' => $studentEmail,
                'password' => 'Secret123!',
            ])->assertStatus(200);
            $token = $login1->json('access_token');

            $seededCount = DB::table('notifications')->where('user_id', $studentId)->count();
            $this->assertGreaterThanOrEqual(2, $seededCount);
            $this->assertSame(0, DB::table('notifications')->where('user_id', $otherStudentId)->count());

            // Repeated login does not create duplicate notifications
            $this->postJson('/api/auth/login', [
                'email' => $studentEmail,
                'password' => 'Secret123!',
            ])->assertStatus(200);
            $this->assertSame($seededCount, DB::table('notifications')->where('user_id', $studentId)->count());

            // Repeated GET /api/student/notifications returns them without inserting more
            $headers = ['Authorization' => 'Bearer ' . $token];
            $this->withHeaders($headers)->getJson('/api/student/notifications')->assertStatus(200);
            $this->withHeaders($headers)->getJson('/api/student/notifications')->assertStatus(200);
            $this->assertSame($seededCount, DB::table('notifications')->where('user_id', $studentId)->count());
        } finally {
            DB::table('notifications')->whereIn('user_id', [$studentId, $otherStudentId])->delete();
            DB::table('github_repositories')->where('id', $repoId)->delete();
            DB::table('student_work_logs')->where('id', $workLogId)->delete();
            DB::table('tasks')->where('id', $taskId)->delete();
            DB::table('modules')->where('id', $moduleId)->delete();
            DB::table('project_student')->where('id', $psId)->delete();
            DB::table('projects')->where('id', $projectId)->delete();
            DB::table('audit_logs')->whereIn('user_id', [$studentId, $otherStudentId])->delete();
            DB::table('users')->whereIn('id', [$studentId, $otherStudentId])->delete();
        }
    }

    public function test_view_dashboard_alone_does_not_grant_student_portal_access(): void
    {
        [, $token] = $this->createUserAndLogin('student', json_encode(['view-dashboard']));

        $this->withHeaders(['Authorization' => 'Bearer ' . $token])
            ->getJson('/api/student/dashboard')
            ->assertStatus(403);
        $this->withHeaders(['Authorization' => 'Bearer ' . $token])
            ->getJson('/api/student/profile')
            ->assertStatus(403);
    }

    public function test_resolve_design_ticket_comment_enforces_active_design_membership_and_ownership(): void
    {
        [$designerId, $designerToken] = $this->createUserAndLogin('student', null);
        [$otherDesignerId, $otherToken] = $this->createUserAndLogin('student', null);

        $profileId = DB::table('design_user_profiles')->insertGetId([
            'user_id' => $designerId,
            'is_active' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ticketId = DB::table('design_tickets')->insertGetId([
            'ticket_number' => 'DSN-3F-' . random_int(1000, 9999),
            'title' => 'Phase 3F Design Ticket',
            'work_type' => 'poster',
            'requesting_division' => 'RLabZ',
            'required_by' => now()->addDays(5),
            'requester_id' => $otherDesignerId,
            'assigned_to' => $designerId,
            'status' => 'In Progress',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $commentId = DB::table('design_comments')->insertGetId([
            'ticket_id' => $ticketId,
            'user_id' => $otherDesignerId,
            'comment' => 'Check margin',
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            // Inactive design membership is denied 403
            $this->withHeaders(['Authorization' => 'Bearer ' . $designerToken])
                ->patchJson("/api/student/design-tickets/{$ticketId}/comments/{$commentId}/resolve")
                ->assertStatus(403);

            // Activate membership -> other student still denied (403), assigned designer missing comment 404, own comment 200
            DB::table('design_user_profiles')->where('id', $profileId)->update(['is_active' => true]);

            $this->withHeaders(['Authorization' => 'Bearer ' . $otherToken])
                ->patchJson("/api/student/design-tickets/{$ticketId}/comments/{$commentId}/resolve")
                ->assertStatus(403);

            $this->withHeaders(['Authorization' => 'Bearer ' . $designerToken])
                ->patchJson("/api/student/design-tickets/{$ticketId}/comments/99999999/resolve")
                ->assertStatus(404);

            $this->withHeaders(['Authorization' => 'Bearer ' . $designerToken])
                ->patchJson("/api/student/design-tickets/{$ticketId}/comments/{$commentId}/resolve")
                ->assertStatus(200)
                ->assertJsonPath('status', 'success');
        } finally {
            DB::table('design_comments')->where('id', $commentId)->delete();
            DB::table('design_tickets')->where('id', $ticketId)->delete();
            DB::table('design_user_profiles')->where('id', $profileId)->delete();
        }
    }
}
