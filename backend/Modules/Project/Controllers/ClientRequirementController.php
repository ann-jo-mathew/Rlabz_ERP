<?php

namespace Modules\Project\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Coordinator\Models\ClientRequirement;
use Modules\Project\Models\Task;

class ClientRequirementController extends Controller
{
    private function checkPermission(Request $request, $permission)
    {
        $user = $request->input('auth_user');
        if (!is_array($user)) {
            abort(401, 'Unauthorized');
        }

        $role = strtolower((string) ($user['role'] ?? ''));

        if ($role === 'director' && $permission !== 'project.client_requirements.view') {
            abort(403, 'Forbidden: Director has read-only access to client requirements');
        }

        $permissionsConfigured = array_key_exists('permissions_configured', $user)
            ? (bool) $user['permissions_configured']
            : (array_key_exists('permissions', $user) && $user['permissions'] !== null);

        if (!$permissionsConfigured) {
            if (in_array($role, ['developer', 'coordinator', 'admin'], true)) {
                return;
            }
            if ($permission === 'project.client_requirements.view' && in_array($role, ['director', 'faculty', 'student'], true)) {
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

    private function canViewProjectRequirements(array $user, int $projectId): bool
    {
        $role = strtolower((string) ($user['role'] ?? ''));
        $permissions = is_array($user['permissions'] ?? null) ? $user['permissions'] : [];
        $userId = $user['sub'] ?? null;

        if (in_array('system.admin', $permissions, true) || in_array('project.view_global', $permissions, true)) {
            return true;
        }
        if (in_array($role, ['director', 'coordinator', 'developer', 'admin'], true)) {
            return true;
        }
        if (!$userId) {
            return false;
        }
        if ($role === 'faculty') {
            return DB::table('project_faculty')->where('project_id', $projectId)->where('faculty_id', $userId)->exists();
        }
        if ($role === 'student') {
            return DB::table('project_student')->where('project_id', $projectId)->where('student_id', $userId)->exists()
                || DB::table('module_student')
                    ->join('modules', 'modules.id', '=', 'module_student.module_id')
                    ->where('modules.project_id', $projectId)
                    ->where('module_student.student_id', $userId)
                    ->exists();
        }
        return false;
    }

    public function index(Request $request, $projectId)
    {
        $this->checkPermission($request, 'project.client_requirements.view');

        $user = $request->input('auth_user') ?? [];
        if (!$this->canViewProjectRequirements($user, (int) $projectId)) {
            return response()->json(['error' => 'Forbidden: Not assigned to this project'], 403);
        }
        
        $query = ClientRequirement::with(['uploader:id,name', 'task:id,title', 'changes'])
            ->where('project_id', $projectId)
            ->latest('uploaded_on');
        $requirements = $query->get();

        return response()->json(['status' => 'success', 'data' => $requirements]);
    }

    public function store(Request $request, $projectId)
    {
        $this->checkPermission($request, 'project.client_requirements.create');

        $user = $request->input('auth_user') ?? [];
        if (!$this->canViewProjectRequirements($user, (int) $projectId)) {
            return response()->json(['error' => 'Forbidden: You are not assigned to this project'], 403);
        }

        $validated = $request->validate([
            'title' => 'nullable|string',
            'description' => 'required|string',
            'task_id' => 'nullable|integer|exists:tasks,id',
            'document_path' => 'nullable|string|max:500',
            'uploaded_on' => 'nullable|date',
        ]);

        if (!empty($validated['task_id'])) {
            $taskBelongsToProject = Task::where('id', $validated['task_id'])
                ->whereHas('module', function ($query) use ($projectId) {
                    $query->where('project_id', $projectId);
                })->exists();
            if (!$taskBelongsToProject) {
                return response()->json(['error' => 'Selected task does not belong to this project'], 422);
            }
        }

        $userId = $request->input('auth_user')['sub'] ?? null;
        if (!$userId) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }
        $insert = [
            'project_id' => $projectId,
            'description' => $validated['description'],
            'document_path' => $validated['document_path'] ?? null,
            'uploaded_by' => $userId,
            'uploaded_on' => $validated['uploaded_on'] ?? now(),
        ];
        if (!empty($validated['task_id'])) {
            $insert['task_id'] = $validated['task_id'];
        }
        if (Schema::hasColumn('client_requirements', 'title') && !empty($validated['title'])) {
            $insert['title'] = $validated['title'];
        }
        if (Schema::hasColumn('client_requirements', 'status')) {
            $insert['status'] = 'new';
        }
        if (Schema::hasColumn('client_requirements', 'created_at')) {
            $insert['created_at'] = now();
            $insert['updated_at'] = now();
        }

        $id = DB::table('client_requirements')->insertGetId($insert);
        $record = ClientRequirement::with(['uploader:id,name', 'task:id,title'])->find($id);
        return response()->json(['status' => 'success', 'data' => $record ?: ['id' => $id]], 201);
    }

    public function update(Request $request, $id)
    {
        $this->checkPermission($request, 'project.client_requirements.create');

        $old = DB::table('client_requirements')->where('id', $id)->first();
        if (!$old) {
            return response()->json(['error' => 'Client requirement not found'], 404);
        }

        $user = $request->input('auth_user') ?? [];
        $projectId = (int) $old->project_id;
        if ($request->filled('project_id') && (int) $request->input('project_id') !== $projectId) {
            return response()->json(['error' => 'Forbidden: Cannot reassign requirement to another project'], 403);
        }

        if (!$this->canViewProjectRequirements($user, $projectId)) {
            return response()->json(['error' => 'Forbidden: You are not assigned to this project'], 403);
        }

        $request->validate([
            'title' => 'string',
            'description' => 'string',
            'status' => 'string'
        ]);

        $userId = $request->input('auth_user')['sub'] ?? null;
        if (!$userId) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $updateData = [];
        foreach (['title', 'description', 'status', 'document_path'] as $col) {
            if ($request->has($col) && Schema::hasColumn('client_requirements', $col)) {
                $updateData[$col] = $request->input($col);
            }
        }
        if (Schema::hasColumn('client_requirements', 'updated_at')) {
            $updateData['updated_at'] = now();
        }
        if (!empty($updateData)) {
            DB::table('client_requirements')->where('id', $id)->update($updateData);
        }

        $newDescription = $request->input('description', $old->description ?? '');
        $changeDesc = trim((string) $request->input('change_description', ''));
        if ($changeDesc === '') {
            $changeDesc = 'Updated requirement details';
        }

        $now = now();
        $changeData = [
            'client_requirement_id' => $id,
            'previous_description' => $old->description ?? null,
            'new_description' => $newDescription,
            'change_description' => $changeDesc,
            'requested_by' => $userId,
            'status' => 'approved',
            'approved_by' => $userId,
            'approved_at' => $now,
            'changed_on' => $now,
            'previous_value' => json_encode($old),
            'updated_value' => json_encode($request->only(['title', 'description', 'status'])),
            'changed_by' => $userId,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        if (Schema::hasColumn('requirement_changes', 'project_id')) {
            $changeData['project_id'] = $projectId;
        }

        DB::table('requirement_changes')->insert($changeData);

        return response()->json(['status' => 'success']);
    }
}
