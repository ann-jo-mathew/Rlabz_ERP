<?php

namespace Modules\Certificates\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Auth\Models\User;
use Modules\Certificates\Models\Certificate;
use Modules\Certificates\Models\FinalProjectDocument;
use Modules\Project\Models\Module;
use Modules\Project\Models\Project;

class CertificatesController extends Controller
{
    protected function currentUserId(Request $request): ?int
    {
        return $request->auth_user['sub'] ?? null;
    }

    protected function hasConfiguredPermissions(Request $request): bool
    {
        return (bool) ($request->auth_user['permissions_configured'] ?? false);
    }

    protected function getPermissions(Request $request): array
    {
        $permissions = $request->auth_user['permissions'] ?? [];

        return is_array($permissions) ? $permissions : [];
    }

    /**
     * Stricter check for endpoints that manage final project documents — only
     * Coordinator (when using role defaults), view-coordinator, or system.admin.
     */
    protected function isCoordinatorAuthorized(Request $request): bool
    {
        $permissions = $this->getPermissions($request);
        if (in_array('system.admin', $permissions, true)) {
            return true;
        }

        $role = $request->auth_user['role'] ?? null;
        if (!$this->hasConfiguredPermissions($request)) {
            return in_array($role, ['admin', 'coordinator'], true);
        }

        return in_array('view-coordinator', $permissions, true);
    }

    protected function generateCertificateNumber(): string
    {
        $year = date('Y');
        do {
            $sequence = str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT);
            $candidate = "CERT-{$year}-{$sequence}";
        } while (Certificate::where('certificate_number', $candidate)->exists());

