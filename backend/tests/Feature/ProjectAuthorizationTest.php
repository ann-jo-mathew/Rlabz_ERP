<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProjectAuthorizationTest extends TestCase
{
    private array $createdUserIds = [];
    private array $createdProjectIds = [];
    private array $createdProjectFacultyIds = [];
    private array $createdProjectStudentIds = [];
    private array $createdModuleIds = [];
    private array $createdTaskIds = [];
    private array $createdRequirementIds = [];
    private array $createdGithubIds = [];
    private array $tokens = [];
    private array $userIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

        $rolePermissions = [
            'admin'       => ['system.admin', 'admin.manage_users', 'view-projects', 'project.view_global'],
            'director'    => ['view-dashboard', 'view-projects', 'project.view_global', 'project.client_requirements.view'],
            'developer'   => ['view-dashboard', 'view-projects', 'project.view_global', 'project.create', 'project.close', 'project.assign_faculty', 'project.assign_students', 'project.client_requirements.view', 'project.client_requirements.create'],
            'coordinator' => ['view-coordinator', 'view-projects', 'project.view_global', 'project.create', 'project.close', 'project.assign_students', 'project.client_requirements.view', 'project.client_requirements.create'],
            'faculty'     => ['view-faculty', 'view-projects', 'view-github', 'project.view_assigned', 'project.module.create', 'project.task.create', 'project.task.update', 'project.client_requirements.view', 'project.client_requirements.create'],
            'student'     => ['view-student', 'view-projects', 'project.view_assigned', 'project.task.update', 'project.client_requirements.view'],
            'design_head' => ['view-design', 'view-projects'],
        ];

        foreach ($rolePermissions as $role => $perms) {
            [$id, $token] = $this->createUserAndLogin($role, json_encode($perms));
            $this->userIds[$role] = $id;
            $this->tokens[$role] = $token;
        }
    }

    protected function tearDown(): void
    {
        if (!empty($this->createdRequirementIds)) {
            DB::table('requirement_changes')->whereIn('client_requirement_id', $this->createdRequirementIds)->delete();
            DB::table('client_requirements')->whereIn('id', $this->createdRequirementIds)->delete();
        }
        if (!empty($this->createdTaskIds)) {
            DB::table('tasks')->whereIn('id', $this->createdTaskIds)->delete();
        }
        if (!empty($this->createdModuleIds)) {
            DB::table('modules')->whereIn('id', $this->createdModuleIds)->delete();
        }
        if (!empty($this->createdGithubIds)) {
            DB::table('github_repositories')->whereIn('id', $this->createdGithubIds)->delete();
        }
        if (!empty($this->createdProjectStudentIds)) {
            DB::table('project_student')->whereIn('id', $this->createdProjectStudentIds)->delete();
        }
        if (!empty($this->createdProjectFacultyIds)) {
            DB::table('project_faculty')->whereIn('id', $this->createdProjectFacultyIds)->delete();
        }
        if (!empty($this->createdProjectIds)) {
            DB::table('project_closures')->whereIn('project_id', $this->createdProjectIds)->delete();
            DB::table('projects')->whereIn('id', $this->createdProjectIds)->delete();
        }
        if (!empty($this->createdUserIds)) {
            DB::table('notifications')->whereIn('user_id', $this->createdUserIds)->delete();
            DB::table('audit_logs')->whereIn('user_id', $this->createdUserIds)->delete();
            DB::table('users')->whereIn('id', $this->createdUserIds)->delete();
        }
        parent::tearDown();
    }

    private function createUserAndLogin(string $role, mixed $rawPermissions): array
    {
        $email = "proj_auth_{$role}_" . uniqid() . '@rajagiri.edu';
        $password = 'testpass123';
        $id = DB::table('users')->insertGetId([
            'name'        => "Proj Test {$role}",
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
        $this->getJson('/api/projects')->assertStatus(401);
        $this->postJson('/api/projects', [])->assertStatus(401);
        $this->getJson('/api/projects/1')->assertStatus(401);
        $this->postJson('/api/projects/1/faculty', [])->assertStatus(401);
        $this->postJson('/api/projects/1/students', [])->assertStatus(401);
        $this->postJson('/api/projects/1/modules', [])->assertStatus(401);
        $this->patchJson('/api/projects/tasks/1/status', [])->assertStatus(401);
    }

    public function test_unassigned_student_and_faculty_cannot_access_other_projects_or_requirements(): void
    {
        $project = DB::table('projects')->first();
        if (!$project) {
            $this->markTestSkipped('No project in database.');
        }

        foreach (['student', 'faculty'] as $role) {
            $headers = ['Authorization' => 'Bearer ' . $this->tokens[$role]];

            $this->withHeaders($headers)->getJson("/api/projects/{$project->id}")->assertStatus(403);
            $this->withHeaders($headers)->getJson("/api/projects/{$project->id}/github")->assertStatus(403);
            $this->withHeaders($headers)->getJson("/api/projects/{$project->id}/work-logs")->assertStatus(403);
            $this->withHeaders($headers)->getJson("/api/projects/{$project->id}/requirement-changes")->assertStatus(403);
            $this->withHeaders($headers)->getJson("/api/projects/{$project->id}/requirements")->assertStatus(403);
        }
    }

    public function test_unassigned_faculty_and_student_cannot_modify_modules_or_tasks(): void
    {
        $module = DB::table('modules')->first();
        $task = DB::table('tasks')->first();

        $studentHeaders = ['Authorization' => 'Bearer ' . $this->tokens['student']];
        $facultyHeaders = ['Authorization' => 'Bearer ' . $this->tokens['faculty']];

        if ($module) {
            $this->withHeaders($facultyHeaders)
                ->postJson("/api/projects/{$module->project_id}/modules", ['name' => 'Unauthorized Module'])
                ->assertStatus(403);

            $this->withHeaders($facultyHeaders)
                ->postJson("/api/projects/modules/{$module->id}/tasks", ['title' => 'Unauthorized Task'])
                ->assertStatus(403);

            $this->withHeaders($facultyHeaders)
                ->patchJson("/api/projects/modules/{$module->id}/status", ['status' => 'in_progress'])
                ->assertStatus(403);

            $this->withHeaders($studentHeaders)
                ->postJson("/api/projects/{$module->project_id}/modules", ['name' => 'Student Module'])
                ->assertStatus(403);
        }

        if ($task) {
            $this->withHeaders($studentHeaders)
                ->patchJson("/api/projects/tasks/{$task->id}/status", ['status' => 'In Progress'])
                ->assertStatus(403);

            $this->withHeaders($facultyHeaders)
                ->patchJson("/api/projects/tasks/{$task->id}/status", ['status' => 'In Progress'])
                ->assertStatus(403);
        }
    }

    public function test_unauthorized_roles_cannot_create_start_close_or_assign(): void
    {
        $project = DB::table('projects')->first();
        $projectId = $project ? $project->id : 999999;

        foreach (['director', 'student', 'faculty', 'design_head'] as $role) {
            $headers = ['Authorization' => 'Bearer ' . $this->tokens[$role]];

            $this->withHeaders($headers)->postJson('/api/projects', [])->assertStatus(403);
            $this->withHeaders($headers)->postJson("/api/projects/{$projectId}/proposal-status", [])->assertStatus(403);
            $this->withHeaders($headers)->postJson("/api/projects/{$projectId}/start", [])->assertStatus(403);
            $this->withHeaders($headers)->postJson("/api/projects/{$projectId}/close", [])->assertStatus(403);
            $this->withHeaders($headers)->postJson("/api/projects/{$projectId}/faculty", [])->assertStatus(403);
            $this->withHeaders($headers)->postJson("/api/projects/{$projectId}/students", [])->assertStatus(403);
            $this->withHeaders($headers)->deleteJson("/api/projects/{$projectId}/students/1")->assertStatus(403);
            $this->withHeaders($headers)->getJson('/api/projects/students/eligible')->assertStatus(403);
            $this->withHeaders($headers)->getJson('/api/projects/students/1/current-projects')->assertStatus(403);
        }
    }

    public function test_assign_faculty_rejects_ineligible_user_and_authorizes_developer(): void
    {
        $project = DB::table('projects')->first();
        if (!$project) {
            $this->markTestSkipped('No project in database.');
        }

        $devHeaders = ['Authorization' => 'Bearer ' . $this->tokens['developer']];

        // Student user cannot be assigned as project faculty (422)
        $this->withHeaders($devHeaders)
            ->postJson("/api/projects/{$project->id}/faculty", ['faculty_id' => $this->userIds['student']])
            ->assertStatus(422);

        // Nonexistent user rejected (422)
        $this->withHeaders($devHeaders)
            ->postJson("/api/projects/{$project->id}/faculty", ['faculty_id' => 999999999])
            ->assertStatus(422);
    }

    public function test_null_permissions_use_role_defaults_and_empty_revokes_access(): void
    {
        $project = DB::table('projects')->first();
        $projectId = $project ? $project->id : 999999;

        // NULL permissions -> developer retains access
        [, $nullDevToken] = $this->createUserAndLogin('developer', null);
        $this->withHeaders(['Authorization' => 'Bearer ' . $nullDevToken])
            ->getJson('/api/projects')->assertStatus(200);
        $this->assertNotContains(
            $this->withHeaders(['Authorization' => 'Bearer ' . $nullDevToken])
                ->postJson('/api/projects', [])->status(),
            [401, 403]
        );

        // Explicit [] -> denies writes and global reads
        foreach (['developer', 'coordinator', 'admin'] as $role) {
            [, $emptyToken] = $this->createUserAndLogin($role, json_encode([]));
            $headers = ['Authorization' => 'Bearer ' . $emptyToken];

            $this->withHeaders($headers)->postJson('/api/projects', [])->assertStatus(403);
            $this->withHeaders($headers)->postJson("/api/projects/{$projectId}/faculty", [])->assertStatus(403);
            $this->withHeaders($headers)->postJson("/api/projects/{$projectId}/students", [])->assertStatus(403);
            $this->withHeaders($headers)->getJson("/api/projects/{$projectId}")->assertStatus(403);
            $this->withHeaders($headers)->getJson('/api/projects/faculties')->assertStatus(403);
        }
    }

    public function test_legitimate_global_read_and_admin_override_work(): void
    {
        $project = DB::table('projects')->first();

        foreach (['admin', 'director', 'developer', 'coordinator'] as $role) {
            $headers = ['Authorization' => 'Bearer ' . $this->tokens[$role]];
            $this->withHeaders($headers)->getJson('/api/projects')->assertStatus(200);
            if ($project) {
                $this->withHeaders($headers)->getJson("/api/projects/{$project->id}")->assertStatus(200);
            }
        }
    }

    public function test_unassigned_faculty_cannot_create_or_update_client_requirements_and_assigned_faculty_can(): void
    {
        $projectId = DB::table('projects')->insertGetId([
            'title' => 'REQ_AUTH_TEST_' . uniqid(),
            'priority' => 'normal',
            'status' => 'in_progress',
            'created_by' => $this->userIds['coordinator'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdProjectIds[] = $projectId;

        $existingTaskId = DB::table('tasks')->value('id') ?? 1;
        $reqId = DB::table('client_requirements')->insertGetId([
            'project_id' => $projectId,
            'task_id' => $existingTaskId,
            'description' => 'Initial req',
            'uploaded_by' => $this->userIds['coordinator'],
            'uploaded_on' => now(),
        ]);
        $this->createdRequirementIds[] = $reqId;

        $facultyHeaders = ['Authorization' => 'Bearer ' . $this->tokens['faculty']];

        // Unassigned faculty with project.client_requirements.create cannot POST or PUT
        $this->withHeaders($facultyHeaders)
            ->postJson("/api/projects/{$projectId}/requirements", ['description' => 'Unauthorized req'])
            ->assertStatus(403);

        $this->withHeaders($facultyHeaders)
            ->putJson("/api/projects/requirements/{$reqId}", ['description' => 'Hijacked req'])
            ->assertStatus(403);

        // Nonexistent requirement returns 404
        $this->withHeaders($facultyHeaders)
            ->putJson('/api/projects/requirements/999999999', ['description' => 'Missing'])
            ->assertStatus(404);

        // Assign faculty to this project -> can now POST requirement
        $this->createdProjectFacultyIds[] = DB::table('project_faculty')->insertGetId([
            'project_id' => $projectId,
            'faculty_id' => $this->userIds['faculty'],
            'assigned_date' => now()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $modId = DB::table('modules')->insertGetId([
            'project_id' => $projectId,
            'module_name' => 'Req Test Module',
            'status' => 'not_started',
            'created_by' => $this->userIds['coordinator'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdModuleIds[] = $modId;

        $projTaskId = DB::table('tasks')->insertGetId([
            'module_id' => $modId,
            'title' => 'Req Test Task',
            'status' => 'todo',
            'created_by' => $this->userIds['coordinator'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdTaskIds[] = $projTaskId;

        $createResp = $this->withHeaders($facultyHeaders)
            ->postJson("/api/projects/{$projectId}/requirements", [
                'task_id' => $projTaskId,
                'description' => 'Assigned faculty req',
            ])
            ->assertStatus(201);
        $newReqId = $createResp->json('data.id');
        if ($newReqId) {
            $this->createdRequirementIds[] = $newReqId;
        }

        // Assigned faculty cannot reassign requirement to another project via request project_id
        $this->withHeaders($facultyHeaders)
            ->putJson("/api/projects/requirements/{$reqId}", ['project_id' => 999999, 'description' => 'Cross-project'])
            ->assertStatus(403);

        // Assigned faculty passes authorization on PUT (not 401/403)
        $updateResp = $this->withHeaders($facultyHeaders)
            ->putJson("/api/projects/requirements/{$reqId}", ['description' => 'Updated by assigned faculty']);
        $this->assertNotContains($updateResp->status(), [401, 403]);
    }

    public function test_developer_with_only_view_projects_cannot_perform_project_writes(): void
    {
        $project = DB::table('projects')->first();
        $projectId = $project ? $project->id : 999999;

        [, $roDevToken] = $this->createUserAndLogin('developer', json_encode(['view-projects', 'project.view_global']));
        $headers = ['Authorization' => 'Bearer ' . $roDevToken];

        $this->withHeaders($headers)->getJson('/api/projects')->assertStatus(200);
        $this->withHeaders($headers)->postJson('/api/projects', [])->assertStatus(403);
        $this->withHeaders($headers)->postJson("/api/projects/{$projectId}/proposal-status", [])->assertStatus(403);
        $this->withHeaders($headers)->postJson("/api/projects/{$projectId}/start", [])->assertStatus(403);
        $this->withHeaders($headers)->postJson("/api/projects/{$projectId}/close", [])->assertStatus(403);
        $this->withHeaders($headers)->postJson("/api/projects/{$projectId}/faculty", [])->assertStatus(403);
        $this->withHeaders($headers)->postJson("/api/projects/{$projectId}/students", [])->assertStatus(403);
    }

    public function test_student_and_faculty_with_explicit_empty_permissions_cannot_read_projects(): void
    {
        $project = DB::table('projects')->first();
        if (!$project) {
            $this->markTestSkipped('No project in database.');
        }

        foreach (['student', 'faculty'] as $role) {
            [, $emptyToken] = $this->createUserAndLogin($role, json_encode([]));
            $headers = ['Authorization' => 'Bearer ' . $emptyToken];

            $this->withHeaders($headers)->getJson("/api/projects/{$project->id}")->assertStatus(403);
            $this->withHeaders($headers)->getJson("/api/projects/{$project->id}/requirements")->assertStatus(403);
        }
    }

    public function test_assigned_faculty_student_and_coordinator_legitimate_workflows(): void
    {
        $projectId = DB::table('projects')->insertGetId([
            'title' => 'WORKFLOW_TEST_' . uniqid(),
            'priority' => 'normal',
            'status' => 'in_progress',
            'created_by' => $this->userIds['coordinator'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdProjectIds[] = $projectId;

        $this->createdProjectFacultyIds[] = DB::table('project_faculty')->insertGetId([
            'project_id' => $projectId,
            'faculty_id' => $this->userIds['faculty'],
            'assigned_date' => now()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->createdGithubIds[] = DB::table('github_repositories')->insertGetId([
            'project_id' => $projectId,
            'student_id' => $this->userIds['student'],
            'repository_name' => 'workflow-repo',
            'repository_url' => 'https://github.com/example/workflow-repo',
            'link_type' => 'branch',
            'submitted_date' => now()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $facultyHeaders = ['Authorization' => 'Bearer ' . $this->tokens['faculty']];
        $studentHeaders = ['Authorization' => 'Bearer ' . $this->tokens['student']];
        $coordHeaders = ['Authorization' => 'Bearer ' . $this->tokens['coordinator']];

        // Assigned faculty creates module, creates task, updates statuses, verifies GitHub repo
        $modResp = $this->withHeaders($facultyHeaders)
            ->postJson("/api/projects/{$projectId}/modules", ['name' => 'Auth Module'])
            ->assertStatus(201);
        $moduleId = $modResp->json('data.id');
        $this->createdModuleIds[] = $moduleId;

        $taskResp = $this->withHeaders($facultyHeaders)
            ->postJson("/api/projects/modules/{$moduleId}/tasks", ['title' => 'Implement Guard'])
            ->assertStatus(201);
        $taskId = $taskResp->json('data.id');
        $this->createdTaskIds[] = $taskId;

        $this->withHeaders($facultyHeaders)
            ->patchJson("/api/projects/modules/{$moduleId}/status", ['status' => 'in_progress'])
            ->assertStatus(200);

        $this->withHeaders($facultyHeaders)
            ->postJson("/api/projects/{$projectId}/github/verify")
            ->assertStatus(200);

        // Coordinator assigns student and closes project
        $this->withHeaders($coordHeaders)
            ->postJson("/api/projects/{$projectId}/students", ['student_id' => $this->userIds['student'], 'role' => 'nova'])
            ->assertStatus(201);
        $psId = DB::table('project_student')->where('project_id', $projectId)->where('student_id', $this->userIds['student'])->value('id');
        if ($psId) {
            $this->createdProjectStudentIds[] = $psId;
        }

        // Assigned student views project and updates task status
        $this->withHeaders($studentHeaders)->getJson("/api/projects/{$projectId}")->assertStatus(200);
        $this->withHeaders($studentHeaders)
            ->patchJson("/api/projects/tasks/{$taskId}/status", ['status' => 'In Progress'])
            ->assertStatus(200);

        // Coordinator closes project
        $this->withHeaders($coordHeaders)
            ->postJson("/api/projects/{$projectId}/close", ['final_status' => 'closed'])
            ->assertStatus(200);
    }
}
