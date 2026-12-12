<?php

namespace Modules\Project\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Coordinator\Models\ClientRequirement;
use Modules\Coordinator\Models\ProjectClosure;
use Modules\Coordinator\Models\RequirementChange;
use Modules\Project\Models\Project;

class ProjectController extends Controller
{
    private function checkPermission(Request $request, $permission)
    {
        $user = $request->input('auth_user');
        $role = strtolower((string) ($user['role'] ?? ''));

        if ($role === 'director' && in_array($permission, ['project.create', 'project.close'], true)) {
            abort(403, 'Forbidden: Director has read-only access to projects');
        }

        $permissionsConfigured = is_array($user) && array_key_exists('permissions_configured', $user)
            ? (bool) $user['permissions_configured']
            : (is_array($user) && array_key_exists('permissions', $user) && $user['permissions'] !== null);

        if (!$permissionsConfigured) {
            if (in_array($permission, ['project.create', 'project.close'], true) && in_array($role, ['developer', 'coordinator', 'admin'], true)) {
                return;
            }
            if ($role === 'admin') {
                return;
            }
            abort(403, 'Forbidden: Missing permission ' . $permission);
        }

        $permissions = $user['permissions'] ?? [];
        if (!is_array($permissions)) {
            abort(403, 'Forbidden: Missing permission ' . $permission);
        }

        if (in_array('system.admin', $permissions, true)) {
            return;
        }

        if (!in_array($permission, $permissions, true)) {
            abort(403, 'Forbidden: Missing permission ' . $permission);
        }
    }

    private function getUserId(Request $request)
    {
        $user = $request->input('auth_user');
        $sub = is_array($user) ? ($user['sub'] ?? null) : null;
        return ($sub !== null && (int) $sub > 0) ? (int) $sub : null;
    }

    private function canAccessProject(array $user, int $projectId): bool
    {
        $role = strtolower((string) ($user['role'] ?? ''));
        $permissions = is_array($user['permissions'] ?? null) ? $user['permissions'] : [];
        $permissionsConfigured = array_key_exists('permissions_configured', $user)
            ? (bool) $user['permissions_configured']
            : (array_key_exists('permissions', $user) && $user['permissions'] !== null);

        if ($permissionsConfigured) {
            if (in_array('system.admin', $permissions, true) || in_array('project.view_global', $permissions, true)) {
                return true;
            }
            if (!in_array('project.view_assigned', $permissions, true) && !in_array('view-projects', $permissions, true)) {
                return false;
            }
        } else {
            if (in_array($role, ['director', 'coordinator', 'developer', 'admin'], true)) {
                return true;
            }
            if (!in_array($role, ['faculty', 'student'], true)) {
                return false;
            }
        }

        if (in_array($role, ['director', 'coordinator', 'developer', 'admin'], true)) {
            return true;
        }

        $userId = $user['sub'] ?? ($user['id'] ?? null);
        if (!$userId) {
            return false;
        }

        if ($role === 'faculty') {
            return DB::table('project_faculty')
                ->where('project_id', $projectId)
                ->where('faculty_id', $userId)
                ->exists();
        }

        if ($role === 'student') {
            $inProject = DB::table('project_student')
                ->where('project_id', $projectId)
                ->where('student_id', $userId)
                ->exists();

            if ($inProject) {
                return true;
            }

            return DB::table('module_student')
                ->join('modules', 'modules.id', '=', 'module_student.module_id')
                ->where('modules.project_id', $projectId)
                ->where('module_student.student_id', $userId)
                ->exists();
        }

        return false;
    }