        return $candidate;
    }

    /**
     * Full Certificates management access (list all, view project/module eligible
     * students, issue certificates, view final documents).
     */
    protected function canManageCertificates(Request $request): bool
    {
        $permissions = $this->getPermissions($request);
        if (in_array('system.admin', $permissions, true)) {
            return true;
        }

        $role = $request->auth_user['role'] ?? null;
        if (!$this->hasConfiguredPermissions($request)) {
            return in_array($role, ['admin', 'coordinator'], true);
        }

        return in_array('view-certificates', $permissions, true)
            || in_array('view-coordinator', $permissions, true);
    }

    /**
     * Read-only access to own certificates (for students or certificate managers).
     */
    protected function canReadOwnCertificates(Request $request): bool
    {
        if ($this->canManageCertificates($request)) {
            return true;
        }

        $role = $request->auth_user['role'] ?? null;
        if (!$this->hasConfiguredPermissions($request)) {
            return $role === 'student';
        }

        return in_array('view-certificates-read', $this->getPermissions($request), true);
    }

    public function index(Request $request)
    {
        if (!$this->canManageCertificates($request)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $certificates = Certificate::with(['project.faculty', 'module', 'student', 'issuer'])->latest('issue_date')->get();

        return response()->json([
            'data' => $certificates,
            'count' => $certificates->count(),
        ]);
    }

    public function show(Request $request, Certificate $certificate)
    {
        if (!$this->canReadOwnCertificates($request)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        if (!$this->canManageCertificates($request)
            && (int) $certificate->student_id !== (int) $this->currentUserId($request)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        return response()->json([
            'data' => $certificate->load(['project.faculty', 'module', 'student', 'issuer']),
        ]);
    }

    public function projectCertificates(Request $request, Project $project)
    {
        if (!$this->canManageCertificates($request)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $certificates = Certificate::with(['module', 'student', 'issuer'])
            ->where('project_id', $project->id)
            ->orderBy('issue_date', 'desc')
            ->get();

        return response()->json(['data' => $certificates]);
    }

    /**
     * The authenticated student's own certificates. Student identity comes only from
     * the JWT (auth_user['sub']), never a route parameter, so a student can never
     * request another student's certificates by manipulating a URL.
     */
    public function myCertificates(Request $request)
    {
        $studentId = $this->currentUserId($request);
        if (!$studentId) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        if (!$this->canReadOwnCertificates($request)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $certificates = Certificate::with(['project.faculty', 'module', 'issuer'])
            ->where('student_id', $studentId)
            ->orderBy('issue_date', 'desc')
            ->get();

        return response()->json(['data' => $certificates]);
    }

    public function studentCertificates(Request $request, User $student)
    {
        if (!$this->canReadOwnCertificates($request)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        if (!$this->canManageCertificates($request)
            && (int) $student->id !== (int) $this->currentUserId($request)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $certificates = Certificate::with(['project', 'module', 'issuer'])
            ->where('student_id', $student->id)
            ->orderBy('issue_date', 'desc')
            ->get();

        return response()->json(['data' => $certificates]);
    }

    /**
     * Students eligible for a certificate for the given module: must have a
     * module_student record for this module (module_student is the source of truth
     * for "was assigned to / completed this module", per the certificate business rule).
     */
    public function moduleEligibleStudents(Request $request, Module $module)
    {
        if (!$this->canManageCertificates($request)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $alreadyCertifiedIds = Certificate::where('module_id', $module->id)->pluck('student_id');

        $students = $module->students()
            ->select('users.id', 'users.name', 'users.email')
            ->whereNotIn('users.id', $alreadyCertifiedIds)
            ->get();

        $message = null;
        if ($module->status !== 'completed') {
            $message = 'This module is not marked completed yet — certificates cannot be issued until it is.';
        } elseif ($students->isEmpty()) {
            $message = $module->students()->count() === 0
                ? 'No students are assigned to this module yet.'
                : 'All students assigned to this module already have a certificate for it.';
        }

        return response()->json([
            'data' => $students,
            'module_status' => $module->status,
            'message' => $message,
        ]);
    }

    public function store(Request $request)
    {
        if (!$this->canManageCertificates($request)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $validated = $request->validate([
            'project_id' => 'required|integer|exists:projects,id',
            'module_id' => 'required|integer|exists:modules,id',
            'student_id' => 'required|integer|exists:users,id',
            'issue_date' => 'nullable|date',
            'certificate_file' => 'nullable|string|max:500',
        ]);

        $project = Project::findOrFail($validated['project_id']);
        $module = Module::findOrFail($validated['module_id']);

        if ((int) $module->project_id !== (int) $project->id) {
            return response()->json(['error' => 'Selected module does not belong to the selected project'], 422);
        }

        if ($module->status !== 'completed') {
            return response()->json(['error' => 'Certificates can only be issued once the module status is completed'], 422);
        }

        $student = User::find($validated['student_id']);
        if (!$student || $student->role !== 'student') {
            return response()->json(['error' => 'Selected user is not a student'], 422);
        }

        $isAssignedToProject = $project->students()->where('users.id', $student->id)->exists();
        if (!$isAssignedToProject) {
            return response()->json(['error' => 'Selected student is not assigned to this project'], 422);
        }

        $isAssignedToModule = $module->students()->where('users.id', $student->id)->exists();
        if (!$isAssignedToModule) {
            return response()->json(['error' => 'Selected student is not assigned to this module'], 422);
        }

        $duplicate = Certificate::where('project_id', $project->id)
            ->where('module_id', $module->id)
            ->where('student_id', $student->id)
            ->exists();
        if ($duplicate) {
            return response()->json(['error' => 'A certificate has already been issued to this student for this module'], 422);
        }

        $issuedBy = $this->currentUserId($request) ?? $request->user()?->id;
        if (!$issuedBy) {
            return response()->json(['error' => 'Unable to identify current user'], 400);
        }

        $certificate = Certificate::create([
            'project_id' => $project->id,
            'module_id' => $module->id,
            'student_id' => $student->id,
            'certificate_number' => $this->generateCertificateNumber(),
            'description' => "Certificate awarded to {$student->name} for successfully completing the {$module->module_name} module of the {$project->title} project.",
            'issue_date' => $validated['issue_date'] ?? now()->toDateString(),
            'certificate_file' => $validated['certificate_file'] ?? null,
            'issued_by' => $issuedBy,
        ]);

        return response()->json([
            'message' => 'Certificate issued successfully',
            'data' => $certificate->load(['project.faculty', 'module', 'student', 'issuer']),
        ], 201);
    }

    /**
     * Final project reports + code handover documentation (final_project_documents),
     * scoped to closed projects only — a final report is only meaningful once a
     * project has gone through the existing closure workflow (ProjectClosure /
     * Project::close()). One row per project (final_project_documents.project_id is
     * unique), so "status" is derived rather than stored: pending (no document row,
     * or neither field filled in), partial (one of the two files present), or
     * completed (both present).
     */
    public function finalDocuments(Request $request)
    {
        if (!$this->canManageCertificates($request)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $projects = Project::where('status', 'closed')
            ->with('closure')
            ->orderBy('title')
            ->get(['id', 'title', 'client_name', 'status']);

        $documents = FinalProjectDocument::whereIn('project_id', $projects->pluck('id'))
            ->get()
            ->keyBy('project_id');

        $data = $projects->map(function ($project) use ($documents) {
            $doc = $documents->get($project->id);
            $hasFinalReport = !empty($doc?->final_report);
            $hasCodeHandover = !empty($doc?->code_handover);

            if ($hasFinalReport && $hasCodeHandover) {
                $status = 'completed';
            } elseif ($hasFinalReport || $hasCodeHandover) {
                $status = 'partial';
            } else {
                $status = 'pending';
            }

            return [
                'project_id' => $project->id,
                'project_title' => $project->title,
                'client_name' => $project->client_name,
                'final_report' => $doc->final_report ?? null,
                'code_handover' => $doc->code_handover ?? null,
                'closure_notes' => $doc->closure_notes ?? null,
                'uploaded_on' => $doc->uploaded_on ?? null,
                'final_status' => $project->closure->final_status ?? null,
                'closure_date' => $project->closure->closure_date ?? null,
                'status' => $status,
            ];
        });

        return response()->json(['data' => $data]);
    }

    /**
     * Create or update the final report / code handover / closure notes for a closed
     * project. Fields omitted from the request preserve their previously saved value
     * (partial submissions are expected — a coordinator may add the final report first
     * and the code handover later).
     */
    public function saveFinalDocument(Request $request, Project $project)
    {
        if (!$this->isCoordinatorAuthorized($request)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        if ($project->status !== 'closed') {
            return response()->json(['error' => 'Final project reports can only be submitted for closed projects.'], 422);
        }

        $validated = $request->validate([
            'final_report' => 'nullable|string|max:500',
            'code_handover' => 'nullable|string|max:500',
            'closure_notes' => 'nullable|string',
        ]);

        if (empty($validated['final_report']) && empty($validated['code_handover']) && empty($validated['closure_notes'])) {
            return response()->json(['error' => 'Please provide at least one of final report, code handover, or closure notes.'], 422);
        }

        $existing = FinalProjectDocument::where('project_id', $project->id)->first();

        $document = FinalProjectDocument::updateOrCreate(
            ['project_id' => $project->id],
            [
                'final_report' => $validated['final_report'] ?? $existing->final_report ?? null,
                'code_handover' => $validated['code_handover'] ?? $existing->code_handover ?? null,
                'closure_notes' => $validated['closure_notes'] ?? $existing->closure_notes ?? null,
                'uploaded_on' => now(),
            ]
        );

        return response()->json([
            'message' => 'Final project document saved successfully',
            'data' => $document,
        ]);
    }
}
