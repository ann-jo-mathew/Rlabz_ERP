<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminAuthorizationTest extends TestCase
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

    private function createUserAndLogin(string $role, ?array $permissions = null, string $status = 'active'): array
    {
        $email = 'admin_auth_' . uniqid('', true) . '@rajagiri.edu';
        $password = 'Secret123!';

        $userId = DB::table('users')->insertGetId([
            'name' => 'Admin Auth ' . ucfirst($role),
            'email' => $email,
            'password' => Hash::make($password),
            'role' => $role,
            'permissions' => $permissions === null ? null : json_encode($permissions),
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $token = null;
        if ($status === 'active') {
            $response = $this->postJson('/api/auth/login', [
                'email' => $email,
                'password' => $password,
            ]);
            $response->assertStatus(200);
            $token = $response->json('access_token');
        }

        return [$userId, $token, $email];
    }

    public function test_unauthenticated_admin_endpoints_return_401(): void
    {
        $this->getJson('/api/admin/users')->assertStatus(401);
        $this->postJson('/api/admin/users', [])->assertStatus(401);
    }

    public function test_non_admin_roles_cannot_access_admin_user_management(): void
    {
        [$targetId] = $this->createUserAndLogin('student', null);

        foreach (['student', 'faculty', 'coordinator', 'developer'] as $role) {
            [, $token] = $this->createUserAndLogin($role, null);

            $this->withHeader('Authorization', 'Bearer ' . $token)
                ->getJson('/api/admin/users')
                ->assertStatus(403);

            $this->withHeader('Authorization', 'Bearer ' . $token)
                ->postJson('/api/admin/users', [
                    'name' => 'Escalated User',
                    'email' => 'escalated_' . uniqid() . '@rajagiri.edu',
                    'password' => 'Secret123!',
                    'role' => 'admin',
                ])
                ->assertStatus(403);

            $this->withHeader('Authorization', 'Bearer ' . $token)
                ->putJson('/api/admin/users/' . $targetId . '/permissions', [
                    'permissions' => ['system.admin'],
                ])
                ->assertStatus(403);

            $this->withHeader('Authorization', 'Bearer ' . $token)
                ->putJson('/api/admin/users/' . $targetId . '/status', [
                    'status' => 'suspended',
                ])
                ->assertStatus(403);

            $this->withHeader('Authorization', 'Bearer ' . $token)
                ->postJson('/api/admin/users/' . $targetId . '/reset-password', [
                    'password' => 'NewSecret123!',
                ])
                ->assertStatus(403);

            $this->withHeader('Authorization', 'Bearer ' . $token)
                ->deleteJson('/api/admin/users/' . $targetId)
                ->assertStatus(403);
        }
    }

    public function test_admin_with_explicit_empty_permissions_is_denied_and_null_uses_defaults(): void
    {
        [, $revokedAdminToken] = $this->createUserAndLogin('admin', []);
        [, $defaultAdminToken] = $this->createUserAndLogin('admin', null);

        $this->withHeader('Authorization', 'Bearer ' . $revokedAdminToken)
            ->getJson('/api/admin/users')
            ->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer ' . $revokedAdminToken)
            ->postJson('/api/admin/users', [
                'name' => 'Should Fail',
                'email' => 'fail_' . uniqid() . '@rajagiri.edu',
                'password' => 'Secret123!',
                'role' => 'student',
            ])
            ->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer ' . $defaultAdminToken)
            ->getJson('/api/admin/users')
            ->assertStatus(200);
    }

    public function test_public_registration_cannot_escalate_role_or_permissions(): void
    {
        $blockedEmail = 'reg_admin_' . uniqid('', true) . '@rajagiri.edu';
        $this->postJson('/api/auth/register', [
            'name' => 'Public Admin Attempt',
            'email' => $blockedEmail,
            'password' => 'Secret123!',
            'password_confirmation' => 'Secret123!',
            'role' => 'admin',
            'permissions' => ['system.admin', 'admin.manage_users'],
        ])->assertStatus(422);

        $this->assertNull(DB::table('users')->where('email', $blockedEmail)->first());

        $email = 'reg_test_' . uniqid('', true) . '@rajagiri.edu';
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Public Registrant',
            'email' => $email,
            'password' => 'Secret123!',
            'password_confirmation' => 'Secret123!',
            'role' => 'student',
            'permissions' => ['system.admin', 'admin.manage_users'],
        ]);

        $response->assertStatus(201);

        $user = DB::table('users')->where('email', $email)->first();
        $this->assertNotNull($user);
        $this->assertSame('student', $user->role);
        $this->assertSame([], json_decode($user->permissions, true));
    }

    public function test_last_active_admin_cannot_be_demoted_suspended_or_deleted(): void
    {
        // Suspend all existing active admins inside this rolled-back transaction
        DB::table('users')->where('role', 'admin')->update(['status' => 'suspended']);

        [$lastAdminId, $lastAdminToken, $lastAdminEmail] = $this->createUserAndLogin('admin', ['system.admin']);
        // Also create a second user with admin.manage_users (non-admin role) to test delete guard
        [, $managerToken] = $this->createUserAndLogin('coordinator', ['admin.manage_users']);

        // Cannot demote last active admin
        $this->withHeader('Authorization', 'Bearer ' . $lastAdminToken)
            ->putJson('/api/admin/users/' . $lastAdminId, [
                'name' => 'Still Admin',
                'email' => $lastAdminEmail,
                'role' => 'faculty',
                'status' => 'active',
            ])
            ->assertStatus(422);

        // Cannot suspend last active admin via updateStatus
        $this->withHeader('Authorization', 'Bearer ' . $lastAdminToken)
            ->putJson('/api/admin/users/' . $lastAdminId . '/status', [
                'status' => 'suspended',
            ])
            ->assertStatus(422);

        // Cannot delete last active admin even when suspended admins exist
        $this->withHeader('Authorization', 'Bearer ' . $managerToken)
            ->deleteJson('/api/admin/users/' . $lastAdminId)
            ->assertStatus(422);
    }

    public function test_suspended_or_deleted_user_jwt_is_immediately_rejected(): void
    {
        [, $adminToken] = $this->createUserAndLogin('admin', ['system.admin', 'admin.manage_users']);
        [$userId, $userToken] = $this->createUserAndLogin('student', null);

        // Active user succeeds
        $this->withHeader('Authorization', 'Bearer ' . $userToken)
            ->getJson('/api/certificates/mine')
            ->assertStatus(200);

        // Admin suspends user -> existing JWT immediately gets 403
        $this->withHeader('Authorization', 'Bearer ' . $adminToken)
            ->putJson('/api/admin/users/' . $userId . '/status', [
                'status' => 'suspended',
            ])
            ->assertStatus(200);

        $this->withHeader('Authorization', 'Bearer ' . $userToken)
            ->getJson('/api/certificates/mine')
            ->assertStatus(403);

        // Admin deletes user -> existing JWT immediately gets 401
        $this->withHeader('Authorization', 'Bearer ' . $adminToken)
            ->deleteJson('/api/admin/users/' . $userId)
            ->assertStatus(200);

        $this->withHeader('Authorization', 'Bearer ' . $userToken)
            ->getJson('/api/certificates/mine')
            ->assertStatus(401);
    }

    public function test_admin_manage_users_cannot_manage_permissions_or_create_or_promote_admins(): void
    {
        [, $userManagerToken] = $this->createUserAndLogin('coordinator', ['admin.manage_users']);
        [$targetId, , $targetEmail] = $this->createUserAndLogin('student', null);

        // Denied permission catalog & permission updates
        $this->withHeader('Authorization', 'Bearer ' . $userManagerToken)
            ->getJson('/api/admin/permissions-catalog')
            ->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer ' . $userManagerToken)
            ->putJson('/api/admin/users/' . $targetId . '/permissions', [
                'permissions' => ['system.admin'],
            ])
            ->assertStatus(403);

        // Denied creating admin account
        $this->withHeader('Authorization', 'Bearer ' . $userManagerToken)
            ->postJson('/api/admin/users', [
                'name' => 'Unauthorized Admin',
                'email' => 'unauth_admin_' . uniqid() . '@rajagiri.edu',
                'password' => 'Secret123!',
                'role' => 'admin',
            ])
            ->assertStatus(403);

        // Denied assigning custom permissions / system.admin in store()
        $this->withHeader('Authorization', 'Bearer ' . $userManagerToken)
            ->postJson('/api/admin/users', [
                'name' => 'Custom Perms User',
                'email' => 'custom_perms_' . uniqid() . '@rajagiri.edu',
                'password' => 'Secret123!',
                'role' => 'student',
                'permissions' => ['system.admin'],
            ])
            ->assertStatus(403);

        // Denied promoting existing user to admin
        $this->withHeader('Authorization', 'Bearer ' . $userManagerToken)
            ->putJson('/api/admin/users/' . $targetId, [
                'name' => 'Promoted Admin',
                'email' => $targetEmail,
                'role' => 'admin',
                'status' => 'active',
            ])
            ->assertStatus(403);

        // Allowed to create a non-admin user with default permissions
        $this->withHeader('Authorization', 'Bearer ' . $userManagerToken)
            ->postJson('/api/admin/users', [
                'name' => 'Legit Student',
                'email' => 'legit_student_' . uniqid() . '@rajagiri.edu',
                'password' => 'Secret123!',
                'role' => 'student',
            ])
            ->assertStatus(201);
    }

    public function test_admin_manage_permissions_cannot_manage_users_or_grant_system_admin(): void
    {
        [, $permManagerToken] = $this->createUserAndLogin('coordinator', ['admin.manage_permissions']);
        [$targetId, , $targetEmail] = $this->createUserAndLogin('student', null);

        // Allowed to view permissions catalog and update non-system.admin permissions
        $this->withHeader('Authorization', 'Bearer ' . $permManagerToken)
            ->getJson('/api/admin/permissions-catalog')
            ->assertStatus(200);

        $this->withHeader('Authorization', 'Bearer ' . $permManagerToken)
            ->putJson('/api/admin/users/' . $targetId . '/permissions', [
                'permissions' => ['view-student', 'view-projects'],
            ])
            ->assertStatus(200);

        // Denied granting system.admin
        $this->withHeader('Authorization', 'Bearer ' . $permManagerToken)
            ->putJson('/api/admin/users/' . $targetId . '/permissions', [
                'permissions' => ['system.admin'],
            ])
            ->assertStatus(403);

        // Denied user CRUD, password reset, status change, and deletion
        $this->withHeader('Authorization', 'Bearer ' . $permManagerToken)
            ->postJson('/api/admin/users', [
                'name' => 'Blocked User',
                'email' => 'blocked_user_' . uniqid() . '@rajagiri.edu',
                'password' => 'Secret123!',
                'role' => 'student',
            ])
            ->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer ' . $permManagerToken)
            ->putJson('/api/admin/users/' . $targetId, [
                'name' => 'Updated Name',
                'email' => $targetEmail,
                'role' => 'student',
                'status' => 'active',
            ])
            ->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer ' . $permManagerToken)
            ->postJson('/api/admin/users/' . $targetId . '/reset-password', [
                'password' => 'NewSecret123!',
            ])
            ->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer ' . $permManagerToken)
            ->putJson('/api/admin/users/' . $targetId . '/status', [
                'status' => 'suspended',
            ])
            ->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer ' . $permManagerToken)
            ->deleteJson('/api/admin/users/' . $targetId)
            ->assertStatus(403);
    }

    public function test_system_admin_can_perform_both_user_and_permission_management(): void
    {
        [, $sysAdminToken] = $this->createUserAndLogin('admin', ['system.admin']);

        $newAdminEmail = 'sys_created_admin_' . uniqid() . '@rajagiri.edu';
        $createRes = $this->withHeader('Authorization', 'Bearer ' . $sysAdminToken)
            ->postJson('/api/admin/users', [
                'name' => 'Created Admin',
                'email' => $newAdminEmail,
                'password' => 'Secret123!',
                'role' => 'admin',
                'permissions' => ['system.admin', 'admin.manage_users'],
            ])
            ->assertStatus(201);

        $newAdminId = $createRes->json('user.id');

        $this->withHeader('Authorization', 'Bearer ' . $sysAdminToken)
            ->getJson('/api/admin/permissions-catalog')
            ->assertStatus(200);

        $this->withHeader('Authorization', 'Bearer ' . $sysAdminToken)
            ->putJson('/api/admin/users/' . $newAdminId . '/permissions', [
                'permissions' => ['system.admin', 'admin.manage_users', 'admin.manage_permissions'],
            ])
            ->assertStatus(200);
    }
}