    private function enrichProjectsPayload($projects, array $user): void
    {
        $collection = $projects instanceof \Illuminate\Support\Collection ? $projects : collect($projects);
        if ($collection->isEmpty()) {
            return;
        }

        $projectIds = $collection->pluck('id')->all();
        $userId = $user['sub'] ?? ($user['id'] ?? null);
        $role = $user['role'] ?? '';

        $studentDesignation = null;
        if ($role === 'student' && $userId) {
            $studentDesignation = DB::table('student_profiles')
                ->where('student_id', $userId)
                ->value('designation');
        }

        // Batch main GitHub repositories
        $mainReposByProject = DB::table('github_repositories')
            ->leftJoin('users as verifier', 'verifier.id', '=', 'github_repositories.verified_by')
            ->whereIn('github_repositories.project_id', $projectIds)
            ->where(function ($q) {
                $q->where('github_repositories.link_type', 'main')
                  ->orWhereNull('github_repositories.link_type');
            })
            ->select('github_repositories.*', 'verifier.name as verified_by_name')
            ->get()
            ->keyBy('project_id');

        // Batch task-linked GitHub branch info
        $taskRepoIds = $collection->flatMap(function ($p) {
            return collect($p->modules ?? [])->flatMap(function ($m) {
                return collect($m->tasks ?? [])->pluck('github_repository_id');
            });
        })->filter()->unique()->values()->all();

        $taskReposById = collect();
        if (!empty($taskRepoIds)) {
            $taskReposById = DB::table('github_repositories')
                ->whereIn('id', $taskRepoIds)
                ->select('id', 'branch_name', 'branch_url', 'repository_url')
                ->get()
                ->keyBy('id');
        }

        // Batch student work logs (for dossier effort metrics & summary)
        $workLogsByProject = [];
        $wlQuery = DB::table('student_work_logs')
                ->leftJoin('tasks', 'tasks.id', '=', 'student_work_logs.task_id')
                ->leftJoin('modules', 'modules.id', '=', 'tasks.module_id')
                ->leftJoin('project_student', 'project_student.id', '=', 'student_work_logs.project_student_id')
                ->select(
                    'student_work_logs.id',
                    'student_work_logs.work_date',
                    'student_work_logs.hours_worked',
                    'student_work_logs.description',
                    'student_work_logs.approval_status',
                    'student_work_logs.task_id',
                    'tasks.title as task_title',
                    'tasks.assigned_to as task_assigned_to',
                    'project_student.student_id as ps_student_id',
                    DB::raw('COALESCE(modules.project_id, project_student.project_id) as resolved_project_id')
                )
                ->where(function ($q) use ($projectIds) {
                    $q->whereIn('modules.project_id', $projectIds)
                      ->orWhereIn('project_student.project_id', $projectIds);
                });

            if ($role === 'student' && $userId) {
                $wlQuery->where(function ($q) use ($userId) {
                    $q->where('project_student.student_id', $userId)
                      ->orWhere('tasks.assigned_to', $userId);
                });
            }

            foreach ($wlQuery->orderBy('student_work_logs.work_date', 'desc')->get() as $wl) {
                $pid = (int) $wl->resolved_project_id;
                if (!$pid) {
                    continue;
                }
                if (!isset($workLogsByProject[$pid])) {
                    $workLogsByProject[$pid] = [
                        'total_hours' => 0.0,
                        'approved_hours' => 0.0,
                        'entries' => [],
                    ];
                }
                $hrs = (float) ($wl->hours_worked ?? 0);
                $workLogsByProject[$pid]['total_hours'] += $hrs;
                if (strtolower((string) ($wl->approval_status ?? '')) === 'approved') {
                    $workLogsByProject[$pid]['approved_hours'] += $hrs;
                }
                $workLogsByProject[$pid]['entries'][] = [
                    'id' => $wl->id,
                    'work_date' => $wl->work_date,
                    'hours_worked' => round($hrs, 2),
                    'description' => $wl->description,
                    'approval_status' => $wl->approval_status ?: 'pending',
                    'task_id' => $wl->task_id,
                    'task_title' => $wl->task_title,
                ];
            }

        foreach ($collection as $project) {
            $repo = $mainReposByProject->get($project->id);
            if ($repo) {
                if (empty($repo->verified_by_name) && $project->faculty && $project->faculty->isNotEmpty()) {
                    $repo->verified_by_name = $project->faculty->first()->name;
                }
                $project->setAttribute('github_repository', $repo);
            } elseif (!$project->getAttribute('github_repository')) {
                $project->setAttribute('github_repository', null);
            }

            foreach ($project->modules ?? [] as $mod) {
                foreach ($mod->tasks ?? [] as $task) {
                    if (!empty($task->github_repository_id) && $taskReposById->has($task->github_repository_id)) {
                        $tRepo = $taskReposById->get($task->github_repository_id);
                        $task->setAttribute('branch_name', $tRepo->branch_name ?? null);
                        $task->setAttribute('branch_url', $tRepo->branch_url ?? $tRepo->repository_url ?? null);
                    }
                }
            }

            $wlSummary = $workLogsByProject[$project->id] ?? [
                'total_hours' => 0.0,
                'approved_hours' => 0.0,
                'entries' => [],
            ];
            $wlSummary['total_hours'] = round($wlSummary['total_hours'], 2);
            $wlSummary['approved_hours'] = round($wlSummary['approved_hours'], 2);
            $project->setAttribute('work_logs_summary', $wlSummary);

            if ($studentDesignation) {
                $project->setAttribute('student_designation', $studentDesignation);
            }

            $project->client_email = $project->contact_email ?? $project->client_email ?? null;
            $project->client_phone = $project->contact_phone ?? $project->client_phone ?? null;

            // Compute task-based progress consistently across oversight and detail views
            $statusLower = strtolower((string) ($project->status ?? ''));
            if (in_array($statusLower, ['closed', 'completed'], true)) {
                $progress = 100;
            } else {
                $allTasks = collect($project->modules ?? [])->flatMap(fn($m) => $m->tasks ?? []);
                $totalTasks = $allTasks->count();
                if ($totalTasks > 0) {
                    $completedTasks = $allTasks->filter(fn($t) => in_array(strtolower((string) ($t->status ?? '')), ['completed', 'done'], true))->count();
                    $progress = (int) round(($completedTasks / $totalTasks) * 100);
                } else {
                    $progress = 0;
                }
            }
            $project->setAttribute('progress', $progress);
            $project->setAttribute('spent', (float) ($project->spent ?? 0));
        }
    }

