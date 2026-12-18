<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Director\Models\Notification;
use Tests\TestCase;

class DesignAuthorizationTest extends TestCase
{
    private array $createdUserIds = [];
    private array $createdNotificationIds = [];
    private array $tokens = [];
    private array $userIds = [];

    private const STUDIO_READ_ENDPOINTS = [
        '/api/design/dashboard',
        '/api/design/reports',
        '/api/design/users',
        '/api/design/team-capacity',
        '/api/design/tickets',
        '/api/design/schedule/calendar',
        '/api/design/assets',
        '/api/design/brand-kit',
        '/api/design/notifications',
    ];

    private const HEAD_ONLY_ENDPOINTS = [
        ['GET', '/api/design/team-candidates'],
        ['GET', '/api/design/audit-logs'],
        ['POST', '/api/design/team-members'],
        ['POST', '/api/design/create-designer'],
        ['PATCH', '/api/design/users/999999/status'],
        ['POST', '/api/design/brand-kits'],
        ['PUT', '/api/design/brand-kits/999999'],
        ['PATCH', '/api/design/brand-kits/999999/status'],
        ['DELETE', '/api/design/brand-kits/999999'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

        $rolePermissions = [
            'design_head' => ['view-design', 'view-projects', 'view-dashboard', 'view-communication'],
            'admin'       => ['system.admin', 'admin.manage_users', 'view-design'],
            'developer'   => ['view-dashboard', 'view-finance-readonly', 'view-projects'],
            'director'    => ['view-dashboard', 'view-finance-readonly', 'view-projects'],
            'coordinator' => ['view-coordinator', 'view-finance-readonly', 'view-projects'],
            'finance'     => ['view-finance', 'view-projects'],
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
        $email = "des_auth_{$role}_" . uniqid() . '@rajagiri.edu';
        $password = 'testpass123';
        $id = DB::table('users')->insertGetId([
            'name'        => "Design Test {$role}",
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
        foreach (self::STUDIO_READ_ENDPOINTS as $endpoint) {
            $this->getJson($endpoint)->assertStatus(401);
        }
        foreach (self::HEAD_ONLY_ENDPOINTS as [$method, $endpoint]) {
            $this->json($method, $endpoint, [])->assertStatus(401);
        }
    }

    public function test_design_head_and_admin_can_access_studio_and_head_endpoints(): void
    {
        foreach (['design_head', 'admin'] as $role) {
            $headers = ['Authorization' => 'Bearer ' . $this->tokens[$role]];

            foreach (self::STUDIO_READ_ENDPOINTS as $endpoint) {
                $response = $this->withHeaders($headers)->getJson($endpoint);
                $this->assertEquals(200, $response->status(), "{$role} should get 200 on GET {$endpoint}");
            }

            foreach (self::HEAD_ONLY_ENDPOINTS as [$method, $endpoint]) {
                $response = $this->withHeaders($headers)->json($method, $endpoint, []);
                $this->assertNotContains($response->status(), [401, 403], "{$role} should be authorized on {$method} {$endpoint}");
            }
        }
    }

    public function test_unauthorized_roles_receive_403_on_all_design_endpoints(): void
    {
        foreach (['developer', 'director', 'coordinator', 'finance', 'faculty', 'student'] as $role) {
            $headers = ['Authorization' => 'Bearer ' . $this->tokens[$role]];

            foreach (self::STUDIO_READ_ENDPOINTS as $endpoint) {
                $this->withHeaders($headers)->getJson($endpoint)->assertStatus(403);
            }
            foreach (self::HEAD_ONLY_ENDPOINTS as [$method, $endpoint]) {
                $this->withHeaders($headers)->json($method, $endpoint, [])->assertStatus(403);
            }
        }
    }

    public function test_student_designer_with_view_design_is_scoped_and_blocked_from_head_ops(): void
    {
        [$designerId, $designerToken] = $this->createUserAndLogin('student', json_encode(['view-student', 'view-design']));
        $headers = ['Authorization' => 'Bearer ' . $designerToken];

        // Allowed studio reads
        $this->withHeaders($headers)->getJson('/api/design/dashboard')->assertStatus(200);
        $this->withHeaders($headers)->getJson('/api/design/tickets')->assertStatus(200);
        $this->withHeaders($headers)->getJson('/api/design/brand-kit')->assertStatus(200);

        // Blocked from Design Head privileged operations
        foreach (self::HEAD_ONLY_ENDPOINTS as [$method, $endpoint]) {
            $this->withHeaders($headers)->json($method, $endpoint, [])->assertStatus(403);
        }

        // Cannot edit another user's design profile (IDOR)
        $otherId = $this->userIds['design_head'];
        $this->withHeaders($headers)
            ->putJson("/api/design/users/{$otherId}/profile", ['skill_tags' => ['UI']])
            ->assertStatus(403);

        // Cannot elevate own administrative capacity/status
        $this->withHeaders($headers)
            ->putJson("/api/design/users/{$designerId}/profile", ['weekly_capacity_hours' => 40])
            ->assertStatus(403);
    }

    public function test_null_permissions_use_role_defaults_and_empty_revokes_access(): void
    {
        foreach (['design_head', 'admin'] as $role) {
            [, $nullToken] = $this->createUserAndLogin($role, null);
            $headers = ['Authorization' => 'Bearer ' . $nullToken];

            $this->withHeaders($headers)->getJson('/api/design/dashboard')->assertStatus(200);
            $this->withHeaders($headers)->getJson('/api/design/audit-logs')->assertStatus(200);
        }

        foreach (['design_head', 'admin'] as $role) {
            [, $emptyToken] = $this->createUserAndLogin($role, json_encode([]));
            $headers = ['Authorization' => 'Bearer ' . $emptyToken];

            foreach (self::STUDIO_READ_ENDPOINTS as $endpoint) {
                $this->withHeaders($headers)->getJson($endpoint)->assertStatus(403);
            }
            foreach (self::HEAD_ONLY_ENDPOINTS as [$method, $endpoint]) {
                $this->withHeaders($headers)->json($method, $endpoint, [])->assertStatus(403);
            }
        }
    }

    public function test_notification_ownership_enforced_and_unknown_mode_fails_closed(): void
    {
        $notif = Notification::create([
            'user_id' => $this->userIds['admin'],
            'type'    => 'design',
            'message' => 'Admin design alert',
            'urgency' => 'normal',
            'is_read' => false,
        ]);
        $this->createdNotificationIds[] = $notif->id;

        // Design Head cannot mark Admin's notification read (IDOR)
        $this->withHeaders(['Authorization' => 'Bearer ' . $this->tokens['design_head']])
            ->patchJson("/api/design/notifications/{$notif->id}/read")
            ->assertStatus(403);

        // Admin can mark their own notification read
        $this->withHeaders(['Authorization' => 'Bearer ' . $this->tokens['admin']])
            ->patchJson("/api/design/notifications/{$notif->id}/read")
            ->assertStatus(200);

        // Unknown middleware mode fails closed (403)
        $middleware = new \Modules\Design\Http\Middleware\DesignAccessMiddleware();
        $request = \Illuminate\Http\Request::create('/api/design/dashboard', 'GET');
        $request->merge([
            'auth_user' => [
                'sub' => 1,
                'role' => 'admin',
                'permissions_configured' => true,
                'permissions' => ['system.admin', 'view-design'],
            ],
        ]);
        $resp = $middleware->handle($request, fn () => response()->json(['ok' => true]), 'unknown');
        $this->assertEquals(403, $resp->getStatusCode());
    }

    public function test_design_ticket_time_log_endpoint_enforces_ownership_and_records_hours(): void
    {
        [$designerId, $designerToken] = $this->createUserAndLogin('student', json_encode(['view-design']));
        [, $otherDesignerToken] = $this->createUserAndLogin('student', json_encode(['view-design']));
        $headToken = $this->tokens['design_head'];

        $ticketId = DB::table('design_tickets')->insertGetId([
            'ticket_number' => 'DSN-TEST-' . random_int(1000, 9999),
            'title' => 'Phase 5A Time Log Ticket',
            'work_type' => 'UI/UX Design',
            'requesting_division' => 'Engineering',
            'required_by' => now()->addDays(7),
            'requester_id' => $this->userIds['design_head'],
            'assigned_to' => $designerId,
            'status' => 'In Progress',
            'actual_hours_logged' => 1.0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            // Unassigned studio designer cannot log time on someone else's ticket
            $this->withHeaders(['Authorization' => 'Bearer ' . $otherDesignerToken])
                ->postJson("/api/design/tickets/{$ticketId}/time-log", [
                    'hours' => 1.5,
                    'description' => 'Unauthorized time log',
                ])
                ->assertStatus(403);

            // Missing ticket returns 404
            $this->withHeaders(['Authorization' => 'Bearer ' . $headToken])
                ->postJson('/api/design/tickets/99999999/time-log', [
                    'hours' => 1.5,
                    'description' => 'Missing ticket',
                ])
                ->assertStatus(404);

            // Invalid hours rejected with 422
            $this->withHeaders(['Authorization' => 'Bearer ' . $designerToken])
                ->postJson("/api/design/tickets/{$ticketId}/time-log", [
                    'hours' => 0,
                    'description' => 'Too small',
                ])
                ->assertStatus(422);

            // Assigned designer logs 2.5 hours -> actual_hours_logged becomes 3.5 + audit log created
            $this->withHeaders(['Authorization' => 'Bearer ' . $designerToken])
                ->postJson("/api/design/tickets/{$ticketId}/time-log", [
                    'hours' => 2.5,
                    'description' => 'Completed hero illustration',
                ])
                ->assertStatus(200)
                ->assertJsonPath('status', 'success')
                ->assertJsonPath('total_hours', 3.5);

            $this->assertEquals(3.5, (float) DB::table('design_tickets')->where('id', $ticketId)->value('actual_hours_logged'));
            $this->assertTrue(
                DB::table('design_audit_logs')
                    ->where('ticket_id', $ticketId)
                    ->where('user_id', $designerId)
                    ->where('action', 'time_logged')
                    ->exists()
            );
            $this->assertTrue(
                DB::table('design_work_logs')
                    ->where('ticket_id', $ticketId)
                    ->where('user_id', $designerId)
                    ->where('hours_worked', 2.5)
                    ->exists()
            );

            $detailRes = $this->withHeaders(['Authorization' => 'Bearer ' . $designerToken])
                ->getJson("/api/design/tickets/{$ticketId}")
                ->assertStatus(200);
            $this->assertEquals(3.5, (float) $detailRes->json('ticket.actual_hours_logged'));
            $this->assertNotEmpty($detailRes->json('workLogs'));
        } finally {
            DB::table('design_work_logs')->where('ticket_id', $ticketId)->delete();
            DB::table('design_audit_logs')->where('ticket_id', $ticketId)->delete();
            DB::table('design_tickets')->where('id', $ticketId)->delete();
        }
    }

    public function test_deliverable_approval_and_rejection_require_submitted_version_and_review_status(): void
    {
        [$designerId] = $this->createUserAndLogin('student', json_encode(['view-design']));
        $headId = $this->userIds['design_head'];
        $headToken = $this->tokens['design_head'];

        $ticketId = DB::table('design_tickets')->insertGetId([
            'ticket_number' => 'DSN-REV-' . random_int(1000, 9999),
            'title' => 'Phase 2 Deliverable Guard Ticket',
            'work_type' => 'poster',
            'requesting_division' => 'Engineering',
            'required_by' => now()->addDays(7),
            'requester_id' => $headId,
            'assigned_to' => $designerId,
            'status' => 'Submitted',
            'estimated_hours' => 4.0,
            'actual_hours_logged' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            // Even if status is Submitted, approve/reject must fail with 422 when no design_versions record exists
            $this->withHeaders(['Authorization' => 'Bearer ' . $headToken])
                ->postJson("/api/design/tickets/{$ticketId}/approve")
                ->assertStatus(422);

            $this->withHeaders(['Authorization' => 'Bearer ' . $headToken])
                ->postJson("/api/design/tickets/{$ticketId}/reject", [
                    'rejection_reason' => 'Missing logo placement',
                ])
                ->assertStatus(422);

            // Insert an actual deliverable version, but set status to Assigned (not eligible for review)
            $versionId = DB::table('design_versions')->insertGetId([
                'ticket_id' => $ticketId,
                'version_number' => 1,
                'uploader_id' => $designerId,
                'file_url' => 'https://example.com/v1.png',
                'file_name' => 'v1.png',
                'file_type' => 'image',
                'is_current' => true,
                'is_approved' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('design_tickets')->where('id', $ticketId)->update([
                'current_version_id' => $versionId,
                'status' => 'Assigned',
            ]);

            $this->withHeaders(['Authorization' => 'Bearer ' . $headToken])
                ->postJson("/api/design/tickets/{$ticketId}/approve")
                ->assertStatus(422);

            // Move ticket to Submitted -> approval succeeds
            DB::table('design_tickets')->where('id', $ticketId)->update([
                'status' => 'Submitted',
            ]);

            $this->withHeaders(['Authorization' => 'Bearer ' . $headToken])
                ->postJson("/api/design/tickets/{$ticketId}/approve")
                ->assertStatus(200)
                ->assertJsonPath('status', 'success');

            $this->assertEquals('Approved', DB::table('design_tickets')->where('id', $ticketId)->value('status'));
        } finally {
            DB::table('design_assets')->where('source_ticket_id', $ticketId)->delete();
            DB::table('design_notifications')->where('ticket_id', $ticketId)->delete();
            DB::table('design_audit_logs')->where('ticket_id', $ticketId)->delete();
            DB::table('design_comments')->where('ticket_id', $ticketId)->delete();
            DB::table('design_versions')->where('ticket_id', $ticketId)->delete();
            DB::table('design_tickets')->where('id', $ticketId)->delete();
        }
    }

    public function test_project_linkage_for_design_tickets_and_brand_kits(): void
    {
        $headId = $this->userIds['design_head'];
        $headToken = $this->tokens['design_head'];
        $headers = ['Authorization' => 'Bearer ' . $headToken];

        $projectId = DB::table('projects')->insertGetId([
            'title' => 'Phase 3C Linked ERP Project',
            'project_type' => 'Web Application',
            'source_type' => 'institution',
            'client_name' => 'Rajagiri Engineering',
            'priority' => 'normal',
            'status' => 'in_progress',
            'created_by' => $headId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $createdTicketIds = [];
        $createdKitSlug = null;

        try {
            // 1. Existing ERP project linkage
            $erpRes = $this->withHeaders($headers)
                ->postJson('/api/design/tickets', [
                    'work_type' => 'poster',
                    'title' => 'ERP Linked Poster',
                    'requesting_division' => 'Teaching & Academics',
                    'required_by' => now()->addDays(5)->toDateString(),
                    'priority' => 'normal',
                    'final_copy' => 'Launch Poster Copy',
                    'project_relation_type' => 'erp',
                    'project_id' => $projectId,
                ])
                ->assertStatus(201);

            $erpTicketId = (int) $erpRes->json('ticket_id');
            $createdTicketIds[] = $erpTicketId;
            $this->assertEquals($projectId, DB::table('design_tickets')->where('id', $erpTicketId)->value('project_id'));

            // Poster request without final_copy (optional) succeeds with 201
            $noCopyRes = $this->withHeaders($headers)
                ->postJson('/api/design/tickets', [
                    'work_type' => 'poster',
                    'title' => 'Poster Without Mandatory Copy',
                    'requesting_division' => 'RLabZ',
                    'required_by' => now()->addDays(5)->toDateString(),
                    'priority' => 'normal',
                    'final_copy' => null,
                    'project_relation_type' => 'none',
                ])
                ->assertStatus(201);
            $createdTicketIds[] = (int) $noCopyRes->json('ticket_id');
            $this->assertNull(DB::table('design_tickets')->where('id', end($createdTicketIds))->value('final_copy'));

            // Invalid ERP project ID is rejected with 422
            $this->withHeaders($headers)
                ->postJson('/api/design/tickets', [
                    'work_type' => 'poster',
                    'title' => 'Invalid Project Poster',
                    'requesting_division' => 'Other',
                    'required_by' => now()->addDays(5)->toDateString(),
                    'priority' => 'normal',
                    'project_relation_type' => 'erp',
                    'project_id' => 99999999,
                ])
                ->assertStatus(422);

            // 2. External Software Project does not link an ERP project_id
            $projectsBefore = DB::table('projects')->count();
            $extRes = $this->withHeaders($headers)
                ->postJson('/api/design/tickets', [
                    'work_type' => 'other',
                    'title' => 'External App Branding',
                    'requesting_division' => 'External Client / Partner',
                    'required_by' => now()->addDays(5)->toDateString(),
                    'priority' => 'normal',
                    'project_relation_type' => 'external',
                    'external_project_name' => 'External Partner Portal',
                ])
                ->assertStatus(201);

            $extTicketId = (int) $extRes->json('ticket_id');
            $createdTicketIds[] = $extTicketId;
            $extRow = DB::table('design_tickets')->where('id', $extTicketId)->first();
            $this->assertNull($extRow->project_id);
            $extFields = json_decode($extRow->type_specific_fields, true);
            $this->assertEquals('external', $extFields['project_relation_type'] ?? null);
            $this->assertEquals('External Partner Portal', $extFields['external_project_name'] ?? null);
            $this->assertEquals($projectsBefore, DB::table('projects')->count());

            // 3. General Creative Work has null project_id
            $genRes = $this->withHeaders($headers)
                ->postJson('/api/design/tickets', [
                    'work_type' => 'other',
                    'title' => 'Annual Brochure',
                    'requesting_division' => 'Marketing & Communications',
                    'required_by' => now()->addDays(5)->toDateString(),
                    'priority' => 'normal',
                    'project_relation_type' => 'general',
                    'project_relation_notes' => 'General campus outreach',
                ])
                ->assertStatus(201);
            $createdTicketIds[] = (int) $genRes->json('ticket_id');
            $this->assertNull(DB::table('design_tickets')->where('id', end($createdTicketIds))->value('project_id'));

            // 4. Brand Kit create & edit without associated_projects, with simplified typography and empty/custom colors
            $kitRes = $this->withHeaders($headers)
                ->postJson('/api/design/brand-kits', [
                    'name' => 'Phase 3C Brand Kit No Assoc',
                    'brand_colors' => [],
                    'typography' => [
                        ['label' => 'Heading Font', 'family' => "Georgia, 'Times New Roman', serif"],
                        ['label' => 'Body Font', 'family' => "'Plus Jakarta Sans', sans-serif"],
                    ],
                ])
                ->assertStatus(201);

            $createdKitSlug = $kitRes->json('kit_id');
            $kitDbId = (int) $kitRes->json('db_id');

            $this->withHeaders($headers)
                ->putJson("/api/design/brand-kits/{$createdKitSlug}", [
                    'name' => 'Phase 3C Brand Kit Updated',
                    'typography' => [
                        ['label' => 'Heading Font', 'family' => "'CustomDisplayFont', sans-serif"],
                        ['label' => 'Body Font', 'family' => "system-ui, sans-serif"],
                    ],
                ])
                ->assertStatus(200);

            // Verify GET /api/design/brand-kit returns updated typography and does not expose associated_projects
            $listRes = $this->withHeaders($headers)->getJson('/api/design/brand-kit')->assertStatus(200);
            $kits = collect($listRes->json('brandKits'));
            $loaded = $kits->firstWhere('id', $createdKitSlug);
            $this->assertNotNull($loaded);
            $this->assertArrayNotHasKey('associated_projects', $loaded);
            $this->assertEquals("'CustomDisplayFont', sans-serif", $loaded['typography'][0]['family'] ?? null);
        } finally {
            if (!empty($createdTicketIds)) {
                DB::table('design_audit_logs')->whereIn('ticket_id', $createdTicketIds)->delete();
                DB::table('design_tickets')->whereIn('id', $createdTicketIds)->delete();
            }
            if ($createdKitSlug) {
                DB::table('design_audit_logs')->whereIn('new_value', ['Phase 3C Brand Kit No Assoc', 'Phase 3C Brand Kit Updated'])->delete();
                DB::table('design_brand_kits')->where('slug', $createdKitSlug)->delete();
            }
            DB::table('projects')->where('id', $projectId)->delete();
        }
    }

    public function test_brand_kit_archive_restore_exclusion_and_safe_deletion(): void
    {
        $headToken = $this->tokens['design_head'];
        $headers = ['Authorization' => 'Bearer ' . $headToken];

        $kitRes = $this->withHeaders($headers)
            ->postJson('/api/design/brand-kits', [
                'name' => 'Phase 3B Managed Kit',
                'brand_colors' => [
                    ['name' => 'Primary Teal', 'token' => 'Primary', 'hex' => '#009688', 'usage' => 'Primary actions'],
                ],
                'typography' => [
                    ['label' => 'Heading Font', 'family' => 'Georgia, serif'],
                    ['label' => 'Body Font', 'family' => 'system-ui, sans-serif'],
                ],
            ])
            ->assertStatus(201);

        $kitSlug = $kitRes->json('kit_id');
        $kitDbId = (int) $kitRes->json('db_id');
        $ticketId = null;

        try {
            // Create a ticket referencing this active Brand Kit
            $ticketRes = $this->withHeaders($headers)
                ->postJson('/api/design/tickets', [
                    'work_type' => 'poster',
                    'title' => 'Historical Brand Kit Ticket',
                    'brand_kit_name' => 'Phase 3B Managed Kit',
                    'requesting_division' => 'RLabZ',
                    'required_by' => now()->addDays(4)->toDateString(),
                    'priority' => 'normal',
                ])
                ->assertStatus(201);
            $ticketId = (int) $ticketRes->json('ticket_id');

            // Archive the Brand Kit
            $this->withHeaders($headers)
                ->patchJson("/api/design/brand-kits/{$kitSlug}/status")
                ->assertStatus(200)
                ->assertJsonPath('is_active', false);

            // active_only=1 excludes archived Brand Kit; default listing still includes it
            $activeList = collect($this->withHeaders($headers)->getJson('/api/design/brand-kit?active_only=1')->assertStatus(200)->json('brandKits'));
            $this->assertNull($activeList->firstWhere('id', $kitSlug));

            $fullList = collect($this->withHeaders($headers)->getJson('/api/design/brand-kit')->assertStatus(200)->json('brandKits'));
            $this->assertNotNull($fullList->firstWhere('id', $kitSlug));

            // New request using archived Brand Kit is rejected with 422
            $this->withHeaders($headers)
                ->postJson('/api/design/tickets', [
                    'work_type' => 'poster',
                    'title' => 'Blocked Archived Kit Request',
                    'brand_kit_name' => 'Phase 3B Managed Kit',
                    'requesting_division' => 'RLabZ',
                    'required_by' => now()->addDays(4)->toDateString(),
                    'priority' => 'normal',
                ])
                ->assertStatus(422);

            // Historical ticket retains its original brand_kit_name even if Brand Kit is renamed
            $this->withHeaders($headers)
                ->putJson("/api/design/brand-kits/{$kitSlug}", [
                    'name' => 'Phase 3B Renamed Kit',
                ])
                ->assertStatus(200);
            $this->assertEquals('Phase 3B Managed Kit', DB::table('design_tickets')->where('id', $ticketId)->value('brand_kit_name'));

            // Restore Brand Kit
            $this->withHeaders($headers)
                ->patchJson("/api/design/brand-kits/{$kitSlug}/status")
                ->assertStatus(200)
                ->assertJsonPath('is_active', true);

            // Create an unused Brand Kit and verify safe deletion:
            // First test deletion blocked when referenced by ticket (pointing ticket to renamed name)
            DB::table('design_tickets')->where('id', $ticketId)->update(['brand_kit_name' => 'Phase 3B Renamed Kit']);
            $this->withHeaders($headers)
                ->deleteJson("/api/design/brand-kits/{$kitSlug}")
                ->assertStatus(422)
                ->assertJsonPath('in_use', true);

            // Remove ticket reference -> permanent deletion now succeeds
            DB::table('design_audit_logs')->where('ticket_id', $ticketId)->delete();
            DB::table('design_tickets')->where('id', $ticketId)->delete();
            $ticketId = null;

            $this->withHeaders($headers)
                ->deleteJson("/api/design/brand-kits/{$kitSlug}")
                ->assertStatus(200)
                ->assertJsonPath('status', 'success');

            $this->assertFalse(DB::table('design_brand_kits')->where('id', $kitDbId)->exists());
        } finally {
            if ($ticketId) {
                DB::table('design_audit_logs')->where('ticket_id', $ticketId)->delete();
                DB::table('design_tickets')->where('id', $ticketId)->delete();
            }
            DB::table('design_audit_logs')->where('new_value', 'Phase 3B Managed Kit')->orWhere('new_value', 'Phase 3B Renamed Kit')->orWhere('previous_value', 'Phase 3B Renamed Kit')->delete();
            DB::table('design_brand_kits')->where('id', $kitDbId)->delete();
        }
    }

    public function test_phase3d_project_metadata_filtering_and_reports_consistency(): void
    {
        $headId = $this->userIds['design_head'];
        $headToken = $this->tokens['design_head'];
        $adminToken = $this->tokens['admin'];

        $projectId = DB::table('projects')->insertGetId([
            'title' => 'Phase 3D Report ERP Project',
            'project_type' => 'Web Application',
            'source_type' => 'institution',
            'client_name' => 'Rajagiri IT',
            'priority' => 'normal',
            'status' => 'in_progress',
            'created_by' => $headId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ticketIds = [];
        $standaloneAssetId = null;

        try {
            // Create 1 ERP-linked (Approved, with historical actual_hours_logged = 7.5), 1 External, 1 General, 1 None
            $erpId = DB::table('design_tickets')->insertGetId([
                'ticket_number' => 'DSN-3D-1-' . random_int(100, 999),
                'work_type' => 'poster',
                'project_id' => $projectId,
                'title' => 'ERP Poster Ticket',
                'requester_id' => $headId,
                'requesting_division' => 'RLabZ',
                'required_by' => now()->addDays(5),
                'priority' => 'normal',
                'status' => 'Approved',
                'estimated_hours' => 6.0,
                'actual_hours_logged' => 7.5,
                'type_specific_fields' => json_encode(['project_relation_type' => 'erp']),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $extId = DB::table('design_tickets')->insertGetId([
                'ticket_number' => 'DSN-3D-2-' . random_int(100, 999),
                'work_type' => 'social_creative',
                'project_id' => null,
                'title' => 'External App Social',
                'requester_id' => $headId,
                'requesting_division' => 'External Client / Partner',
                'required_by' => now()->addDays(5),
                'priority' => 'normal',
                'status' => 'In Progress',
                'estimated_hours' => 3.0,
                'actual_hours_logged' => 1.5,
                'type_specific_fields' => json_encode([
                    'project_relation_type' => 'external',
                    'external_project_name' => 'External SaaS App',
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $genId = DB::table('design_tickets')->insertGetId([
                'ticket_number' => 'DSN-3D-3-' . random_int(100, 999),
                'work_type' => 'other',
                'project_id' => null,
                'title' => 'General Campus Banner',
                'requester_id' => $headId,
                'requesting_division' => 'Teaching & Academics',
                'required_by' => now()->addDays(5),
                'priority' => 'normal',
                'status' => 'New',
                'estimated_hours' => 2.0,
                'actual_hours_logged' => 0.0,
                'type_specific_fields' => json_encode([
                    'project_relation_type' => 'general',
                    'project_relation_notes' => 'Campus Open House',
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $noneId = DB::table('design_tickets')->insertGetId([
                'ticket_number' => 'DSN-3D-4-' . random_int(100, 999),
                'work_type' => 'poster',
                'project_id' => null,
                'title' => 'Unlinked Poster',
                'requester_id' => $headId,
                'requesting_division' => 'RLabZ',
                'required_by' => now()->addDays(5),
                'priority' => 'normal',
                'status' => 'New',
                'estimated_hours' => 0.0,
                'actual_hours_logged' => 0.0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $ticketIds = [$erpId, $extId, $genId, $noneId];

            $standaloneAssetId = DB::table('design_assets')->insertGetId([
                'title' => 'Standalone Unlinked Asset',
                'work_type' => 'poster',
                'division' => 'RLabZ',
                'brand_kit_name' => 'RLabZ Core Platform Brand Kit',
                'preview_url' => '/assets/RlabZ_Logo.png',
                'project_id' => null,
                'source_ticket_id' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // 1. Authorization of project details link: false for design_head, true for admin
            $headDetail = $this->withHeaders(['Authorization' => 'Bearer ' . $headToken])
                ->getJson("/api/design/tickets/{$erpId}")
                ->assertStatus(200);
            $this->assertEquals('erp', $headDetail->json('ticket.project_relation_type'));
            $this->assertEquals('Phase 3D Report ERP Project', $headDetail->json('ticket.project_title'));
            $this->assertFalse((bool) $headDetail->json('ticket.can_view_project'));

            $adminDetail = $this->withHeaders(['Authorization' => 'Bearer ' . $adminToken])
                ->getJson("/api/design/tickets/{$erpId}")
                ->assertStatus(200);
            $this->assertTrue((bool) $adminDetail->json('ticket.can_view_project'));

            // 2. Ticket filters by external / general / none / ERP project
            $extList = collect($this->withHeaders(['Authorization' => 'Bearer ' . $headToken])->getJson('/api/design/tickets?project_id=external')->assertStatus(200)->json('data'));
            $this->assertTrue($extList->contains(fn ($t) => (int) $t['id'] === $extId && $t['external_project_name'] === 'External SaaS App'));
            $this->assertFalse($extList->contains(fn ($t) => (int) $t['id'] === $erpId));

            // 3. Reports filtering by ERP project preserves cumulative actual_hours_logged (7.5h)
            $repErp = $this->withHeaders(['Authorization' => 'Bearer ' . $headToken])
                ->getJson("/api/design/reports?project_filter={$projectId}")
                ->assertStatus(200);
            $this->assertEquals(1, $repErp->json('projectSummary.totalRequests'));
            $this->assertEquals(1, $repErp->json('projectSummary.completedRequests'));
            $this->assertEquals(0, $repErp->json('projectSummary.pendingRequests'));
            $this->assertEquals(6.0, (float) $repErp->json('projectSummary.estimatedHours'));
            $this->assertEquals(7.5, (float) $repErp->json('projectSummary.actualLoggedHours'));

            // 4. Reports filtering by external
            $repExt = $this->withHeaders(['Authorization' => 'Bearer ' . $headToken])
                ->getJson('/api/design/reports?project_filter=external')
                ->assertStatus(200);
            $this->assertEquals(1, $repExt->json('projectSummary.totalRequests'));
            $this->assertEquals(1, $repExt->json('projectSummary.pendingRequests'));
            $this->assertEquals(1.5, (float) $repExt->json('projectSummary.actualLoggedHours'));

            // 5. Standalone asset does not receive artificial project_relation_type
            $assetsRes = collect($this->withHeaders(['Authorization' => 'Bearer ' . $headToken])->getJson('/api/design/assets')->assertStatus(200)->json('data'));
            $standalone = $assetsRes->firstWhere('id', $standaloneAssetId);
            $this->assertNotNull($standalone);
            $this->assertNull($standalone['project_relation_type']);
        } finally {
            if ($standaloneAssetId) {
                DB::table('design_assets')->where('id', $standaloneAssetId)->delete();
            }
            if (!empty($ticketIds)) {
                DB::table('design_tickets')->whereIn('id', $ticketIds)->delete();
            }
            DB::table('projects')->where('id', $projectId)->delete();
        }
    }

    public function test_user_wise_reporting_workload_and_scoped_designer_visibility(): void
    {
        [$designerAId, $designerAToken] = $this->createUserAndLogin('student', json_encode(['view-design']));
        [$designerBId] = $this->createUserAndLogin('student', json_encode(['view-design']));
        $headId = $this->userIds['design_head'];
        $headToken = $this->tokens['design_head'];

        DB::table('design_user_profiles')->insert([
            [
                'user_id' => $designerAId,
                'weekly_capacity_hours' => 15,
                'skill_tags' => json_encode(['poster']),
                'is_active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'user_id' => $designerBId,
                'weekly_capacity_hours' => 20,
                'skill_tags' => json_encode(['UI']),
                'is_active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $ticketIds = [];
        try {
            $t1 = DB::table('design_tickets')->insertGetId([
                'ticket_number' => 'DSN-USR-' . random_int(1000, 9999),
                'title' => 'Designer A Overdue Job',
                'work_type' => 'poster',
                'requesting_division' => 'Engineering',
                'required_by' => now()->subDays(2),
                'committed_delivery_date' => now()->subDays(1),
                'requester_id' => $headId,
                'assigned_to' => $designerAId,
                'status' => 'In Progress',
                'priority' => 'urgent',
                'estimated_hours' => 6.0,
                'actual_hours_logged' => 3.5,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $t2 = DB::table('design_tickets')->insertGetId([
                'ticket_number' => 'DSN-USR-' . random_int(1000, 9999),
                'title' => 'Designer B Completed Job',
                'work_type' => 'social_creative',
                'requesting_division' => 'Marketing',
                'required_by' => now()->addDays(18),
                'committed_delivery_date' => now()->addDays(20),
                'requester_id' => $headId,
                'assigned_to' => $designerBId,
                'status' => 'Approved',
                'priority' => 'normal',
                'estimated_hours' => 4.0,
                'actual_hours_logged' => 4.5,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $ticketIds = [$t1, $t2];

            // 1. Design Head gets user-wise report and can filter by individual designer
            $repRes = $this->withHeaders(['Authorization' => 'Bearer ' . $headToken])
                ->getJson("/api/design/reports?assigned_to={$designerAId}")
                ->assertStatus(200);
            $byUser = collect($repRes->json('byUser'));
            $rowA = $byUser->firstWhere('user_id', $designerAId);
            $this->assertNotNull($rowA);
            $this->assertEquals(1, $rowA['total_requests']);
            $this->assertEquals(1, $rowA['pending_requests']);
            $this->assertEquals(1, $rowA['overdue_requests']);
            $this->assertEquals(6.0, (float) $rowA['estimated_hours']);
            $this->assertEquals(3.5, (float) $rowA['actual_logged_hours']);
            $this->assertNull($byUser->firstWhere('user_id', $designerBId));

            // 2. Non-head designer cannot query another designer's report
            $this->withHeaders(['Authorization' => 'Bearer ' . $designerAToken])
                ->getJson("/api/design/reports?assigned_to={$designerBId}")
                ->assertStatus(403);

            // 3. Design Head sees assigned_requests & workload details; non-head only sees own assigned_requests
            $headUsers = collect($this->withHeaders(['Authorization' => 'Bearer ' . $headToken])->getJson('/api/design/users')->assertStatus(200)->json('data'));
            $headRowB = $headUsers->firstWhere('id', $designerBId);
            $this->assertCount(1, $headRowB['assigned_requests']);

            $desAUsers = collect($this->withHeaders(['Authorization' => 'Bearer ' . $designerAToken])->getJson('/api/design/users')->assertStatus(200)->json('data'));
            $desARowB = $desAUsers->firstWhere('id', $designerBId);
            $this->assertEmpty($desARowB['assigned_requests']);

            $headCap = collect($this->withHeaders(['Authorization' => 'Bearer ' . $headToken])->getJson('/api/design/team-capacity')->assertStatus(200)->json('team'));
            $capA = $headCap->firstWhere('user_id', $designerAId);
            $this->assertEquals(1, $capA['overdue_count']);
            $this->assertEquals(9.0, (float) $capA['available_capacity_hours']);

            // 4. Calendar supports >14 days (e.g. 30 days)
            $cal30 = $this->withHeaders(['Authorization' => 'Bearer ' . $headToken])
                ->getJson('/api/design/schedule/calendar?days=30')
                ->assertStatus(200);
            $this->assertEquals(30, $cal30->json('days'));
        } finally {
            if (!empty($ticketIds)) {
                DB::table('design_tickets')->whereIn('id', $ticketIds)->delete();
            }
            DB::table('design_user_profiles')->whereIn('user_id', [$designerAId, $designerBId])->delete();
        }
    }

    public function test_pending_approvals_queue_versions_transitions_and_authorization(): void
    {
        [$designer1Id, $designer1Token] = $this->createUserAndLogin('student', json_encode(['view-design']));
        [$designer2Id] = $this->createUserAndLogin('student', json_encode(['view-design']));
        $headId = $this->userIds['design_head'];
        $headToken = $this->tokens['design_head'];

        $projectId = DB::table('projects')->insertGetId([
            'title' => 'Approval Queue ERP Project',
            'client_name' => 'RLabZ Internal',
            'status' => 'in_progress',
            'created_by' => $headId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ticketIds = [];
        try {
            $t1 = DB::table('design_tickets')->insertGetId([
                'ticket_number' => 'DSN-APQ-' . random_int(1000, 9999),
                'title' => 'ERP Poster Pending Approval',
                'work_type' => 'poster',
                'requesting_division' => 'Engineering',
                'project_id' => $projectId,
                'required_by' => now()->addDays(5),
                'requester_id' => $headId,
                'assigned_to' => $designer1Id,
                'status' => 'Submitted',
                'priority' => 'urgent',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $t2 = DB::table('design_tickets')->insertGetId([
                'ticket_number' => 'DSN-APQ-' . random_int(1000, 9999),
                'title' => 'Standalone Banner In Review',
                'work_type' => 'social_creative',
                'requesting_division' => 'Marketing',
                'project_id' => null,
                'required_by' => now()->addDays(6),
                'requester_id' => $headId,
                'assigned_to' => $designer2Id,
                'status' => 'In Review',
                'priority' => 'high',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $ticketIds = [$t1, $t2];

            // Multiple versions on t1 (V1 superseded, V2 current)
            DB::table('design_versions')->insert([
                'ticket_id' => $t1,
                'version_number' => 1,
                'uploader_id' => $designer1Id,
                'file_url' => 'https://example.com/t1-v1.png',
                'file_name' => 't1-v1.png',
                'file_type' => 'image',
                'is_current' => false,
                'is_approved' => false,
                'created_at' => now()->subDay(),
                'updated_at' => now()->subDay(),
            ]);
            $v2Id = DB::table('design_versions')->insertGetId([
                'ticket_id' => $t1,
                'version_number' => 2,
                'uploader_id' => $designer1Id,
                'file_url' => 'https://example.com/t1-v2.png',
                'file_name' => 't1-v2.png',
                'file_type' => 'image',
                'is_current' => true,
                'is_approved' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $t2V1Id = DB::table('design_versions')->insertGetId([
                'ticket_id' => $t2,
                'version_number' => 1,
                'uploader_id' => $designer2Id,
                'file_url' => 'https://example.com/t2-v1.png',
                'file_name' => 't2-v1.png',
                'file_type' => 'image',
                'is_current' => true,
                'is_approved' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('design_tickets')->where('id', $t1)->update(['current_version_id' => $v2Id]);
            DB::table('design_tickets')->where('id', $t2)->update(['current_version_id' => $t2V1Id]);

            // 1. Tickets endpoint returns accurate version number, submission date, designer, and project linkage
            $list = collect($this->withHeaders(['Authorization' => 'Bearer ' . $headToken])
                ->getJson('/api/design/tickets')
                ->assertStatus(200)
                ->json('data'));

            $row1 = $list->firstWhere('id', $t1);
            $row2 = $list->firstWhere('id', $t2);
            $this->assertEquals(2, (int) $row1['current_version_number']);
            $this->assertEquals(2, (int) $row1['versions_count']);
            $this->assertNotEmpty($row1['current_version_submitted_at']);
            $this->assertEquals('Approval Queue ERP Project', $row1['project_title']);
            $this->assertEquals(1, (int) $row2['current_version_number']);
            $this->assertEquals('none', $row2['project_relation_type']);

            // 2. Non-Design Head (student) cannot approve or reject deliverables
            $this->withHeaders(['Authorization' => 'Bearer ' . $designer1Token])
                ->postJson("/api/design/tickets/{$t1}/approve")
                ->assertStatus(403);
            $this->withHeaders(['Authorization' => 'Bearer ' . $designer1Token])
                ->postJson("/api/design/tickets/{$t2}/reject", ['rejection_reason' => 'Unauthorized reject'])
                ->assertStatus(403);

            // 3. Approve t1 -> leaves Submitted/In Review queue; Reject t2 -> Revision -> leaves Submitted/In Review queue
            $this->withHeaders(['Authorization' => 'Bearer ' . $headToken])
                ->postJson("/api/design/tickets/{$t1}/approve")
                ->assertStatus(200);
            $this->withHeaders(['Authorization' => 'Bearer ' . $headToken])
                ->postJson("/api/design/tickets/{$t2}/reject", ['rejection_reason' => 'Adjust typography contrast'])
                ->assertStatus(200);

            $afterList = collect($this->withHeaders(['Authorization' => 'Bearer ' . $headToken])
                ->getJson('/api/design/tickets')
                ->assertStatus(200)
                ->json('data'));
            $pendingAfter = $afterList->filter(fn ($t) => in_array((int) $t['id'], $ticketIds, true) && in_array($t['status'], ['Submitted', 'In Review'], true));
            $this->assertCount(0, $pendingAfter);
        } finally {
            if (!empty($ticketIds)) {
                DB::table('design_assets')->whereIn('source_ticket_id', $ticketIds)->delete();
                DB::table('design_audit_logs')->whereIn('ticket_id', $ticketIds)->delete();
                DB::table('design_comments')->whereIn('ticket_id', $ticketIds)->delete();
                DB::table('design_versions')->whereIn('ticket_id', $ticketIds)->delete();
                DB::table('design_tickets')->whereIn('id', $ticketIds)->delete();
            }
            DB::table('projects')->where('id', $projectId)->delete();
        }
    }
}
