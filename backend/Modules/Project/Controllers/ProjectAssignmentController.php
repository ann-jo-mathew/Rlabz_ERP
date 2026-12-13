<?php

namespace Modules\Project\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Auth\Models\User;
use Modules\Coordinator\Models\StudentRole;
use Modules\Project\Models\Project;

class ProjectAssignmentController extends Controller
{
    private const ASSIGNABLE_STUDENT_ROLES = ['nova', 'orbit', 'spark'];

    private function checkPermission(Request $request, $permission)
    {
        $user = $request->input('auth_user');
        if (!is_array($user)) {
            abort(401, 'Unauthorized');
        }

        $role = strtolower((string) ($user['role'] ?? ''));

        if ($role === 'director' && in_array($permission, ['project.assign_faculty', 'project.assign_students'], true)) {
            abort(403, 'Forbidden: Director has read-only access to assignments');
        }

        $permissionsConfigured = array_key_exists('permissions_configured', $user)
            ? (bool) $user['permissions_configured']
            : (array_key_exists('permissions', $user) && $user['permissions'] !== null);

        if (!$permissionsConfigured) {
            if ($permission === 'project.assign_faculty' && in_array($role, ['developer', 'admin'], true)) {
                return;
            }
            if ($permission === 'project.assign_students' && in_array($role, ['developer', 'coordinator', 'admin'], true)) {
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

    public function eligibleStudents(Request $request)
    {
        $this->checkPermission($request, 'project.assign_students');

        $query = User::where('role', 'student');

        $projectId = $request->query('project_id');
        if ($projectId) {
            $alreadyOnProject = DB::table('project_student')->where('project_id', $projectId)->pluck('student_id');
            $query->whereNotIn('id', $alreadyOnProject);
        }

        $students = $query->orderBy('name')->get(['id', 'name', 'email']);

        $existingRoles = StudentRole::whereIn('student_id', $students->pluck('id'))
            ->pluck('role', 'student_id');

        $students->each(function ($student) use ($existingRoles) {
            $student->existing_role = $existingRoles->get($student->id);
        });

        return response()->json(['status' => 'success', 'data' => $students]);
    }

    public function studentCurrentProjects(Request $request, $studentId)
    {
        $this->checkPermission($request, 'project.assign_students');

        $projects = DB::table('project_student')
            ->join('projects', 'projects.id', '=', 'project_student.project_id')
            ->where('project_student.student_id', $studentId)
            ->whereIn('projects.status', ['proposed', 'accepted', 'in_progress'])
            ->select(
                'projects.id',
                'projects.title',
                'projects.client_name',
                'projects.status',
                'project_student.role',
                'project_student.assigned_date'
            )
            ->orderBy('project_student.assigned_date', 'desc')
            ->get();

        return response()->json(['status' => 'success', 'data' => $projects]);
    }

    public function assignFaculty(Request $request, $projectId)
    {
        $this->checkPermission($request, 'project.assign_faculty');

        $request->validate([
            'faculty_id' => 'required|integer|exists:users,id'
        ]);

        $project = Project::find($projectId);
        if (!$project) {
            return response()->json(['error' => 'Project not found'], 404);
        }

        $faculty = DB::table('users')->where('id', $request->faculty_id)->first();
        if (!$faculty || !in_array(strtolower((string) ($faculty->role ?? '')), ['faculty', 'director', 'coordinator'], true)) {
            return response()->json(['error' => 'Selected user is not eligible for faculty assignment'], 422);
        }
        $facultyName = $faculty->name;
        $actorId = $this->getUserId($request);

        DB::transaction(function () use ($projectId, $request, $facultyName, $actorId) {
            if (Schema::hasColumn('projects', 'faculty_id')) {
                DB::table('projects')->where('id', $projectId)->update([
                    'faculty_id' => $request->faculty_id,
                    'updated_at' => now()
                ]);
            }

            DB::table('project_faculty')->where('project_id', $projectId)->delete();
            DB::table('project_faculty')->insert([
                'project_id' => $projectId,
                'faculty_id' => $request->faculty_id,
                'assigned_date' => now()->toDateString(),
                'created_at' => now(),
                'updated_at' => now()
            ]);

            if ($actorId) {
                DB::table('audit_logs')->insert([
                    'action' => 'Faculty Assigned',
                    'description' => "Assigned {$facultyName} (ID: {$request->faculty_id}) to project {$projectId}.",
                    'user_id' => $actorId,
                    'created_at' => now(),
                ]);
            }
        });

        return response()->json([
            'status' => 'success',
            'message' => "Assigned faculty {$facultyName} to project {$projectId}."
        ]);
    }

    public function assignStudent(Request $request, $projectId)
    {
        $this->checkPermission($request, 'project.assign_students');

        $request->validate([
            'student_id' => 'required|integer|exists:users,id',
            'role' => 'nullable|string',
            'designation' => 'nullable|string',
            'assigned_date' => 'nullable|date',
        ]);

        $project = Project::find($projectId);
        if (!$project) {
            return response()->json(['error' => 'Project not found'], 404);
        }

        $student = User::find($request->student_id);
        if (!$student || $student->role !== 'student') {
            return response()->json(['error' => 'Selected user is not a student'], 422);
        }

        $alreadyOnProject = DB::table('project_student')
            ->where('project_id', $projectId)
            ->where('student_id', $request->student_id)
            ->exists();
        if ($alreadyOnProject) {
            return response()->json(['error' => 'Student is already assigned to this project'], 422);
        }

        $legacyRoles = ['project_lead', 'developer', 'designer', 'tester', 'other'];
        $allowedRoles = array_merge(self::ASSIGNABLE_STUDENT_ROLES, $legacyRoles);
        $submittedVal = strtolower(trim((string) ($request->role ?: $request->designation ?: '')));
        $submittedRole = in_array($submittedVal, $allowedRoles, true) ? $submittedVal : null;

        $existingRole = StudentRole::where('student_id', $request->student_id)->first();
        if ($existingRole && $submittedRole && in_array($submittedRole, self::ASSIGNABLE_STUDENT_ROLES, true) && !in_array($existingRole->role, self::ASSIGNABLE_STUDENT_ROLES, true)) {
            $existingRole->update(['role' => $submittedRole]);
        } elseif ($existingRole && $submittedRole && $existingRole->role !== $submittedRole) {
            $label = ucwords(str_replace('_', ' ', $existingRole->role));
            return response()->json([
                'error' => "This student's role is already set to \"{$label}\" and cannot be changed by assigning them to a new project.",
            ], 422);
        }

        $role = $existingRole?->role ?? $submittedRole ?? 'orbit';
        $roleLabel = ucfirst(str_replace('_', ' ', $role));

        DB::transaction(function () use ($existingRole, $request, $role, $projectId, $project, $roleLabel) {
            if (!$existingRole) {
                StudentRole::create([
                    'student_id' => $request->student_id,
                    'role' => $role,
                ]);
            }

            DB::table('project_student')->insert([
                'project_id' => $projectId,
                'student_id' => $request->student_id,
                'role' => $role,
                'assigned_date' => $request->assigned_date ?: now()->toDateString(),
                'created_at' => now(),
                'updated_at' => now()
            ]);

            DB::table('notifications')->insert([
                'user_id' => $request->student_id,
                'type' => 'project_assigned',
                'message' => "Assigned you to project '{$project->title}' as {$roleLabel}.",
                'is_read' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return response()->json([
            'status' => 'success',
            'message' => "Assigned student to project {$projectId}."
        ], 201);
    }

    public function removeStudent(Request $request, $projectId, $studentId)
    {
        $this->checkPermission($request, 'project.assign_students');

        $project = Project::find($projectId);
        if (!$project) {
            return response()->json(['error' => 'Project not found'], 404);
        }

        $student = User::findOrFail($studentId);
        $project->students()->detach($student->id);

        return response()->json([
            'status' => 'success',
            'message' => 'Student removed successfully',
            'student_id' => $student->id,
        ]);
    }
}