    private function logAudit(Request $request, string $action, string $description): void
    {
        $logData = [
            'action' => $action,
            'description' => $description,
            'created_at' => now(),
        ];

        $currentUserId = $this->getUserId($request);
        $canInsert = $currentUserId && DB::table('users')->where('id', $currentUserId)->exists();
        if ($canInsert) {
            $logData['user_id'] = $currentUserId;
        }

        if ($canInsert) {
            try {
                DB::table('audit_logs')->insert($logData);
            } catch (\Throwable $e) {
                // Best-effort audit logging
            }
        }
    }

    public function index(Request $request)
    {
        $user = $request->input('auth_user') ?? [];
        $role = strtolower((string) ($user['role'] ?? ''));
        $permissions = is_array($user['permissions'] ?? null) ? $user['permissions'] : [];
        $permissionsConfigured = array_key_exists('permissions_configured', $user)
            ? (bool) $user['permissions_configured']
            : (array_key_exists('permissions', $user) && $user['permissions'] !== null);

        $query = Project::query();

        $hasGlobal = $permissionsConfigured
            ? (in_array('system.admin', $permissions, true) || in_array('project.view_global', $permissions, true) || (in_array($role, ['director', 'coordinator', 'developer', 'admin'], true) && in_array('view-projects', $permissions, true)))
            : in_array($role, ['director', 'coordinator', 'developer', 'admin'], true);

        $hasAssigned = $permissionsConfigured
            ? (in_array('project.view_assigned', $permissions, true) || in_array('view-projects', $permissions, true))
            : in_array($role, ['faculty', 'student'], true);

        if ($hasGlobal) {
            // Can see all projects
        } elseif ($hasAssigned) {
            $userId = $this->getUserId($request);
            if ($role === 'faculty') {
                $query->whereHas('faculty', function($sub) use ($userId) {
                    $sub->where('users.id', $userId);
                });
            } elseif ($role === 'student') {
                $query->where(function ($sub) use ($userId) {
                    $sub->whereHas('students', function ($q) use ($userId) {
                        $q->where('users.id', $userId);
                    })->orWhereHas('modules.students', function ($q) use ($userId) {
                        $q->where('users.id', $userId);
                    });
                });
            } else {
                return response()->json(['status' => 'success', 'data' => []]);
            }
        } else {
            return response()->json(['status' => 'success', 'data' => []]);
        }

        $perPage = (int) $request->input('per_page', 50);
        $projects = $query->with([
                'faculty',
                'students.studentProfile',
                'modules.tasks.assignee',
                'modules.students.studentProfile',
            ])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        $this->enrichProjectsPayload($projects->items(), $user ?? []);

        return response()->json([
            'status' => 'success',
            'data' => $projects->items(),
            'pagination' => [
                'current_page' => $projects->currentPage(),
                'last_page' => $projects->lastPage(),
                'per_page' => $projects->perPage(),
                'total' => $projects->total(),
            ]
        ]);
    }

    public function show(Request $request, $id)
    {
        $user = $request->input('auth_user') ?? [];
        
        $project = Project::with([
            'creator',
            'faculty',
            'students.studentProfile',
            'modules.tasks.assignee',
            'modules.tasks.creator',
            'modules.students.studentProfile',
            'closure.closer',
            'certificates.student',
            'certificates.module',
        ])->find($id);
        if (!$project) {
            return response()->json(['error' => 'Project not found'], 404);
        }

        if (!$this->canAccessProject($user, (int) $id)) {
            return response()->json(['error' => 'Forbidden: Not assigned to this project'], 403);
        }

        $this->enrichProjectsPayload([$project], $user);
        $project->setAttribute('requirements_text', $project->getOriginal('requirements') ?? $project->requirements);

        return response()->json(['status' => 'success', 'data' => $project]);
    }

