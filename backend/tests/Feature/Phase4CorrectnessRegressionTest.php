<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Phase4CorrectnessRegressionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function createUserAndLogin(string $role, ?array $permissions = null): array
    {
        $email = 'p4_test_' . uniqid('', true) . '@rajagiri.edu';
        $password = 'Secret123!';

        $userId = DB::table('users')->insertGetId([
            'name' => 'Phase4 ' . ucfirst($role),
            'email' => $email,
            'password' => Hash::make($password),
            'role' => $role,
            'permissions' => $permissions === null ? null : json_encode($permissions),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => $email,
            'password' => $password,
        ]);
        $response->assertStatus(200);

        return [$userId, $response->json('access_token')];
    }

    public function test_developer_get_client_requirements_succeeds_without_500(): void
    {
        [$devId, $devToken] = $this->createUserAndLogin('developer', ['project.client_requirements.view']);

        DB::table('projects')->insert([
            'title' => 'Phase4 Dev Req Project',
            'requirements' => 'Custom requirement summary from project',
            'status' => 'in_progress',
            'created_by' => $devId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->withHeader('Authorization', 'Bearer ' . $devToken)
            ->getJson('/api/developer/client-requirements');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $matched = collect($response->json('data'))->firstWhere('title', 'Phase4 Dev Req Project');
        $this->assertNotNull($matched);
        $this->assertSame('Custom requirement summary from project', $matched['summary']);
    }

    public function test_director_get_student_detail_uses_project_faculty_and_succeeds(): void
    {
        [, $directorToken] = $this->createUserAndLogin('director', ['view-dashboard']);
        [$facultyId] = $this->createUserAndLogin('faculty', null);
        [$studentId] = $this->createUserAndLogin('student', null);

        $projectId = DB::table('projects')->insertGetId([
            'title' => 'Phase4 Student Detail Project',
            'status' => 'in_progress',
            'created_by' => $facultyId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('project_faculty')->insert([
            'project_id' => $projectId,
            'faculty_id' => $facultyId,
            'assigned_date' => now()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('project_student')->insert([
            'project_id' => $projectId,
            'student_id' => $studentId,
            'assigned_date' => now()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $moduleId = DB::table('modules')->insertGetId([
            'project_id' => $projectId,
            'module_name' => 'Phase4 Module',
            'status' => 'in_progress',
            'created_by' => $facultyId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tasks')->insert([
            'module_id' => $moduleId,
            'title' => 'Phase4 Student Task',
            'assigned_to' => $studentId,
            'status' => 'in_progress',
            'created_by' => $facultyId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->withHeader('Authorization', 'Bearer ' . $directorToken)
            ->getJson('/api/director/students/' . $studentId);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success');
        $projects = $response->json('data.detailedProjects');
        $this->assertNotEmpty($projects);
        $this->assertNotEmpty($response->json('data.projects'));
        $this->assertNotEmpty($response->json('data.tasks'));
    }

    public function test_faculty_verify_task_updates_status_and_creates_notification(): void
    {
        [$facultyId, $facultyToken] = $this->createUserAndLogin('faculty', ['view-faculty', 'project.task.update']);
        [$studentId] = $this->createUserAndLogin('student', null);

        $projectId = DB::table('projects')->insertGetId([
            'title' => 'Phase4 Verify Task Project',
            'status' => 'in_progress',
            'created_by' => $facultyId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('project_faculty')->insert([
            'project_id' => $projectId,
            'faculty_id' => $facultyId,
            'assigned_date' => now()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $moduleId = DB::table('modules')->insertGetId([
            'project_id' => $projectId,
            'module_name' => 'Phase4 Verify Module',
            'status' => 'in_progress',
            'created_by' => $facultyId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $taskId = DB::table('tasks')->insertGetId([
            'module_id' => $moduleId,
            'title' => 'Phase4 Task To Verify',
            'assigned_to' => $studentId,
            'status' => 'in_progress',
            'created_by' => $facultyId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withHeader('Authorization', 'Bearer ' . $facultyToken)
            ->postJson("/api/faculty/tasks/{$taskId}/verify", ['status' => 'completed'])
            ->assertStatus(200)
            ->assertJsonPath('task.status', 'completed');

        $notif = DB::table('notifications')
            ->where('user_id', $studentId)
            ->where('type', 'task_review')
            ->latest('id')
            ->first();
        $this->assertNotNull($notif);
        $this->assertStringContainsString('VERIFIED', $notif->message);

        $this->withHeader('Authorization', 'Bearer ' . $facultyToken)
            ->postJson("/api/faculty/tasks/{$taskId}/verify", ['status' => 'rework'])
            ->assertStatus(200)
            ->assertJsonPath('task.status', 'rework');

        $reworkNotif = DB::table('notifications')
            ->where('user_id', $studentId)
            ->where('type', 'task_review')
            ->latest('id')
            ->first();
        $this->assertNotNull($reworkNotif);
        $this->assertStringContainsString('REVISIONS REQUESTED', $reworkNotif->message);
    }

    public function test_design_endpoints_fail_closed_without_auth_and_work_with_jwt(): void
    {
        $this->getJson('/api/design/dashboard')->assertStatus(401);

        [, $designToken] = $this->createUserAndLogin('design_head', ['view-design']);
        $this->withHeader('Authorization', 'Bearer ' . $designToken)
            ->getJson('/api/design/dashboard')
            ->assertStatus(200);
    }

    public function test_client_requirement_update_inserts_valid_requirement_changes_row(): void
    {
        [$facultyId, $facultyToken] = $this->createUserAndLogin('faculty', [
            'view-faculty',
            'view-projects',
            'project.view_assigned',
            'project.client_requirements.view',
            'project.client_requirements.create',
        ]);

        $projectId = DB::table('projects')->insertGetId([
            'title' => 'Phase4 Req Change Project',
            'status' => 'in_progress',
            'created_by' => $facultyId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('project_faculty')->insert([
            'project_id' => $projectId,
            'faculty_id' => $facultyId,
            'assigned_date' => now()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $moduleId = DB::table('modules')->insertGetId([
            'project_id' => $projectId,
            'module_name' => 'Phase4 Req Module',
            'status' => 'in_progress',
            'created_by' => $facultyId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $taskId = DB::table('tasks')->insertGetId([
            'module_id' => $moduleId,
            'title' => 'Phase4 Req Task',
            'status' => 'todo',
            'created_by' => $facultyId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $reqId = DB::table('client_requirements')->insertGetId([
            'project_id' => $projectId,
            'task_id' => $taskId,
            'description' => 'Initial requirement description',
            'uploaded_by' => $facultyId,
            'uploaded_on' => now(),
        ]);

        $this->withHeader('Authorization', 'Bearer ' . $facultyToken)
            ->putJson("/api/projects/requirements/{$reqId}", [
                'description' => 'Updated requirement description',
                'change_description' => 'Clarified scope with client',
            ])
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $changeRow = DB::table('requirement_changes')
            ->where('client_requirement_id', $reqId)
            ->latest('id')
            ->first();
        $this->assertNotNull($changeRow);
        $this->assertSame('Clarified scope with client', $changeRow->change_description);
        $this->assertEquals($facultyId, $changeRow->requested_by);
        $this->assertSame('approved', $changeRow->status);
        $this->assertNotNull($changeRow->changed_on);
    }

    public function test_coordinator_and_project_store_requirement_change_workflows(): void
    {
        [$coordId, $coordToken] = $this->createUserAndLogin('coordinator', ['view-coordinator', 'view-projects', 'project.view_global', 'project.client_requirements.create']);
        [$devId, $devToken] = $this->createUserAndLogin('developer', ['view-projects', 'project.view_global', 'project.client_requirements.create']);
        [, $studentToken] = $this->createUserAndLogin('student', null);
        [$unassignedFacultyId, $unassignedFacultyToken] = $this->createUserAndLogin('faculty', ['view-faculty', 'view-projects', 'project.view_assigned', 'project.client_requirements.create']);

        $projectAId = DB::table('projects')->insertGetId([
            'title' => 'Phase4 Req Change A',
            'status' => 'in_progress',
            'created_by' => $coordId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $projectBId = DB::table('projects')->insertGetId([
            'title' => 'Phase4 Req Change B',
            'status' => 'in_progress',
            'created_by' => $coordId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $moduleId = DB::table('modules')->insertGetId([
            'project_id' => $projectAId,
            'module_name' => 'Phase4 RC Module',
            'status' => 'in_progress',
            'created_by' => $coordId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $taskId = DB::table('tasks')->insertGetId([
            'module_id' => $moduleId,
            'title' => 'Phase4 RC Task',
            'status' => 'todo',
            'created_by' => $coordId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $reqAId = DB::table('client_requirements')->insertGetId([
            'project_id' => $projectAId,
            'task_id' => $taskId,
            'description' => 'Initial req A',
            'uploaded_by' => $coordId,
            'uploaded_on' => now(),
        ]);

        // 1. Coordinator endpoint: valid pending change creation
        $coordRes = $this->withHeader('Authorization', 'Bearer ' . $coordToken)
            ->postJson("/api/coordinator/projects/{$projectAId}/requirement-changes", [
                'client_requirement_id' => $reqAId,
                'change_description' => 'Coordinator requested scope refinement',
                'new_description' => 'Refined req A',
                'reason' => 'Client feedback',
            ])
            ->assertStatus(201);

        $coordChangeId = $coordRes->json('data.id');
        $coordRow = DB::table('requirement_changes')->where('id', $coordChangeId)->first();
        $this->assertNotNull($coordRow);
        $this->assertEquals($projectAId, $coordRow->project_id);
        $this->assertEquals($coordId, $coordRow->requested_by);
        $this->assertEquals($coordId, $coordRow->changed_by);
        $this->assertSame('Coordinator requested scope refinement', $coordRow->change_description);
        $this->assertSame('pending', $coordRow->status);
        $this->assertNull($coordRow->approved_by);
        $this->assertNull($coordRow->approved_at);
        $this->assertNotNull($coordRow->changed_on);

        // 2. Project endpoint: valid pending change creation
        $projRes = $this->withHeader('Authorization', 'Bearer ' . $devToken)
            ->postJson("/api/projects/{$projectAId}/requirement-changes", [
                'client_requirement_id' => $reqAId,
                'change_description' => 'Developer logged requirement change',
                'new_description' => 'Refined req A v2',
            ])
            ->assertStatus(201);

        $projChangeId = $projRes->json('data.id');
        $projRow = DB::table('requirement_changes')->where('id', $projChangeId)->first();
        $this->assertNotNull($projRow);
        $this->assertEquals($projectAId, $projRow->project_id);
        $this->assertEquals($devId, $projRow->requested_by);
        $this->assertEquals($devId, $projRow->changed_by);
        $this->assertSame('Developer logged requirement change', $projRow->change_description);
        $this->assertSame('pending', $projRow->status);
        $this->assertNull($projRow->approved_by);
        $this->assertNull($projRow->approved_at);
        $this->assertNotNull($projRow->changed_on);

        // 3. Mismatched project/requirement rejected on both endpoints
        $this->withHeader('Authorization', 'Bearer ' . $coordToken)
            ->postJson("/api/coordinator/projects/{$projectBId}/requirement-changes", [
                'client_requirement_id' => $reqAId,
                'change_description' => 'Cross-project mismatch',
            ])
            ->assertStatus(422);

        $this->withHeader('Authorization', 'Bearer ' . $devToken)
            ->postJson("/api/projects/{$projectBId}/requirement-changes", [
                'client_requirement_id' => $reqAId,
                'change_description' => 'Cross-project mismatch',
            ])
            ->assertStatus(422);

        // 4. Missing project returns 404 on both endpoints
        $this->withHeader('Authorization', 'Bearer ' . $coordToken)
            ->postJson('/api/coordinator/projects/99999999/requirement-changes', [
                'client_requirement_id' => $reqAId,
                'change_description' => 'Missing project',
            ])
            ->assertStatus(404);

        $this->withHeader('Authorization', 'Bearer ' . $devToken)
            ->postJson('/api/projects/99999999/requirement-changes', [
                'client_requirement_id' => $reqAId,
                'change_description' => 'Missing project',
            ])
            ->assertStatus(404);

        // 5. Unauthorized / unassigned project access returns 403
        $this->withHeader('Authorization', 'Bearer ' . $studentToken)
            ->postJson("/api/coordinator/projects/{$projectAId}/requirement-changes", [
                'client_requirement_id' => $reqAId,
                'change_description' => 'Unauthorized student',
            ])
            ->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer ' . $unassignedFacultyToken)
            ->postJson("/api/projects/{$projectAId}/requirement-changes", [
                'client_requirement_id' => $reqAId,
                'change_description' => 'Unassigned faculty',
            ])
            ->assertStatus(403);
    }
}
