<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CertificatesAuthorizationTest extends TestCase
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
        $email = 'cert_auth_' . uniqid('', true) . '@rajagiri.edu';
        $password = 'Secret123!';

        $userId = DB::table('users')->insertGetId([
            'name' => 'Cert Test ' . ucfirst($role),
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

    private function seedCertificateFixture(int $coordinatorId, int $studentAId, int $studentBId): array
    {
        $projectId = DB::table('projects')->insertGetId([
            'title' => 'Cert Auth Test Project',
            'client_name' => 'Test Client',
            'status' => 'closed',
            'created_by' => $coordinatorId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $moduleId = DB::table('modules')->insertGetId([
            'project_id' => $projectId,
            'module_name' => 'Completed Cert Module',
            'status' => 'completed',
            'created_by' => $coordinatorId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('project_student')->insert([
            ['project_id' => $projectId, 'student_id' => $studentAId, 'assigned_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()],
            ['project_id' => $projectId, 'student_id' => $studentBId, 'assigned_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::table('module_student')->insert([
            ['module_id' => $moduleId, 'student_id' => $studentAId, 'assigned_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()],
            ['module_id' => $moduleId, 'student_id' => $studentBId, 'assigned_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()],
        ]);

        $certAId = DB::table('certificates')->insertGetId([
            'project_id' => $projectId,
            'module_id' => $moduleId,
            'student_id' => $studentAId,
            'certificate_number' => 'CERT-TEST-' . random_int(100000, 999999),
            'issue_date' => now()->toDateString(),
            'description' => 'Test certificate A',
            'issued_by' => $coordinatorId,
        ]);

        $certBId = DB::table('certificates')->insertGetId([
            'project_id' => $projectId,
            'module_id' => $moduleId,
            'student_id' => $studentBId,
            'certificate_number' => 'CERT-TEST-' . random_int(100000, 999999),
            'issue_date' => now()->toDateString(),
            'description' => 'Test certificate B',
            'issued_by' => $coordinatorId,
        ]);

        return [$projectId, $moduleId, $certAId, $certBId];
    }

    public function test_unauthenticated_requests_return_401(): void
    {
        $this->getJson('/api/certificates')->assertStatus(401);
        $this->getJson('/api/certificates/mine')->assertStatus(401);
        $this->postJson('/api/certificates', [])->assertStatus(401);
    }

    public function test_student_with_view_projects_and_read_only_cannot_manage_or_issue_certificates(): void
    {
        [$coordId] = $this->createUserAndLogin('coordinator', null);
        [$studentAId, $studentAToken] = $this->createUserAndLogin('student', ['view-student', 'view-projects', 'view-certificates-read']);
        [$studentBId] = $this->createUserAndLogin('student', ['view-student', 'view-projects', 'view-certificates-read']);

        [$projectId, $moduleId, $certAId, $certBId] = $this->seedCertificateFixture($coordId, $studentAId, $studentBId);

        // Own certificate reads succeed
        $this->withHeader('Authorization', 'Bearer ' . $studentAToken)
            ->getJson('/api/certificates/mine')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        $this->withHeader('Authorization', 'Bearer ' . $studentAToken)
            ->getJson('/api/certificates/' . $certAId)
            ->assertStatus(200);

        $this->withHeader('Authorization', 'Bearer ' . $studentAToken)
            ->getJson('/api/certificates/students/' . $studentAId)
            ->assertStatus(200);

        // Cross-student IDOR blocked
        $this->withHeader('Authorization', 'Bearer ' . $studentAToken)
            ->getJson('/api/certificates/' . $certBId)
            ->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer ' . $studentAToken)
            ->getJson('/api/certificates/students/' . $studentBId)
            ->assertStatus(403);

        // Global management & issuance endpoints blocked
        $this->withHeader('Authorization', 'Bearer ' . $studentAToken)
            ->getJson('/api/certificates')
            ->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer ' . $studentAToken)
            ->getJson('/api/certificates/projects/' . $projectId)
            ->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer ' . $studentAToken)
            ->getJson('/api/certificates/modules/' . $moduleId . '/eligible-students')
            ->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer ' . $studentAToken)
            ->getJson('/api/certificates/final-documents')
            ->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer ' . $studentAToken)
            ->postJson('/api/certificates', [
                'project_id' => $projectId,
                'module_id' => $moduleId,
                'student_id' => $studentAId,
            ])
            ->assertStatus(403);
    }

    public function test_student_with_explicit_empty_permissions_is_denied_own_certificates(): void
    {
        [$coordId] = $this->createUserAndLogin('coordinator', null);
        [$studentId, $studentToken] = $this->createUserAndLogin('student', []);
        [$otherStudentId] = $this->createUserAndLogin('student', null);

        [, , $certId] = $this->seedCertificateFixture($coordId, $studentId, $otherStudentId);

        $this->withHeader('Authorization', 'Bearer ' . $studentToken)
            ->getJson('/api/certificates/mine')
            ->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer ' . $studentToken)
            ->getJson('/api/certificates/' . $certId)
            ->assertStatus(403);
    }

    public function test_student_with_null_permissions_uses_role_defaults(): void
    {
        [$coordId] = $this->createUserAndLogin('coordinator', null);
        [$studentId, $studentToken] = $this->createUserAndLogin('student', null);
        [$otherStudentId] = $this->createUserAndLogin('student', null);

        $this->seedCertificateFixture($coordId, $studentId, $otherStudentId);

        $this->withHeader('Authorization', 'Bearer ' . $studentToken)
            ->getJson('/api/certificates/mine')
            ->assertStatus(200);

        $this->withHeader('Authorization', 'Bearer ' . $studentToken)
            ->getJson('/api/certificates')
            ->assertStatus(403);
    }

    public function test_faculty_with_view_projects_only_cannot_list_or_issue_certificates(): void
    {
        [$coordId] = $this->createUserAndLogin('coordinator', null);
        [$facultyId, $facultyToken] = $this->createUserAndLogin('faculty', ['view-faculty', 'view-projects']);
        [$studentAId] = $this->createUserAndLogin('student', null);
        [$studentBId] = $this->createUserAndLogin('student', null);

        [$projectId, $moduleId] = $this->seedCertificateFixture($coordId, $studentAId, $studentBId);

        $this->withHeader('Authorization', 'Bearer ' . $facultyToken)
            ->getJson('/api/certificates')
            ->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer ' . $facultyToken)
            ->postJson('/api/certificates', [
                'project_id' => $projectId,
                'module_id' => $moduleId,
                'student_id' => $studentAId,
            ])
            ->assertStatus(403);
    }

    public function test_coordinator_and_system_admin_can_manage_and_issue_certificates(): void
    {
        [$coordId, $coordToken] = $this->createUserAndLogin('coordinator', ['view-coordinator', 'view-projects']);
        [, $adminToken] = $this->createUserAndLogin('admin', ['system.admin']);
        [$studentId] = $this->createUserAndLogin('student', null);

        $projectId = DB::table('projects')->insertGetId([
            'title' => 'Coord Issue Test Project',
            'client_name' => 'Test Client',
            'status' => 'closed',
            'created_by' => $coordId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $moduleId = DB::table('modules')->insertGetId([
            'project_id' => $projectId,
            'module_name' => 'Eligible Module',
            'status' => 'completed',
            'created_by' => $coordId,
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

        DB::table('module_student')->insert([
            'module_id' => $moduleId,
            'student_id' => $studentId,
            'assigned_date' => now()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withHeader('Authorization', 'Bearer ' . $coordToken)
            ->getJson('/api/certificates')
            ->assertStatus(200);

        $this->withHeader('Authorization', 'Bearer ' . $coordToken)
            ->postJson('/api/certificates', [
                'project_id' => $projectId,
                'module_id' => $moduleId,
                'student_id' => $studentId,
            ])
            ->assertStatus(201);

        $this->withHeader('Authorization', 'Bearer ' . $adminToken)
            ->getJson('/api/certificates')
            ->assertStatus(200);
    }

    public function test_save_final_document_requires_coordinator_or_system_admin(): void
    {
        [$coordId, $coordToken] = $this->createUserAndLogin('coordinator', ['view-coordinator']);
        [, $adminToken] = $this->createUserAndLogin('admin', ['system.admin']);
        [, $certOnlyToken] = $this->createUserAndLogin('faculty', ['view-certificates', 'view-projects']);
        [, $studentToken] = $this->createUserAndLogin('student', null);

        $closedProjectId = DB::table('projects')->insertGetId([
            'title' => 'Closed Final Doc Project',
            'client_name' => 'Test Client',
            'status' => 'closed',
            'created_by' => $coordId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Student and view-certificates-only user cannot save final project documents
        $this->withHeader('Authorization', 'Bearer ' . $studentToken)
            ->postJson("/api/certificates/projects/{$closedProjectId}/final-document", [
                'final_report' => 'https://example.com/report.pdf',
            ])
            ->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer ' . $certOnlyToken)
            ->postJson("/api/certificates/projects/{$closedProjectId}/final-document", [
                'final_report' => 'https://example.com/report.pdf',
            ])
            ->assertStatus(403);

        // Coordinator and system.admin can save final project documents
        $this->withHeader('Authorization', 'Bearer ' . $coordToken)
            ->postJson("/api/certificates/projects/{$closedProjectId}/final-document", [
                'final_report' => 'https://example.com/report.pdf',
            ])
            ->assertStatus(200);

        $this->withHeader('Authorization', 'Bearer ' . $adminToken)
            ->postJson("/api/certificates/projects/{$closedProjectId}/final-document", [
                'code_handover' => 'https://example.com/repo.zip',
            ])
            ->assertStatus(200);
    }
}