    public function getFaculties(Request $request)
    {
        $user = $request->input('auth_user') ?? [];
        $role = strtolower((string) ($user['role'] ?? ''));
        $permissions = is_array($user['permissions'] ?? null) ? $user['permissions'] : [];
        $permissionsConfigured = array_key_exists('permissions_configured', $user)
            ? (bool) $user['permissions_configured']
            : (array_key_exists('permissions', $user) && $user['permissions'] !== null);

        $allowed = $permissionsConfigured
            ? (in_array('system.admin', $permissions, true) || in_array('project.view_global', $permissions, true) || in_array('project.assign_faculty', $permissions, true) || in_array('view-projects', $permissions, true))
            : in_array($role, ['director', 'developer', 'coordinator', 'admin', 'finance', 'design_head'], true);

        if (!$allowed) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $faculties = DB::table('users')
            ->where('users.role', 'faculty')
            ->leftJoin('faculty_profiles', 'users.id', '=', 'faculty_profiles.faculty_id')
            ->select(
                'users.id',
                'users.name',
                'users.email',
                'users.role',
                DB::raw('COALESCE(faculty_profiles.department, "Computer Applications") as department'),
                DB::raw('COALESCE(faculty_profiles.designation, "Faculty Member") as designation')
            )
            ->get()
            ->map(function ($f) {
                $activeProjects = DB::table('projects')
                    ->where(function ($q) use ($f) {
                        if (Schema::hasColumn('projects', 'faculty_id')) {
                            $q->where('faculty_id', $f->id);
                        }
                        $q->orWhereIn('id', function ($sub) use ($f) {
                            $sub->select('project_id')->from('project_faculty')->where('faculty_id', $f->id);
                        });
                    })
                    ->whereIn('status', ['in_progress', 'accepted', 'active'])
                    ->select('id', 'title', 'status', 'project_type')
                    ->distinct()
                    ->get()
                    ->map(fn($p) => [
                        'id' => $p->id,
                        'title' => $p->title,
                        'status' => $p->status,
                        'type' => $p->project_type ?? 'Web Application',
                    ])
                    ->toArray();

                return [
                'id' => (string) $f->id,
                'name' => $f->name,
                'email' => $f->email,
                'role' => $f->role,
                'department' => $f->department,
                'designation' => $f->designation,
                'active_projects_count' => count($activeProjects),
                'active_projects' => $activeProjects,
            ];
        });

        return response()->json([
            'status' => 'success',
            'data' => $faculties,
        ]);
    }

