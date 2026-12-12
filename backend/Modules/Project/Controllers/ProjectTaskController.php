<?php

namespace Modules\Project\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Project\Models\Module;
use Modules\Project\Models\Task;

class ProjectTaskController extends Controller
{
    private function checkPermission(Request $request, $permission)
    {
        $user = $request->input('auth_user');
        if (!is_array($user)) {
            abort(401, 'Unauthorized');
        }

        $role = strtolower((string) ($user['role'] ?? ''));

        // Admin and Director are explicitly prohibited from creating modules and tasks
        if (in_array($permission, ['project.module.create', 'project.task.create'], true) && in_array($role, ['admin', 'director'], true)) {
            abort(403, 'Forbidden: ' . ucfirst($role) . ' is not permitted to create modules or tasks');
        }

        $permissionsConfigured = array_key_exists('permissions_configured', $user)
            ? (bool) $user['permissions_configured']
            : (array_key_exists('permissions', $user) && $user['permissions'] !== null);

        if (!$permissionsConfigured) {
            if (in_array($permission, ['project.module.create', 'project.task.create'], true) && $role === 'faculty') {
                return;
            }
            if ($permission === 'project.task.update' && in_array($role, ['faculty', 'student'], true)) {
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

    public function storeModule(Request $request, $projectId)
    {
        $this->checkPermission($request, 'project.module.create');
        
        $request->validate([
            'name' => 'required|string',
            'description' => 'nullable|string',
            'document_path' => 'nullable|string|max:1000'
        ]);

        // Further check: ensure faculty is assigned to this project
        $userId = $this->getUserId($request);
        $role = $request->input('auth_user')['role'] ?? '';
        
        if ($role === 'faculty') {
            $isAssigned = DB::table('project_faculty')->where('project_id', $projectId)->where('faculty_id', $userId)->exists();
            if (!$isAssigned) {
                return response()->json(['error' => 'Forbidden: You are not assigned to this project'], 403);
            }
        }

        $project = DB::table('projects')->where('id', $projectId)->first();
        if ($project && strtolower($project->status ?? '') === 'closed') {
            return response()->json(['error' => 'Cannot create module. This project is closed.'], 422);
        }

        $module = Module::create([
            'project_id' => $projectId,
            'module_name' => $request->name,
            'description' => $request->description,
            'document_path' => $request->document_path ?? null,
            'status' => 'not_started',
            'created_by' => $userId
        ]);

        return response()->json(['status' => 'success', 'data' => $module], 201);
    }

    public function storeTask(Request $request, $moduleId)
    {
        $this->checkPermission($request, 'project.task.create');

        $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'weight' => 'nullable|numeric|min:0|max:1000',
            'priority' => 'nullable|string'
        ]);

        $module = Module::find($moduleId);
        if (!$module) {
            return response()->json(['error' => 'Module not found'], 404);
        }

        $userId = $this->getUserId($request);
        if (!$userId) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $role = strtolower((string) ($request->input('auth_user')['role'] ?? ''));
        if ($role === 'faculty') {
            $isAssigned = DB::table('project_faculty')
                ->where('project_id', $module->project_id)
                ->where('faculty_id', $userId)
                ->exists();
            if (!$isAssigned) {
                return response()->json(['error' => 'Forbidden: You are not assigned to this project'], 403);
            }
        }

        $project = DB::table('projects')->where('id', $module->project_id)->first();
        if ($project && strtolower($project->status ?? '') === 'closed') {
            return response()->json(['error' => 'Cannot create task. This project is closed.'], 422);
        }

        try {
            $task = Task::create([
                'module_id' => $moduleId,
                'title' => $request->title,
                'description' => $request->description,
                'weight' => $request->weight ? round((float) $request->weight) : 1,
                'status' => 'todo',
                'created_by' => $userId
            ]);

            return response()->json(['status' => 'success', 'data' => $task], 201);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Failed to create task: ' . $e->getMessage()], 500);
        }
    }

    public function updateTaskStatus(Request $request, $taskId)
    {
        $this->checkPermission($request, 'project.task.update');
        
        $request->validate([
            'status' => 'required|string|in:To Do,In Progress,Completed,Blocked,Rework,todo,in_progress,completed,blocked,rework'
        ]);

        $task = Task::find($taskId);
        if (!$task) {
            return response()->json(['error' => 'Task not found'], 404);
        }

        // Check if student is assigned to this task's project/module
        $authUser = $request->input('auth_user') ?? [];
        $role = strtolower((string) ($authUser['role'] ?? ''));
        $userId = $this->getUserId($request);
        if ($role === 'faculty') {
            $task->load('module');
            $projectId = $task->module?->project_id;
            $isAssigned = $projectId
                ? DB::table('project_faculty')->where('project_id', $projectId)->where('faculty_id', $userId)->exists()
                : false;
            if (!$isAssigned) {
                return response()->json(['error' => 'Forbidden: You are not assigned to this project.'], 403);
            }
        }
        if ($role === 'student') {
            $task->load('module');
            $projectId = $task->module?->project_id;
            $isAssignedDirect = ((int) $task->assigned_to === (int) $userId);
            $inModule = $task->module_id
                ? DB::table('module_student')->where('module_id', $task->module_id)->where('student_id', $userId)->exists()
                : false;
            $inProject = $projectId
                ? DB::table('project_student')->where('project_id', $projectId)->where('student_id', $userId)->exists()
                : false;

            if (!$isAssignedDirect && !$inModule && !$inProject) {
                return response()->json(['error' => 'Forbidden: You are not assigned to this task or project.'], 403);
            }

            if (strtolower((string) $task->status) === 'completed' && !in_array(strtolower($request->status), ['completed'], true)) {
                return response()->json(['error' => 'Forbidden: Completed tasks can only be reopened by faculty via Rework.'], 403);
            }
        }

        $statusMap = [
            'To Do' => 'todo',
            'In Progress' => 'in_progress',
            'Completed' => 'completed',
            'Blocked' => 'blocked',
            'Rework' => 'rework',
            'todo' => 'todo',
            'in_progress' => 'in_progress',
            'completed' => 'completed',
            'blocked' => 'blocked',
            'rework' => 'rework',
        ];
        $task->status = $statusMap[$request->status];
        $task->save();

        // Check if all tasks in the module are completed to update module status to completed
        if ($task->module_id) {
            $this->checkAndUpdateModuleCompletion($task->module_id);
        }

        return response()->json(['status' => 'success', 'data' => $task]);
    }

    public function updateModuleStatus(Request $request, $moduleId)
    {
        $user = $request->input('auth_user');
        if (!is_array($user)) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $role = strtolower((string) ($user['role'] ?? ''));

        // Only allow faculty, director, and developer — module status changes are a
        // Faculty responsibility; Coordinator intentionally excluded (see comment in
        // checkPermission() above).
        if (!in_array($role, ['faculty', 'director', 'developer'], true)) {
            return response()->json(['error' => 'Forbidden: Only faculty, director, or developer can update module status.'], 403);
        }

        $permissionsConfigured = array_key_exists('permissions_configured', $user)
            ? (bool) $user['permissions_configured']
            : (array_key_exists('permissions', $user) && $user['permissions'] !== null);

        if ($permissionsConfigured) {
            $permissions = is_array($user['permissions'] ?? null) ? $user['permissions'] : [];
            if (!in_array('system.admin', $permissions, true) && !in_array('project.task.update', $permissions, true) && !in_array('project.module.create', $permissions, true) && !in_array('view-dashboard', $permissions, true)) {
                return response()->json(['error' => 'Forbidden: Missing permission to update module status.'], 403);
            }
        }

        $request->validate([
            'status' => 'required|string|in:blocked,in_progress,not_started,completed,rework'
        ]);

        $module = Module::find($moduleId);
        if (!$module) {
            return response()->json(['error' => 'Module not found'], 404);
        }

        if ($role === 'faculty') {
            $userId = $this->getUserId($request);
            $isAssigned = DB::table('project_faculty')
                ->where('project_id', $module->project_id)
                ->where('faculty_id', $userId)
                ->exists();
            if (!$isAssigned) {
                return response()->json(['error' => 'Forbidden: You are not assigned to this project.'], 403);
            }
        }

        $module->status = $request->status;
        $module->save();

        return response()->json(['status' => 'success', 'data' => $module]);
    }

    private function checkAndUpdateModuleCompletion($moduleId)
    {
        $module = Module::with('tasks')->find($moduleId);
        if (!$module) return;

        // If module was explicitly blocked by faculty, don't automatically override to completed unless unblocked
        if ($module->status === 'blocked') return;

        $tasks = $module->tasks;
        if ($tasks->count() > 0) {
            $allCompleted = $tasks->every(function ($t) {
                return in_array(strtolower($t->status), ['completed']);
            });

            if ($allCompleted) {
                if ($module->status !== 'completed') {
                    $module->status = 'completed';
                    $module->save();
                }
            } else {
                // If not all completed and previously marked completed, update to rework or in_progress
                if ($module->status === 'completed') {
                    $hasAnyRework = $tasks->contains(function ($t) {
                        return strtolower($t->status) === 'rework';
                    });
                    $module->status = $hasAnyRework ? 'rework' : 'in_progress';
                    $module->save();
                }
            }
        }
    }
}
