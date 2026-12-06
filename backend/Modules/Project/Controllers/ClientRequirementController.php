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
        $role = $user['role'] ?? '';
        $permissions = $user['permissions'] ?? [];

        if ($role === 'director') {
            if ($permission === 'project.client_requirements.view') {
                return;
            }
            abort(403, 'Forbidden: Director has read-only access to client requirements');
        }

        if (in_array($role, ['developer', 'coordinator', 'admin'])) {
            return;
        }

        if ($permission === 'project.client_requirements.view' && in_array($role, ['faculty', 'student'])) {
            return;
        }

        if (!in_array($permission, $permissions)) {
            abort(403, 'Forbidden: Missing permission ' . $permission);
        }
    }

    public function index(Request $request, $projectId)
    {
        $this->checkPermission($request, 'project.client_requirements.view');
        
        $requirements = [];
        if (Schema::hasTable('client_requirements')) {
            $query = ClientRequirement::with(['uploader:id,name', 'task:id,title', 'changes'])
                ->where('project_id', $projectId);
            if (Schema::hasColumn('client_requirements', 'uploaded_on')) {
                $query->latest('uploaded_on');
            }
            $requirements = $query->get();
        }

        return response()->json(['status' => 'success', 'data' => $requirements]);
    }

    public function store(Request $request, $projectId)
    {
        $this->checkPermission($request, 'project.client_requirements.create');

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

        if (Schema::hasTable('client_requirements')) {
            $userId = $request->input('auth_user')['sub'] ?? ($request->input('auth_user')['id'] ?? null);
            $insert = [
                'project_id' => $projectId,
                'description' => $validated['description'],
            ];
            if (Schema::hasColumn('client_requirements', 'task_id') && !empty($validated['task_id'])) {
                $insert['task_id'] = $validated['task_id'];
            }
            if (Schema::hasColumn('client_requirements', 'title') && !empty($validated['title'])) {
                $insert['title'] = $validated['title'];
            }
            if (Schema::hasColumn('client_requirements', 'document_path')) {
                $insert['document_path'] = $validated['document_path'] ?? null;
            }
            if (Schema::hasColumn('client_requirements', 'uploaded_by')) {
                $insert['uploaded_by'] = $userId;
            }
            if (Schema::hasColumn('client_requirements', 'uploaded_on')) {
                $insert['uploaded_on'] = $validated['uploaded_on'] ?? now();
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
        
        return response()->json(['error' => 'Table not found'], 500);
    }

    public function update(Request $request, $id)
    {
        $this->checkPermission($request, 'project.client_requirements.create');
        
        $request->validate([
            'title' => 'string',
            'description' => 'string',
            'status' => 'string'
        ]);

        if (Schema::hasTable('client_requirements')) {
            $old = DB::table('client_requirements')->where('id', $id)->first();
            
            DB::table('client_requirements')->where('id', $id)->update(array_merge(
                $request->only(['title', 'description', 'status']),
                ['updated_at' => now()]
            ));

            if (Schema::hasTable('requirement_changes') && $old) {
                DB::table('requirement_changes')->insert([
                    'client_requirement_id' => $id,
                    'project_id' => $old->project_id,
                    'previous_value' => json_encode($old),
                    'updated_value' => json_encode($request->all()),
                    'changed_by' => $request->input('auth_user')['sub'] ?? 1,
                    'created_at' => now()
                ]);
            }

            return response()->json(['status' => 'success']);
        }

        return response()->json(['error' => 'Table not found'], 500);
    }
}