    public function updateProposalStatus(Request $request, $id)
    {
        $user = $request->input('auth_user') ?? [];
        $role = strtolower((string) ($user['role'] ?? ''));

        if (!in_array($role, ['developer', 'admin'], true)) {
            return response()->json(['error' => 'Forbidden: only Developer can accept or reject a proposal'], 403);
        }

        $this->checkPermission($request, 'project.create');

        $request->validate([
            'status' => 'required|in:accepted,rejected',
            'faculty_id' => 'nullable|integer|exists:users,id',
            'notes' => 'nullable|string',
        ]);

        $project = Project::find($id);
        if (!$project) {
            return response()->json(['error' => 'Proposal not found'], 404);
        }

        if ($project->status !== 'proposed') {
            return response()->json([
                'error' => "Only a 'proposed' project can be accepted or rejected (current status: {$project->status})",
            ], 422);
        }

        $newStatus = $request->status === 'accepted' ? 'accepted' : 'rejected';

        if ($newStatus === 'accepted' && $request->filled('faculty_id')) {
            $faculty = DB::table('users')->where('id', $request->faculty_id)->first();
            if (!$faculty || !in_array($faculty->role ?? '', ['faculty', 'director', 'coordinator'], true)) {
                return response()->json(['error' => 'Selected user is not eligible for faculty assignment'], 422);
            }
        }

        DB::table('projects')->where('id', $id)->update([
            'status' => $newStatus,
            'updated_at' => now(),
        ]);

        if ($newStatus === 'accepted' && $request->filled('faculty_id')) {
            if (Schema::hasColumn('projects', 'faculty_id')) {
                DB::table('projects')->where('id', $id)->update(['faculty_id' => $request->faculty_id]);
            }
            DB::table('project_faculty')->where('project_id', $id)->delete();
            DB::table('project_faculty')->insert([
                'project_id' => $id,
                'faculty_id' => $request->faculty_id,
                'assigned_date' => now()->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->logAudit(
            $request,
            $newStatus === 'accepted' ? 'Proposal Accepted' : 'Proposal Rejected',
            "Proposal \"{$project->title}\" (ID: {$id}) {$newStatus}." . ($request->notes ? " Note: {$request->notes}" : '')
        );

        return response()->json([
            'status' => 'success',
            'message' => "Proposal {$id} status updated to {$newStatus}.",
            'data' => [
                'proposal_id' => $id,
                'status' => $newStatus,
                'assigned_faculty' => $request->faculty_id,
                'notes' => $request->notes,
            ],
        ]);
    }

    public function startProject(Request $request, $id)
    {
        $user = $request->input('auth_user') ?? [];
        $role = strtolower((string) ($user['role'] ?? ''));

        if (!in_array($role, ['developer', 'coordinator', 'admin'], true)) {
            return response()->json(['error' => 'Forbidden: only Developer or Coordinator can start a project'], 403);
        }

        $this->checkPermission($request, 'project.create');

        $project = Project::find($id);
        if (!$project) {
            return response()->json(['error' => 'Project not found'], 404);
        }

        if ($project->status !== 'accepted') {
            return response()->json([
                'error' => "Only an 'accepted' project can be started (current status: {$project->status})",
            ], 422);
        }

        DB::table('projects')->where('id', $id)->update([
            'status' => 'in_progress',
            'updated_at' => now(),
        ]);

        $this->logAudit(
            $request,
            'Project Started',
            "Project \"{$project->title}\" (ID: {$id}) started — status changed to in_progress."
        );

        return response()->json([
            'status' => 'success',
            'message' => "Project {$id} started.",
            'data' => [
                'project_id' => $id,
                'status' => 'in_progress',
            ],
        ]);
    }

    public function store(Request $request)
    {
        $this->checkPermission($request, 'project.create');

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'project_type' => 'nullable|string|max:100',
            'source_type' => 'nullable|in:faculty,student,alumni,institution,external,other',
            'brought_by' => 'required_if:source_type,other|nullable|string|max:150',
            'client_name' => 'nullable|string|max:255',
            'contact_email' => 'nullable|email|max:255',
            'contact_phone' => ['nullable', 'regex:/^[0-9+\-\s()]{7,20}$/'],
            'requirements' => 'nullable|string',
            'deliverables' => 'nullable|string',
            'description' => 'nullable|string',
            'budget' => 'nullable|numeric|min:0',
            'expected_timeline' => 'nullable|date',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'priority' => 'nullable|in:normal,urgent',
            'status' => 'nullable|string',
            'drive_link' => 'nullable|string|max:2048'
        ]);

        $role = $request->input('auth_user')['role'] ?? '';
        if ($role === 'coordinator') {
            $validated['status'] = 'proposed';
        }
        if (empty($validated['deliverables']) && !empty($validated['description'])) {
            $validated['deliverables'] = $validated['description'];
        }
        if (empty($validated['expected_timeline']) && !empty($validated['end_date'])) {
            $validated['expected_timeline'] = $validated['end_date'];
        }
        if (empty($validated['priority'])) {
            $validated['priority'] = 'normal';
        }

        $userId = $this->getUserId($request);
        if (!$userId) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }
        $validated['created_by'] = $userId;

        $project = Project::create($validated);

        DB::table('audit_logs')->insert([
            'action' => 'Project Created',
            'description' => "Project {$project->id} created.",
            'user_id' => $userId,
            'created_at' => now(),
        ]);

        return response()->json(['status' => 'success', 'data' => $project], 201);
    }

    public function close(Request $request, $id)
    {
        $this->checkPermission($request, 'project.close');
        
        $project = Project::find($id);
        if (!$project) {
            return response()->json(['error' => 'Project not found'], 404);
        }

        $hasFinalStatus = $request->filled('final_status');
        if ($hasFinalStatus) {
            $validated = $request->validate([
                'final_status' => 'required|string|max:50',
                'remarks' => 'nullable|string',
                'closure_date' => 'nullable|date',
            ]);
            $project->status = 'closed';
            $project->save();

            ProjectClosure::updateOrCreate(
                ['project_id' => $project->id],
                [
                    'closed_by' => $this->getUserId($request) ?? 1,
                    'closure_date' => $validated['closure_date'] ?? now(),
                    'final_status' => $validated['final_status'],
                    'remarks' => $validated['remarks'] ?? null,
                ]
            );
        } else {
            $project->status = 'completed';
            $project->save();
        }

        DB::table('audit_logs')->insert([
            'action' => 'Project Closed',
            'description' => "Project {$id} closed.",
            'user_id' => $this->getUserId($request) ?? 1,
            'created_at' => now(),
        ]);

        return response()->json(['status' => 'success', 'data' => $project]);
    }

