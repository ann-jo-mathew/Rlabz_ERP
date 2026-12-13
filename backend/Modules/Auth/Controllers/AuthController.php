<?php

namespace Modules\Auth\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class AuthController extends Controller
{
    /**
     * @route POST /api/auth/register
     */
    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:6',
            'role' => 'nullable|in:student',
            'phone' => 'nullable|string|max:20',
        ]);
        $validated['role'] = 'student';
        $validated['password'] = Hash::make($validated['password']);
        $validated['permissions'] = json_encode([]); // Default empty permissions
        
        $userId = DB::table('users')->insertGetId($validated);
        $user = DB::table('users')->where('id', $userId)->first();
        
        $token = $this->generateJwt($user);
        if ($user) {
            unset($user->password);
        }
        
        return response()->json([
            'message' => 'User registered successfully',
            'user' => $user
        ], 201);
    }

    /**
     * @route POST /api/auth/login
     */
    public function login(Request $request)
    {
        $email = $request->input('email');
        $password = $request->input('password');

        if (!is_string($email) || $email === '' || !str_contains($email, '@rajagiri.edu')) {
            $this->recordFailedLogin(
                $request,
                is_string($email) ? $email : '',
                'Login Failed - Invalid Domain',
                'Email must contain @rajagiri.edu.'
            );
            return response()->json(['error' => 'Email must contain @rajagiri.edu'], 401);
        }

        $user = DB::table('users')->where('email', $email)->first();

        if (!$user || !is_string($password) || !Hash::check($password, $user->password)) {
            $this->recordFailedLogin($request, $email, 'Login Failed - Invalid Credentials', 'Invalid credentials.', $user->id ?? null);
            return response()->json(['error' => 'Invalid email or password.'], 401);
        }

        if (isset($user->status) && $user->status === 'suspended') {
            $this->recordFailedLogin($request, $email, 'Login Failed - Account Suspended', 'Account is suspended.', $user->id ?? null);
            return response()->json(['error' => 'Account is suspended. Please contact administrator.'], 403);
        }

        $token = $this->generateJwt($user);

        // Record authentication login event in audit_logs table
        DB::table('audit_logs')->insert([
            'user_id' => $user->id,
            'action' => 'System Login',
            'description' => "User {$user->name} ({$user->role}) logged in successfully.",
            'created_at' => now()
        ]);

        if (($user->role ?? null) === 'student') {
            $this->ensureInitialNotificationsForStudent((int) $user->id);
        }

        return $this->respondWithToken($token, $user);
    }

    /**
     * Seed initial activity notifications once on student login when none exist yet,
     * keeping GET /api/student/notifications strictly read-only.
     */
    private function ensureInitialNotificationsForStudent(int $studentId): void
    {
        if (DB::table('notifications')->where('user_id', $studentId)->exists()) {
            return;
        }

        $initialNotifs = [];
        $seenMessages = [];

        $meetings = DB::table('meetings')
            ->join('meeting_participants', 'meetings.id', '=', 'meeting_participants.meeting_id')
            ->where('meeting_participants.user_id', $studentId)
            ->orderBy('meetings.scheduled_at', 'desc')
            ->limit(3)
            ->select('meetings.title', 'meetings.scheduled_at')
            ->get();

        foreach ($meetings as $m) {
            $schedDate = date('M d', strtotime($m->scheduled_at));
            $msg = "{$m->title} meeting scheduled for {$schedDate}";
            if (isset($seenMessages[$msg])) {
                continue;
            }
            $seenMessages[$msg] = true;
            $initialNotifs[] = [
                'user_id' => $studentId,
                'type' => 'meeting',
                'message' => $msg,
                'is_read' => false,
                'created_at' => now()->subHours(2),
                'updated_at' => now()->subHours(2),
            ];
        }

        $workLogs = DB::table('student_work_logs')
            ->join('project_student', 'project_student.id', '=', 'student_work_logs.project_student_id')
            ->where('project_student.student_id', $studentId)
            ->orderBy('student_work_logs.created_at', 'desc')
            ->limit(2)
            ->select('student_work_logs.work_date')
            ->get();

        foreach ($workLogs as $wl) {
            $logDate = date('M d', strtotime($wl->work_date));
            $msg = "Daily Work Log for {$logDate} successfully submitted";
            if (isset($seenMessages[$msg])) {
                continue;
            }
            $seenMessages[$msg] = true;
            $initialNotifs[] = [
                'user_id' => $studentId,
                'type' => 'work_log',
                'message' => $msg,
                'is_read' => false,
                'created_at' => now()->subDays(1),
                'updated_at' => now()->subDays(1),
            ];
        }

        $projectIds = DB::table('project_student')
            ->where('student_id', $studentId)
            ->pluck('project_id');

        if ($projectIds->isNotEmpty()) {
            $repos = DB::table('github_repositories')
                ->join('projects', 'projects.id', '=', 'github_repositories.project_id')
                ->whereIn('github_repositories.project_id', $projectIds)
                ->select('projects.title')
                ->limit(2)
                ->get();

            foreach ($repos as $r) {
                $msg = "GitHub repository URL updated for {$r->title}";
                if (isset($seenMessages[$msg])) {
                    continue;
                }
                $seenMessages[$msg] = true;
                $initialNotifs[] = [
                    'user_id' => $studentId,
                    'type' => 'github',
                    'message' => $msg,
                    'is_read' => false,
                    'created_at' => now()->subDays(2),
                    'updated_at' => now()->subDays(2),
                ];
            }
        }

        if (!empty($initialNotifs)) {
            DB::table('notifications')->insert($initialNotifs);
        }
    }

    /**
     * Audit a failed login without ever failing the login request itself.
     *
     * audit_logs.user_id is NOT NULL with a foreign key to users, so a row can
     * only be written when the attempt matches a real user (e.g. wrong
     * password). Attempts with no matching user (unknown or non-@rajagiri.edu
     * email) go to the application log instead — never a made-up user id.
     * The password is never logged.
     */
    private function recordFailedLogin(Request $request, string $email, string $action, string $reason, ?int $userId = null): void
    {
        $description = "Failed login attempt for '{$email}'. {$reason}";

        if ($userId === null) {
            Log::notice($action, ['email' => $email, 'ip' => $request->ip()]);
            return;
        }

        try {
            DB::table('audit_logs')->insert([
                'user_id' => $userId,
                'action' => $action,
                'description' => $description,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Could not write failed-login audit row', ['email' => $email, 'error' => $e->getMessage()]);
        }
    }

    /**
     * @route POST /api/auth/logout
     */
    public function logout()
    {
        return response()->json(['message' => 'Successfully logged out']);
    }

    /**
     * @route POST /api/auth/refresh
     */
    public function refresh()
    {
        // JWT Refresh could be implemented here
        return response()->json(['error' => 'Not implemented'], 501);
    }

    /**
     * Helper to format token response.
     */
    protected function respondWithToken($token, $user)
    {
        // Compute frontend-specific UI elements based on role
        $role = $user->role ?? 'student';
        
        $defaultRoutes = [
            'admin' => '/admin',
            'director' => '/director',
            'developer' => '/developer',
            'coordinator' => '/coordinator',
            'finance' => '/finance',
            'faculty' => '/faculty',
            'student' => '/student',
            'design_head' => '/design',
        ];
        
        // Derive authorized modules dynamically from role & granular permissions
        $userPermissions = is_string($user->permissions) ? (json_decode($user->permissions, true) ?: []) : ($user->permissions ?? []);
        if (!is_array($userPermissions)) {
            $userPermissions = [];
        }
        $userPermissions = array_values(array_filter($userPermissions, function ($perm) use ($role) {
            if ($perm === 'view-student') return $role === 'student';
            if ($perm === 'view-faculty') return $role === 'faculty';
            return true;
        }));

        $derivedModules = ['profile']; // Everyone gets profile/security

        // Map granular permissions to modules
        $permModuleMap = [
            'view-dashboard' => ['director', 'developer'],
            'view-coordinator' => ['coordinator'],
            'view-faculty' => ['faculty'],
            'view-student' => ['student'],
            'view-finance' => ['finance'],
            'view-finance-readonly' => ['finance'],
            'view-projects' => ['project'],
            'project.view_global' => ['project'],
            'project.view_assigned' => ['project'],
            'project.history.view' => ['project'],
            'project.team.view' => ['project'],
            'project.task.update' => ['project'],
            'view-design' => ['design'],
            'view-github' => ['github'],
            'view-communication' => ['communication'],
            'view-certificates' => ['certificates'],
            'view-certificates-read' => ['certificates'],
            'view-audit-notifications' => ['audit-notifications'],
            'system.admin' => ['admin', 'project'],
            'admin.manage_users' => ['admin'],
            'admin.manage_permissions' => ['admin'],
        ];

        foreach ($userPermissions as $p) {
            if (isset($permModuleMap[$p])) {
                foreach ($permModuleMap[$p] as $modName) {
                    $derivedModules[] = $modName;
                }
            }
        }

        // Always allow admin module if role is admin
        if ($role === 'admin') {
            $derivedModules[] = 'admin';
            $derivedModules[] = 'project';
        }

        $derivedModules = array_values(array_unique($derivedModules));

        // Determine an accessible default route for this user based on their allowed modules
        $defaultRoute = $defaultRoutes[$role] ?? '/student';
        
        // Check if the role default route module is accessible
        $roleToModuleMap = [
            'admin' => 'admin',
            'director' => 'director',
            'developer' => 'developer',
            'coordinator' => 'coordinator',
            'finance' => 'finance',
            'faculty' => 'faculty',
            'student' => 'student',
            'design_head' => 'design',
        ];
        $expectedModule = $roleToModuleMap[$role] ?? null;

        if ($expectedModule && !in_array($expectedModule, $derivedModules)) {
            // Find the first module they DO have access to
            $modulePathMap = [
                'director' => '/director',
                'developer' => '/developer',
                'coordinator' => '/coordinator',
                'faculty' => '/faculty',
                'finance' => '/finance',
                'student' => '/student',
                'project' => '/projects',
                'design' => '/design',
                'github' => '/github',
                'certificates' => '/certificates',
                'communication' => '/communication',
                'audit-notifications' => '/audit-notifications',
                'admin' => '/admin',
            ];
            $foundFallback = null;
            foreach ($derivedModules as $mod) {
                if ($mod !== 'profile' && isset($modulePathMap[$mod])) {
                    $foundFallback = $modulePathMap[$mod];
                    break;
                }
            }
            $defaultRoute = $foundFallback ?: '/profile';
        }

        // Convert stdClass to array for mutation if using DB facade
        $userArray = (array) $user;
        unset($userArray['password']);
        $userArray['defaultRoute'] = $defaultRoute;
        $userArray['modules'] = $derivedModules;
        $userArray['permissions'] = $userPermissions;

        if ($role === 'student') {
            $profile = DB::table('student_profiles')->where('student_id', $user->id)->first();
            if ($profile) {
                $userArray['designation'] = $profile->designation ? ucfirst($profile->designation) : 'Nova';
                $userArray['course'] = $profile->course ?? 'MCA';
                $userArray['batch'] = $profile->batch ?? '2025-2027';
                $userArray['semester'] = $profile->semester ?? 3;
                $sem = $profile->semester ?? 3;
                $suffix = ($sem == 1) ? 'st' : (($sem == 2) ? 'nd' : (($sem == 3) ? 'rd' : 'th'));
                $yearNum = (int)ceil($sem / 2);
                $yearSuffix = ($yearNum == 1) ? 'st' : (($yearNum == 2) ? 'nd' : (($yearNum == 3) ? 'rd' : 'th'));
                $userArray['semester_text'] = "{$yearNum}{$yearSuffix} Year / {$sem}{$suffix} Semester";
                $userArray['department'] = 'Computer Applications';
            }
        }

        // Check active Design Team membership or explicit Design permissions
        $hasDesignAccess = false;
        $permList = is_array($userPermissions) ? $userPermissions : [];
        if ($role === 'design_head' || in_array('view-design', $permList, true)) {
            $hasDesignAccess = true;
        } else {
            $hasDesignAccess = DB::table('design_user_profiles')
                ->where('user_id', $user->id)
                ->where('is_active', 1)
                ->exists();
        }
        $userArray['has_design_access'] = $hasDesignAccess;

        return response()->json([
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => 86400 * 30,
            'user' => $userArray
        ]);
    }

    private function base64UrlEncode($data)
    {
        return str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($data));
    }

    private function generateJwt($user)
    {
        $permissions = is_string($user->permissions) ? json_decode($user->permissions, true) : ($user->permissions ?? []);

        $header = json_encode(['typ' => 'JWT', 'alg' => 'HS256']);
        $payload = json_encode([
            'sub' => $user->id,
            'email' => $user->email,
            'role' => $user->role,
            'status' => $user->status ?? 'active',
            'permissions' => $permissions,
            'exp' => time() + 86400 * 30
        ]);

        $base64UrlHeader = $this->base64UrlEncode($header);
        $base64UrlPayload = $this->base64UrlEncode($payload);

        $signature = hash_hmac('sha256', $base64UrlHeader . "." . $base64UrlPayload, config('app.key'), true);
        $base64UrlSignature = $this->base64UrlEncode($signature);

        return $base64UrlHeader . "." . $base64UrlPayload . "." . $base64UrlSignature;
    }

    public function searchUsers(Request $request)
    {
        $role = $request->query('role');
        $search = $request->query('search');

        $query = DB::table('users');

        if ($role) {
            $query->where('role', $role);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%' . $search . '%')
                  ->orWhere('email', 'like', '%' . $search . '%');
            });
        }

        $users = $query->select('id', 'name', 'email', 'role')->take(10)->get()->map(function ($u) {
            $activeProjects = [];
            if ($u->role === 'faculty') {
                $queryProj = DB::table('projects')
                    ->where(function($q) use ($u) {
                        if (Schema::hasColumn('projects', 'faculty_id')) {
                            $q->where('faculty_id', $u->id);
                        }
                        $q->orWhereIn('id', function($sub) use ($u) {
                            $sub->select('project_id')->from('project_faculty')->where('faculty_id', $u->id);
                        });
                    })
                    ->whereIn('status', ['in_progress', 'accepted', 'active'])
                    ->select('id', 'title', 'status', 'project_type')
                    ->distinct();

                $activeProjects = $queryProj->get()
                    ->map(function($p) {
                        return [
                            'id' => $p->id,
                            'title' => $p->title,
                            'status' => $p->status,
                            'type' => $p->project_type ?? 'Web Application'
                        ];
                    })
                    ->toArray();
            }
            return [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->role,
                'active_projects_count' => count($activeProjects),
                'active_projects' => $activeProjects
            ];
        });

        return response()->json([
            'status' => 'success',
            'data' => $users
        ]);
    }

    public function getProfile(Request $request)
    {
        $userId = $request->auth_user['sub'] ?? null;
        if (!$userId) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $user = DB::table('users')->where('id', $userId)->first();
        if (!$user) {
            return response()->json(['error' => 'User not found'], 404);
        }

        $userArray = (array) $user;
        unset($userArray['password']);
        $rawPerms = is_string($user->permissions) ? json_decode($user->permissions, true) : ($user->permissions ?? []);
        $userArray['permissions'] = array_values(array_filter(is_array($rawPerms) ? $rawPerms : [], function ($perm) use ($user) {
            if ($perm === 'view-student') return $user->role === 'student';
            if ($perm === 'view-faculty') return $user->role === 'faculty';
            return true;
        }));

        // Retrieve teams / projects (finance head oversees finances across all projects, so no team assignment)
        $projects = [];
        if ($user->role !== 'finance') {
            $projects = DB::table('projects')
                ->where('created_by', $userId)
                ->orWhereIn('id', function ($q) use ($userId) {
                    $q->select('project_id')->from('project_student')->where('student_id', $userId);
                })
                ->orWhereIn('id', function ($q) use ($userId) {
                    $q->select('project_id')->from('project_faculty')->where('faculty_id', $userId);
                })
                ->select('id', 'title', 'project_type', 'status')
                ->take(8)
                ->get();

            // If user is admin/director/design_head/coordinator without direct assignment, show top active projects
            if ($projects->isEmpty()) {
                $projects = DB::table('projects')->select('id', 'title', 'project_type', 'status')->take(4)->get();
            }
        }

        // Student metadata if applicable
        if ($user->role === 'student') {
            $studentProf = DB::table('student_profiles')->where('student_id', $userId)->first();
            if ($studentProf) {
                $userArray['course'] = $studentProf->course ?? 'MCA';
                $userArray['batch'] = $studentProf->batch ?? '2025-2027';
                $userArray['semester'] = $studentProf->semester ?? 3;
                $userArray['designation'] = $studentProf->designation ? ucfirst($studentProf->designation) : 'Nova';
            }
        }

        // Faculty metadata if applicable
        if ($user->role === 'faculty') {
            $facProf = DB::table('faculty_profiles')->where('faculty_id', $userId)->first();
            if ($facProf) {
                $userArray['department'] = $facProf->department ?? 'Computer Applications';
                $userArray['designation'] = $facProf->designation ?? 'Faculty Member';
            }
        }

        // Include fresh derived modules
        $permModuleMap = [
            'view-dashboard' => ['director', 'developer'],
            'view-coordinator' => ['coordinator'],
            'view-faculty' => ['faculty'],
            'view-student' => ['student'],
            'view-finance' => ['finance'],
            'view-finance-readonly' => ['finance'],
            'view-projects' => ['project'],
            'project.view_global' => ['project'],
            'project.view_assigned' => ['project'],
            'project.history.view' => ['project'],
            'project.team.view' => ['project'],
            'project.task.update' => ['project'],
            'view-design' => ['design'],
            'view-github' => ['github'],
            'view-communication' => ['communication'],
            'view-certificates' => ['certificates'],
            'view-certificates-read' => ['certificates'],
            'view-audit-notifications' => ['audit-notifications'],
            'system.admin' => ['admin', 'project'],
            'admin.manage_users' => ['admin'],
            'admin.manage_permissions' => ['admin'],
        ];

        $derivedModules = ['profile'];
        foreach ($userArray['permissions'] as $p) {
            if (isset($permModuleMap[$p])) {
                foreach ($permModuleMap[$p] as $modName) {
                    $derivedModules[] = $modName;
                }
            }
        }
        if ($user->role === 'admin') {
            $derivedModules[] = 'admin';
            $derivedModules[] = 'project';
        }
        $userArray['modules'] = array_values(array_unique($derivedModules));

        $defaultRoutes = [
            'admin' => '/admin',
            'director' => '/director',
            'developer' => '/developer',
            'coordinator' => '/coordinator',
            'finance' => '/finance',
            'faculty' => '/faculty',
            'student' => '/student',
            'design_head' => '/design',
        ];
        $roleToModuleMap = [
            'admin' => 'admin',
            'director' => 'director',
            'developer' => 'developer',
            'coordinator' => 'coordinator',
            'finance' => 'finance',
            'faculty' => 'faculty',
            'student' => 'student',
            'design_head' => 'design',
        ];
        $defaultRoute = $defaultRoutes[$user->role] ?? '/student';
        $expectedModule = $roleToModuleMap[$user->role] ?? null;
        if ($expectedModule && !in_array($expectedModule, $userArray['modules'])) {
            $modulePathMap = [
                'director' => '/director',
                'developer' => '/developer',
                'coordinator' => '/coordinator',
                'faculty' => '/faculty',
                'finance' => '/finance',
                'student' => '/student',
                'project' => '/projects',
                'design' => '/design',
                'github' => '/github',
                'certificates' => '/certificates',
                'communication' => '/communication',
                'audit-notifications' => '/audit-notifications',
                'admin' => '/admin',
            ];
            $foundFallback = null;
            foreach ($userArray['modules'] as $mod) {
                if ($mod !== 'profile' && isset($modulePathMap[$mod])) {
                    $foundFallback = $modulePathMap[$mod];
                    break;
                }
            }
            $defaultRoute = $foundFallback ?: '/profile';
        }
        $userArray['defaultRoute'] = $defaultRoute;

        $hasDesignAccess = false;
        $profilePerms = is_array($userArray['permissions']) ? $userArray['permissions'] : [];
        if ($user->role === 'design_head' || in_array('view-design', $profilePerms, true)) {
            $hasDesignAccess = true;
        } else {
            $hasDesignAccess = DB::table('design_user_profiles')
                ->where('user_id', $user->id)
                ->where('is_active', 1)
                ->exists();
        }
        $userArray['has_design_access'] = $hasDesignAccess;

        return response()->json([
            'status' => 'success',
            'user' => $userArray,
            'teams' => $projects,
        ]);
    }

    public function updateProfile(Request $request)
    {
        $userId = $request->auth_user['sub'] ?? null;
        if (!$userId) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'phone' => 'nullable|string|max:20',
            'bio' => 'nullable|string|max:1000',
            'location' => 'nullable|string|max:150',
            'department' => 'nullable|string|max:150',
            'photo_url' => 'nullable|string|max:500',
        ]);

        $updateData = [
            'name' => $validated['name'],
            'phone' => $validated['phone'] ?? null,
            'updated_at' => now(),
        ];

        $updateData['bio'] = $validated['bio'] ?? null;
        $updateData['location'] = $validated['location'] ?? 'Kochi, India';
        $updateData['department'] = $validated['department'] ?? null;
        
        if (array_key_exists('photo_url', $validated)) {
            $photo = $validated['photo_url'] ?? null;
            $cleanPhoto = (!empty($photo) && is_string($photo)) ? trim($photo) : null;
            $updateData['profile_photo_path'] = $cleanPhoto;
        }

        DB::table('users')->where('id', $userId)->update($updateData);

        DB::table('audit_logs')->insert([
            'user_id' => $userId,
            'action' => 'Profile Updated',
            'description' => "User {$validated['name']} updated personal profile details.",
            'created_at' => now(),
        ]);

        $user = DB::table('users')->where('id', $userId)->first();
        $userArray = (array) $user;
        unset($userArray['password']);
        $rawPerms = is_string($user->permissions) ? json_decode($user->permissions, true) : ($user->permissions ?? []);
        $userArray['permissions'] = array_values(array_filter(is_array($rawPerms) ? $rawPerms : [], function ($perm) use ($user) {
            if ($perm === 'view-student') return $user->role === 'student';
            if ($perm === 'view-faculty') return $user->role === 'faculty';
            return true;
        }));

        return response()->json([
            'status' => 'success',
            'message' => 'Profile updated successfully',
            'user' => $userArray,
        ]);
    }

    public function changePassword(Request $request)
    {
        $userId = $request->auth_user['sub'] ?? null;
        if (!$userId) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:8|different:current_password',
            'confirm_password' => 'required|same:new_password',
        ]);

        $user = DB::table('users')->where('id', $userId)->first();
        if (!$user) {
            return response()->json(['error' => 'User not found'], 404);
        }

        if (!Hash::check($request->current_password, $user->password)) {
            return response()->json(['error' => 'Current password does not match.'], 422);
        }

        DB::table('users')->where('id', $userId)->update([
            'password' => Hash::make($request->new_password),
            'updated_at' => now(),
        ]);

        DB::table('audit_logs')->insert([
            'user_id' => $userId,
            'action' => 'Password Changed',
            'description' => "User {$user->name} securely changed account password.",
            'created_at' => now(),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Password changed successfully.'
        ]);
    }
}