    public function getGithubRepo(Request $request, $id)
    {
        $user = $request->input('auth_user') ?? [];
        if (!$this->canAccessProject($user, (int) $id)) {
            return response()->json(['error' => 'Forbidden: Not assigned to this project'], 403);
        }

        $repo = DB::table('github_repositories')
            ->leftJoin('users as verifier', 'verifier.id', '=', 'github_repositories.verified_by')
            ->where('github_repositories.project_id', $id)
            ->where(function ($q) {
                $q->where('github_repositories.link_type', 'main')
                  ->orWhereNull('github_repositories.link_type');
            })
            ->select('github_repositories.*', 'verifier.name as verified_by_name')
            ->first();
        if ($repo && empty($repo->verified_by_name)) {
            $repo->verified_by_name = DB::table('project_faculty')
                ->join('users', 'users.id', '=', 'project_faculty.faculty_id')
                ->where('project_faculty.project_id', $id)
                ->value('users.name');
        }

        return response()->json([
            'status' => 'success',
            'data' => $repo
        ]);
    }

    public function getRequirementChanges(Request $request, $id)
    {
        $user = $request->input('auth_user') ?? [];
        if (!$this->canAccessProject($user, (int) $id)) {
            return response()->json(['error' => 'Forbidden: Not assigned to this project'], 403);
        }

        $titleExpr = Schema::hasColumn('client_requirements', 'title')
            ? 'client_requirements.title as requirement_title'
            : 'client_requirements.description as requirement_title';

        $changes = DB::table('requirement_changes')
            ->leftJoin('client_requirements', 'client_requirements.id', '=', 'requirement_changes.client_requirement_id')
            ->leftJoin('users as requesters', 'requesters.id', '=', 'requirement_changes.changed_by')
            ->where(function ($q) use ($id) {
                $q->where('requirement_changes.project_id', $id)
                  ->orWhere('client_requirements.project_id', $id);
            })
            ->select(
                'requirement_changes.*',
                DB::raw($titleExpr),
                'requesters.name as requested_by_name'
            )
            ->orderBy('requirement_changes.id', 'desc')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $changes,
            'count' => count($changes)
        ]);
    }

    public function storeRequirementChange(Request $request, $id)
    {
        $user = $request->input('auth_user') ?? [];
        $role = strtolower((string) ($user['role'] ?? ''));
        $permissions = is_array($user['permissions'] ?? null) ? $user['permissions'] : [];
        $permissionsConfigured = array_key_exists('permissions_configured', $user)
            ? (bool) $user['permissions_configured']
            : (array_key_exists('permissions', $user) && $user['permissions'] !== null);

        if ($role === 'director') {
            return response()->json(['error' => 'Forbidden: Director has read-only access to client requirements'], 403);
        }

        $allowed = $permissionsConfigured
            ? (in_array('system.admin', $permissions, true) || in_array('project.client_requirements.create', $permissions, true))
            : in_array($role, ['coordinator', 'developer', 'admin'], true);

        if (!$allowed) {
            return response()->json(['error' => 'Forbidden: Missing permission project.client_requirements.create'], 403);
        }

        $project = DB::table('projects')->where('id', $id)->first();
        if (!$project) {
            return response()->json(['error' => 'Project not found'], 404);
        }

        if (!$this->canAccessProject($user, (int) $project->id)) {
            return response()->json(['error' => 'Forbidden: Not assigned to this project'], 403);
        }

        $validated = $request->validate([
            'client_requirement_id' => 'required|integer|exists:client_requirements,id',
            'new_description' => 'nullable|string',
            'change_description' => 'required|string',
            'reason' => 'nullable|string',
            'new_document_path' => 'nullable|string|max:500',
            'changed_on' => 'nullable|date',
        ]);

        $requirement = ClientRequirement::where('id', $validated['client_requirement_id'])
            ->where('project_id', $project->id)
            ->first();

        if (!$requirement) {
            return response()->json(['error' => 'Selected requirement does not belong to this project'], 422);
        }

        $userId = $this->getUserId($request);
        if (!$userId) {
            return response()->json(['error' => 'Unable to identify current user'], 401);
        }

        $now = now();
        $attributes = [
            'client_requirement_id' => $requirement->id,
            'previous_description' => $requirement->description,
            'new_description' => $validated['new_description'] ?? null,
            'change_description' => $validated['change_description'],
            'reason' => $validated['reason'] ?? null,
            'previous_document_path' => $requirement->document_path ?? null,
            'new_document_path' => $validated['new_document_path'] ?? null,
            'requested_by' => $userId,
            'status' => 'pending',
            'approved_by' => null,
            'approved_at' => null,
            'changed_on' => $validated['changed_on'] ?? $now,
            'previous_value' => json_encode($requirement),
            'updated_value' => json_encode($validated),
            'changed_by' => $userId,
        ];
        if (Schema::hasColumn('requirement_changes', 'project_id')) {
            $attributes['project_id'] = (int) $requirement->project_id;
        }

        $change = RequirementChange::create($attributes);

        return response()->json([
            'status' => 'success',
            'message' => 'Requirement change recorded successfully',
            'data' => $change->load('clientRequirement', 'requester', 'approver'),
        ], 201);
    }

    public function getWorkLogs(Request $request, $id)
    {
        $user = $request->input('auth_user') ?? [];
        if (!$this->canAccessProject($user, (int) $id)) {
            return response()->json(['error' => 'Forbidden: Not assigned to this project'], 403);
        }

        $project = DB::table('projects')->where('id', $id)->first();
        if (!$project) {
            return response()->json(['error' => 'Project not found'], 404);
        }

        $workLogs = DB::table('student_work_logs')
            ->leftJoin('tasks', 'tasks.id', '=', 'student_work_logs.task_id')
            ->leftJoin('modules', 'modules.id', '=', 'tasks.module_id')
            ->leftJoin('project_student', 'project_student.id', '=', 'student_work_logs.project_student_id')
            ->leftJoin('users as student', 'student.id', '=', DB::raw('COALESCE(tasks.assigned_to, project_student.student_id)'))
            ->leftJoin('users as approver', 'approver.id', '=', 'student_work_logs.approved_by')
            ->where(function ($q) use ($id) {
                $q->where('modules.project_id', $id)
                  ->orWhere('project_student.project_id', $id);
            })
            ->select(
                'student_work_logs.id',
                'student_work_logs.project_student_id',
                'student_work_logs.task_id',
                'student_work_logs.work_date',
                'student_work_logs.hours_worked',
                'student_work_logs.description',
                'student_work_logs.approval_status',
                'student.id as student_id',
                'student.name as student_name',
                'tasks.title as task_title',
                'tasks.weight as task_weight',
                'tasks.status as task_status',
                'modules.id as module_id',
                'modules.module_name',
                'approver.name as approved_by_name'
            )
            ->orderBy('student_work_logs.work_date', 'desc')
            ->orderBy('student_work_logs.id', 'desc')
            ->get();

        $totalHours = round((float) $workLogs->sum('hours_worked'), 2);

        $projectModules = DB::table('modules')->where('project_id', $id)->get();
        $moduleIds = $projectModules->pluck('id');
        $allProjectTasks = $moduleIds->isNotEmpty()
            ? DB::table('tasks')->whereIn('module_id', $moduleIds)->get()
            : collect();
        $hoursByModule = $moduleIds->isNotEmpty()
            ? DB::table('student_work_logs')
                ->join('tasks', 'tasks.id', '=', 'student_work_logs.task_id')
                ->whereIn('tasks.module_id', $moduleIds)
                ->groupBy('tasks.module_id')
                ->select('tasks.module_id', DB::raw('SUM(student_work_logs.hours_worked) as total_logged_hours'))
                ->pluck('total_logged_hours', 'tasks.module_id')
            : collect();

        $behindScheduleModules = [];
        foreach ($projectModules as $mod) {
            $mTasks = $allProjectTasks->where('module_id', $mod->id);
            $totalWeight = $mTasks->sum(fn($t) => (float) ($t->weight ?? 1));
            $completedWeight = $mTasks->where('status', 'completed')->sum(fn($t) => (float) ($t->weight ?? 1));
            $logged = (float) ($hoursByModule->get($mod->id, 0));
            $pendingCount = $mTasks->where('status', '!=', 'completed')->count();
            if ($totalWeight > 0 && $pendingCount > 0 && ($logged - $completedWeight) >= 2) {
                $behindScheduleModules[] = [
                    'module_id' => $mod->id,
                    'module_name' => $mod->module_name,
                    'total_hours' => round($logged, 1),
                    'completed_weight' => round($completedWeight, 1),
                    'total_weight' => round($totalWeight, 1),
                ];
            }
        }

        // Hierarchical Month -> Week -> Module -> Task structure for PDF export
        $hierarchical = [];
        if ($request->query('format') === 'json') {
            $groupedByMonth = $workLogs->groupBy(function ($l) {
                return $l->work_date ? date('F Y', strtotime($l->work_date)) : 'Unknown Month';
            });
            foreach ($groupedByMonth as $monthLabel => $mLogs) {
                $weeks = [];
                $groupedByWeek = $mLogs->groupBy(function ($l) {
                    if (!$l->work_date) return 'General';
                    $ts = strtotime($l->work_date);
                    return 'Week of ' . date('d M', strtotime('monday this week', $ts));
                });
                foreach ($groupedByWeek as $weekLabel => $wLogs) {
                    $modulesArr = [];
                    foreach ($wLogs->groupBy(fn($l) => $l->module_name ?: 'General Module') as $modName => $modLogs) {
                        $tasksArr = [];
                        foreach ($modLogs->groupBy(fn($l) => $l->task_title ?: 'General Task') as $taskTitle => $tLogs) {
                            $tasksArr[] = [
                                'task_title' => $taskTitle,
                                'total_hours' => round((float) $tLogs->sum('hours_worked'), 1),
                                'logs' => $tLogs->values()->all(),
                            ];
                        }
                        $modulesArr[] = [
                            'module_name' => $modName,
                            'total_hours' => round((float) $modLogs->sum('hours_worked'), 1),
                            'tasks' => $tasksArr,
                        ];
                    }
                    $weeks[] = [
                        'week' => $weekLabel,
                        'total_hours' => round((float) $wLogs->sum('hours_worked'), 1),
                        'modules' => $modulesArr,
                    ];
                }
                $hierarchical[] = [
                    'month' => $monthLabel,
                    'total_hours' => round((float) $mLogs->sum('hours_worked'), 1),
                    'weeks' => $weeks,
                ];
            }
        }

        return response()->json([
            'status' => 'success',
            'project' => $project,
            'work_logs' => $workLogs,
            'behind_schedule_modules' => $behindScheduleModules,
            'total_hours' => $totalHours,
            'total_logs' => $workLogs->count(),
            'hierarchical' => $hierarchical,
        ]);
    }

    public function verifyGithubRepo(Request $request, $id)
    {
        $user = $request->input('auth_user') ?? [];
        $role = strtolower((string) ($user['role'] ?? ''));
        $permissions = is_array($user['permissions'] ?? null) ? $user['permissions'] : [];
        $permissionsConfigured = array_key_exists('permissions_configured', $user)
            ? (bool) $user['permissions_configured']
            : (array_key_exists('permissions', $user) && $user['permissions'] !== null);

        if (!in_array($role, ['faculty', 'coordinator', 'director', 'developer', 'admin'], true)) {
            return response()->json(['error' => 'Forbidden: Only faculty or coordinators can verify repository.'], 403);
        }

        if ($permissionsConfigured && !in_array('system.admin', $permissions, true) && !in_array('view-github', $permissions, true)) {
            return response()->json(['error' => 'Forbidden: Missing view-github permission.'], 403);
        }

        $userId = $this->getUserId($request);
        if (!$userId) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        if ($role === 'faculty') {
            $isAssigned = DB::table('project_faculty')
                ->where('project_id', $id)
                ->where('faculty_id', $userId)
                ->exists();
            if (!$isAssigned) {
                return response()->json(['error' => 'Forbidden: You are not assigned to this project.'], 403);
            }
        }

        $repo = DB::table('github_repositories')->where('project_id', $id)->first();
        if (!$repo) {
            return response()->json(['error' => 'GitHub repository not found for this project.'], 404);
        }

        DB::table('github_repositories')->where('project_id', $id)->update([
            'is_verified' => 1,
            'verified_by' => $userId,
            'verified_at' => now(),
            'updated_at' => now()
        ]);

        $updatedRepo = DB::table('github_repositories')->where('project_id', $id)->first();

        DB::table('audit_logs')->insert([
            'action' => 'GitHub Repository Verified',
            'description' => "GitHub repository for project {$id} was verified.",
            'user_id' => $userId,
            'created_at' => now(),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'GitHub repository verified successfully.',
            'data' => $updatedRepo
        ]);
    }
}
