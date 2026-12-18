<?php

namespace Modules\Design\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;

class DesignController extends Controller
{
    /**
     * Resolve authenticated user object from JwtMiddleware payload (array or object).
     */
    protected function resolveAuthUser(Request $request): ?object
    {
        $raw = $request->attributes->get('auth_user')
            ?? $request->get('auth_user')
            ?? $request->input('auth_user');

        if (!$raw) {
            return null;
        }
        if (is_array($raw)) {
            $id = $raw['sub'] ?? ($raw['id'] ?? null);
            return (object) array_merge($raw, ['id' => $id]);
        }
        if (is_object($raw)) {
            if (!isset($raw->id) && isset($raw->sub)) {
                $raw->id = $raw->sub;
            }
            return $raw;
        }
        return null;
    }

    protected function requireAuthUser(Request $request): object
    {
        $user = $this->resolveAuthUser($request);
        if (!$user || empty($user->id)) {
            abort(401, 'Unauthorized');
        }
        return $user;
    }

    /**
     * Helper to log audit actions immutably
     */
    protected function logAudit($ticketId, $userId, $action, $prev = null, $new = null, $reason = null)
    {
        if (empty($userId)) {
            abort(401, 'Unauthorized');
        }

        DB::table('design_audit_logs')->insert([
            'ticket_id' => $ticketId,
            'user_id' => $userId,
            'action' => $action,
            'previous_value' => is_array($prev) ? json_encode($prev) : (string)$prev,
            'new_value' => is_array($new) ? json_encode($new) : (string)$new,
            'reason' => $reason,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
    }

    /**
     * Resolve project access scope for a user without N+1 queries.
     */
    protected function resolveUserProjectScope(?object $auth): array
    {
        if (!$auth) {
            return ['global' => false, 'assignedIds' => []];
        }
        $role = $auth->role ?? null;
        $perms = is_array($auth->permissions ?? null) ? $auth->permissions : [];
        $hasGlobal = in_array('system.admin', $perms, true)
            || in_array('project.view_global', $perms, true)
            || (in_array($role, ['admin', 'director', 'coordinator', 'developer'], true)
                && (empty($auth->permissions_configured) || in_array('view-projects', $perms, true)));

        if ($hasGlobal) {
            return ['global' => true, 'assignedIds' => []];
        }

        $userId = $auth->id ?? $auth->sub ?? null;
        $assignedIds = [];
        if ($userId) {
            $studentIds = DB::table('project_student')
                ->where('student_id', $userId)
                ->pluck('project_id')
                ->all();
            $facultyIds = DB::table('project_faculty')
                ->where('faculty_id', $userId)
                ->pluck('project_id')
                ->all();
            $assignedIds = array_values(array_unique(array_map('intval', array_merge($studentIds, $facultyIds))));
        }

        return ['global' => false, 'assignedIds' => $assignedIds];
    }

    /**
     * Normalize project relationship metadata on a ticket or linked asset.
     */
    protected function normalizeProjectMetadata(object $item, array $projectScope, bool $allowStandaloneNull = false): object
    {
        $fields = is_array($item->type_specific_fields ?? null)
            ? $item->type_specific_fields
            : (json_decode($item->type_specific_fields ?? '{}', true) ?: []);

        if ($allowStandaloneNull && empty($item->project_id) && empty($item->source_ticket_id)) {
            $item->project_relation_type = null;
            $item->external_project_name = null;
            $item->project_relation_notes = null;
            $item->can_view_project = false;
            return $item;
        }

        if (!empty($item->project_id) && !empty($item->project_title)) {
            $relationType = 'erp';
        } elseif (($fields['project_relation_type'] ?? null) === 'external' || !empty($fields['external_project_name'])) {
            $relationType = 'external';
        } elseif (($fields['project_relation_type'] ?? null) === 'general' || !empty($fields['project_relation_notes'])) {
            $relationType = 'general';
        } else {
            $relationType = 'none';
        }

        $item->project_relation_type = $relationType;
        $item->external_project_name = $relationType === 'external' ? ($fields['external_project_name'] ?? null) : null;
        $item->project_relation_notes = $relationType === 'general' ? ($fields['project_relation_notes'] ?? null) : null;
        $item->can_view_project = $relationType === 'erp' && (
            !empty($projectScope['global'])
            || in_array((int) $item->project_id, $projectScope['assignedIds'] ?? [], true)
        );

        return $item;
    }

    /**
     * Helper to trigger notification in shared notifications system
     */
    protected function notifyUser($ticketId, $userId, $event, $title, $message)
    {
        if ($userId) {
            $userExists = DB::table('users')->where('id', $userId)->exists();
            if ($userExists) {
                $urgency = 'normal';
                if (stripos($event, 'urgent') !== false || stripos($event, 'revision') !== false || stripos($event, 'rejected') !== false) {
                    $urgency = 'urgent';
                } elseif (stripos($event, 'new') !== false || stripos($event, 'assigned') !== false || stripos($event, 'submitted') !== false) {
                    $urgency = 'high';
                }

                DB::table('notifications')->insert([
                    'user_id' => $userId,
                    'project_id' => null,
                    'type' => 'design',
                    'urgency' => $urgency,
                    'message' => "{$title}: {$message}",
                    'is_read' => 0,
                    'created_at' => Carbon::now(),
                    'updated_at' => Carbon::now(),
                ]);
            }
        }
    }

    /**
     * @route GET /api/design/dashboard
     * Dashboard KPIs & role-oriented summaries (PDF Module 10)
     */
    public function getDashboard(Request $request)
    {
        $user = $this->requireAuthUser($request);
        $role = $user->role ?? 'design_head';
        $userId = $user->id;
        $projectScope = $this->resolveUserProjectScope($user);

        $allTickets = DB::table('design_tickets')
            ->leftJoin('projects', 'design_tickets.project_id', '=', 'projects.id')
            ->select(
                'design_tickets.*',
                'projects.title as project_title',
                'projects.client_name as project_client_name',
                'projects.status as project_status'
            )
            ->get()
            ->map(function ($t) use ($projectScope) {
                $t->type_specific_fields = json_decode($t->type_specific_fields ?? '{}', true) ?: [];
                return $this->normalizeProjectMetadata($t, $projectScope);
            });

        $openTicketsCount = $allTickets->whereNotIn('status', ['Approved', 'Closed', 'Cancelled'])->count();
        $unassignedCount = $allTickets->whereNull('assigned_to')->whereNotIn('status', ['Closed', 'Cancelled'])->count();
        $inReviewCount = $allTickets->where('status', 'In Review')->count();
        $submittedCount = $allTickets->where('status', 'Submitted')->count();
        $revisionCount = $allTickets->where('status', 'Revision')->count();
        $urgentCount = $allTickets->where('priority', 'urgent')->whereNotIn('status', ['Approved', 'Closed', 'Cancelled'])->count();

        // Overdue count (required_by < now and not approved/closed)
        $overdueCount = $allTickets->filter(function ($t) {
            return !in_array($t->status, ['Approved', 'Closed', 'Cancelled']) && Carbon::parse($t->required_by)->isPast();
        })->count();

        // Role-specific slices:
        // Designer: my open tickets, due today & this week, revision rate
        $myTickets = $allTickets->where('assigned_to', $userId);
        $myOpenTickets = $myTickets->whereNotIn('status', ['Approved', 'Closed', 'Cancelled'])->values();
        $myDueThisWeek = $myTickets->filter(function ($t) {
            return !in_array($t->status, ['Approved', 'Closed']) && Carbon::parse($t->required_by)->isBetween(now(), now()->addDays(7));
        })->values();

        // Requester: status of everything I raised
        $myRaisedTickets = $allTickets->where('requester_id', $userId)->values();

        $stats = [
            'totalTickets' => $allTickets->count(),
            'openTickets' => $openTicketsCount,
            'unassignedQueue' => $unassignedCount,
            'approvalsPending' => $inReviewCount + $submittedCount,
            'revisionsActive' => $revisionCount,
            'urgentPriority' => $urgentCount,
            'overdueCount' => $overdueCount,
            'assetCount' => DB::table('design_assets')->count(),
        ];

        // Recent Activity Stream from Audit Log
        $activities = DB::table('design_audit_logs')
            ->leftJoin('users', 'design_audit_logs.user_id', '=', 'users.id')
            ->leftJoin('design_tickets', 'design_audit_logs.ticket_id', '=', 'design_tickets.id')
            ->select(
                'design_audit_logs.*',
                'users.name as actor_name',
                'design_tickets.ticket_number',
                'design_tickets.title as ticket_title'
            )
            ->orderBy('design_audit_logs.created_at', 'desc')
            ->limit(10)
            ->get();

        return response()->json([
            'status' => 'success',
            'role' => $role,
            'stats' => $stats,
            'designerWorkload' => [
                'myOpenCount' => $myOpenTickets->count(),
                'myDueThisWeek' => $myDueThisWeek->count(),
                'myTickets' => $myOpenTickets,
            ],
            'requesterOverview' => [
                'myRaisedCount' => $myRaisedTickets->count(),
                'myTickets' => $myRaisedTickets,
            ],
            'activities' => $activities,
        ]);
    }

    /**
     * @route GET /api/design/tickets
     */
    public function getTickets(Request $request)
    {
        $query = DB::table('design_tickets')
            ->leftJoin('users as requesters', 'design_tickets.requester_id', '=', 'requesters.id')
            ->leftJoin('users as designers', 'design_tickets.assigned_to', '=', 'designers.id')
            ->leftJoin('projects', 'design_tickets.project_id', '=', 'projects.id')
            ->leftJoin('design_versions', 'design_tickets.current_version_id', '=', 'design_versions.id')
            ->select(
                'design_tickets.*',
                'projects.title as project_title',
                'projects.client_name as project_client_name',
                'projects.status as project_status',
                'requesters.name as requester_name',
                'requesters.email as requester_email',
                'designers.name as assigned_to_name',
                'design_versions.file_url as current_preview_url',
                'design_versions.file_name as current_version_file_name',
                'design_versions.file_type as current_version_file_type',
                'design_versions.version_number as current_version_number',
                'design_versions.created_at as current_version_submitted_at',
                DB::raw('(SELECT COUNT(*) FROM design_versions as dv_count WHERE dv_count.ticket_id = design_tickets.id) as versions_count')
            );

        // Enforce student-level scoping if authenticated user is a student
        $auth = $this->resolveAuthUser($request);
        $userRole = is_object($auth) ? ($auth->role ?? null) : (is_array($auth) ? ($auth['role'] ?? null) : null);
        $userId = is_object($auth) ? ($auth->id ?? $auth->sub ?? null) : (is_array($auth) ? ($auth['id'] ?? $auth['sub'] ?? null) : null);
        if ($userRole === 'student' && $userId) {
            $query->where('design_tickets.assigned_to', $userId);
        }

        if ($request->has('status') && $request->status !== 'all') {
            $query->where('design_tickets.status', $request->status);
        }
        if ($request->has('work_type') && $request->work_type !== 'all') {
            $query->where('design_tickets.work_type', $request->work_type);
        }
        if ($request->has('priority') && $request->priority !== 'all') {
            $query->where('design_tickets.priority', $request->priority);
        }
        $projectFilter = $request->query('project_id');
        if ($request->has('project_id') && $projectFilter !== 'all') {
            if (is_numeric($projectFilter)) {
                $query->where('design_tickets.project_id', (int) $projectFilter);
            } elseif (in_array($projectFilter, ['external', 'general', 'none'], true)) {
                $query->whereNull('design_tickets.project_id');
            }
        }
        if ($request->has('search') && !empty($request->search)) {
            $s = '%' . $request->search . '%';
            $query->where(function ($q) use ($s) {
                $q->where('design_tickets.ticket_number', 'like', $s)
                  ->orWhere('design_tickets.title', 'like', $s)
                  ->orWhere('design_tickets.final_copy', 'like', $s)
                  ->orWhere('design_tickets.requesting_division', 'like', $s)
                  ->orWhere('projects.title', 'like', $s);
            });
        }

        $tickets = $query->orderByRaw('COALESCE(design_tickets.updated_at, design_tickets.created_at) DESC')->get();

        $projectScope = $this->resolveUserProjectScope($auth);

        // Decode JSON fields & normalize project linkage
        $tickets->transform(function ($item) use ($projectScope) {
            $item->type_specific_fields = json_decode($item->type_specific_fields ?? '{}', true) ?: [];
            $item->attachments = json_decode($item->attachments ?? '[]', true);
            $item->collaborators = json_decode($item->collaborators ?? '[]', true);
            return $this->normalizeProjectMetadata($item, $projectScope);
        });

        if (in_array($projectFilter, ['external', 'general', 'none'], true)) {
            $tickets = $tickets->where('project_relation_type', $projectFilter)->values();
        }

        return response()->json([
            'status' => 'success',
            'data' => $tickets,
        ]);
    }

    /**
     * @route POST /api/design/tickets
     * PDF Module 3: Request Intake (Dynamic 3-step brief)
     */
    public function createTicket(Request $request)
    {
        $validated = $request->validate([
            'work_type' => 'required|string|in:poster,social_creative,video_motion,presentation,other',
            'title' => 'required|string|max:255',
            'project_id' => 'nullable|integer|exists:projects,id',
            'project_relation_type' => 'nullable|in:none,erp,external,general',
            'external_project_name' => 'nullable|string|max:150',
            'project_relation_notes' => 'nullable|string|max:500',
            'brand_kit_name' => 'nullable|string|max:150',
            'purpose' => 'nullable|string',
            'requesting_division' => 'required|string|max:100', // Teaching & Academics, Training & Placement, Design & Branding, AI-Ops Division
            'target_audience' => 'nullable|string|max:255',
            'publishing_channel' => 'nullable|string|max:255',
            'required_by' => 'required|date',
            'priority' => 'required|in:normal,high,urgent',
            'final_copy' => 'nullable|string', // copy-pasted directly so searchable
            'reference_links' => 'nullable|string',
            'attachments' => 'nullable|array',
            'brand_constraints' => 'nullable|string',
            'type_specific_fields' => 'nullable|array',
        ]);

        $divisionMap = [
            'teaching' => 'Teaching & Academics',
            'training' => 'Training & Placement',
            'design' => 'Design & Branding',
            'ai_ops' => 'AI-Ops Division',
            'Teaching & Academics' => 'Teaching & Academics',
            'Training & Placement' => 'Training & Placement',
            'Design & Branding' => 'Design & Branding',
            'AI-Ops Division' => 'AI-Ops Division',
        ];
        $standardDivision = $divisionMap[$validated['requesting_division']] ?? $validated['requesting_division'];

        $auth = $this->resolveAuthUser($request);
        $requesterId = $auth->id ?? 3;

        if (!empty($validated['brand_kit_name'])) {
            $selectedKit = DB::table('design_brand_kits')
                ->where('name', $validated['brand_kit_name'])
                ->orWhere('slug', $validated['brand_kit_name'])
                ->first();
            if ($selectedKit && !$selectedKit->is_active) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Brand Kit '{$selectedKit->name}' is archived and cannot be used for new design requests.",
                ], 422);
            }
        }

        $relationType = $validated['project_relation_type'] ?? (!empty($validated['project_id']) ? 'erp' : 'none');
        $resolvedProjectId = ($relationType === 'erp' && !empty($validated['project_id'])) ? (int) $validated['project_id'] : null;

        $typeSpecificFields = is_array($validated['type_specific_fields'] ?? null) ? $validated['type_specific_fields'] : [];
        $typeSpecificFields['project_relation_type'] = $relationType;
        if ($relationType === 'external' && !empty($validated['external_project_name'])) {
            $typeSpecificFields['external_project_name'] = trim($validated['external_project_name']);
        }
        if ($relationType === 'general' && !empty($validated['project_relation_notes'])) {
            $typeSpecificFields['project_relation_notes'] = trim($validated['project_relation_notes']);
        }

        $created = DB::transaction(function () use ($validated, $standardDivision, $requesterId, $resolvedProjectId, $typeSpecificFields) {
            $year = date('Y');
            $lastTicket = DB::table('design_tickets')
                ->where('ticket_number', 'like', "DSN-{$year}-%")
                ->orderBy('id', 'desc')
                ->lockForUpdate()
                ->first();

            $nextSeq = 1;
            if ($lastTicket) {
                $parts = explode('-', $lastTicket->ticket_number);
                $nextSeq = intval(end($parts)) + 1;
            }
            $ticketNumber = sprintf("DSN-%s-%04d", $year, $nextSeq);

            $now = Carbon::now();
            $ticketId = DB::table('design_tickets')->insertGetId([
                'ticket_number' => $ticketNumber,
                'work_type' => $validated['work_type'],
                'project_id' => $resolvedProjectId,
                'brand_kit_name' => $validated['brand_kit_name'] ?? 'RLabZ Core Platform',
                'title' => $validated['title'],
                'purpose' => $validated['purpose'] ?? null,
                'requester_id' => $requesterId,
                'requesting_division' => $standardDivision,
                'target_audience' => $validated['target_audience'] ?? null,
                'publishing_channel' => $validated['publishing_channel'] ?? null,
                'required_by' => Carbon::parse($validated['required_by'])->endOfDay(),
                'committed_delivery_date' => null,
                'priority' => $validated['priority'],
                'final_copy' => $validated['final_copy'] ?? null,
                'reference_links' => $validated['reference_links'] ?? null,
                'attachments' => isset($validated['attachments']) ? json_encode($validated['attachments']) : null,
                'brand_constraints' => $validated['brand_constraints'] ?? null,
                'type_specific_fields' => !empty($typeSpecificFields) ? json_encode($typeSpecificFields) : null,
                'status' => 'New',
                'ball_is_with' => 'Design Lead',
                'assigned_to' => null,
                'collaborators' => null,
                'estimated_hours' => 0,
                'actual_hours_logged' => 0,
                'revision_count' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            // Immutable Audit Log entry
            $this->logAudit($ticketId, $requesterId, 'created', null, 'New', 'Request submitted via 3-step intake brief');

            return ['id' => $ticketId, 'number' => $ticketNumber];
        });

        // Notify Design Heads awaiting allocation
        $designHeads = DB::table('users')->where('role', 'design_head')->pluck('id');
        if ($designHeads->isEmpty()) {
            $designHeads = collect([17]);
        }
        foreach ($designHeads as $dhId) {
            $this->notifyUser(
                $created['id'],
                $dhId,
                'New request awaiting allocation',
                "New Brief: {$created['number']}",
                "{$validated['title']} submitted by division {$validated['requesting_division']}. Awaiting assignment."
            );
        }

        return response()->json([
            'status' => 'success',
            'message' => "Ticket {$created['number']} created successfully.",
            'ticket_id' => $created['id'],
            'ticket_number' => $created['number'],
        ], 201);
    }

    /**
     * @route GET /api/design/tickets/{id}
     * Get ticket details with versions, comments, and audit timeline
     */
    public function getTicketDetail(Request $request, $id)
    {
        $ticket = DB::table('design_tickets')
            ->leftJoin('users as requesters', 'design_tickets.requester_id', '=', 'requesters.id')
            ->leftJoin('users as designers', 'design_tickets.assigned_to', '=', 'designers.id')
            ->leftJoin('projects', 'design_tickets.project_id', '=', 'projects.id')
            ->where(function($q) use ($id) {
                $q->where('design_tickets.id', $id)->orWhere('design_tickets.ticket_number', $id);
            })
            ->select(
                'design_tickets.*',
                'projects.title as project_title',
                'projects.client_name as project_client_name',
                'projects.status as project_status',
                'projects.project_type as project_type',
                'requesters.name as requester_name',
                'requesters.email as requester_email',
                'designers.name as assigned_to_name',
                'designers.email as assigned_to_email'
            )
            ->first();

        if (!$ticket) {
            return response()->json(['status' => 'error', 'message' => 'Ticket not found'], 404);
        }

        // Enforce role-based access: Students can only view tickets assigned to them
        $auth = $this->resolveAuthUser($request);
        if ($auth && $auth->role === 'student') {
            if ($ticket->assigned_to != $auth->id) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Unauthorized ticket access. You are only permitted to view tickets assigned to your account.'
                ], 403);
            }
        }

        $ticket->type_specific_fields = json_decode($ticket->type_specific_fields ?? '{}', true) ?: [];
        $ticket->attachments = json_decode($ticket->attachments ?? '[]', true);
        $ticket->collaborators = json_decode($ticket->collaborators ?? '[]', true);
        $this->normalizeProjectMetadata($ticket, $this->resolveUserProjectScope($auth));

        $ticketId = $ticket->id;

        // Fetch sequential versions (V1, V2, V3)
        $versions = DB::table('design_versions')
            ->leftJoin('users', 'design_versions.uploader_id', '=', 'users.id')
            ->where('ticket_id', $ticketId)
            ->select('design_versions.*', 'users.name as uploader_name')
            ->orderBy('version_number', 'asc')
            ->get();

        // Fetch threaded comments grouped or ordered
        $comments = DB::table('design_comments')
            ->leftJoin('users', 'design_comments.user_id', '=', 'users.id')
            ->leftJoin('users as resolvers', 'design_comments.resolved_by', '=', 'resolvers.id')
            ->where('ticket_id', $ticketId)
            ->select('design_comments.*', 'users.name as author_name', 'resolvers.name as resolver_name')
            ->orderBy('created_at', 'asc')
            ->get();

        // Fetch brand kit guidelines if applicable
        $brandKit = null;
        if (!empty($ticket->brand_kit_name)) {
            $brandKit = DB::table('design_brand_kits')
                ->where('name', $ticket->brand_kit_name)
                ->orWhere('name', 'like', "%{$ticket->brand_kit_name}%")
                ->orWhere('slug', $ticket->brand_kit_name)
                ->first();
            if ($brandKit) {
                $rawColors = $brandKit->brand_colors ?? ($brandKit->color_palette ?? null);
                $rawType = $brandKit->typography ?? ($brandKit->typography_rules ?? null);
                $rawLogos = $brandKit->downloadable_kits ?? ($brandKit->logo_assets ?? null);

                $brandKit->color_palette = is_string($rawColors) ? json_decode($rawColors, true) : ($rawColors ?: []);
                $brandKit->typography_rules = is_string($rawType) ? json_decode($rawType, true) : ($rawType ?: []);
                $brandKit->logo_assets = is_string($rawLogos) ? json_decode($rawLogos, true) : ($rawLogos ?: []);
            }
        }

        // Fetch ticket chronological audit strip (PDF Module 11)
        $auditLogs = DB::table('design_audit_logs')
            ->leftJoin('users', 'design_audit_logs.user_id', '=', 'users.id')
            ->where('ticket_id', $ticketId)
            ->select('design_audit_logs.*', 'users.name as actor_name')
            ->orderBy('created_at', 'desc')
            ->get();

        // Fetch recorded work logs for this ticket (preserving historical actual_hours_logged baseline)
        $workLogs = DB::table('design_work_logs')
            ->leftJoin('users', 'design_work_logs.user_id', '=', 'users.id')
            ->where('ticket_id', $ticketId)
            ->select('design_work_logs.*', 'users.name as actor_name')
            ->orderBy('work_date', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        return response()->json([
            'status' => 'success',
            'ticket' => $ticket,
            'versions' => $versions,
            'comments' => $comments,
            'auditLogs' => $auditLogs,
            'workLogs' => $workLogs,
            'brand_kit' => $brandKit,
            'brandKit' => $brandKit,
        ]);
    }

    /**
     * @route POST /api/design/tickets/{id}/assign
     * PDF Module 4: Assignment & Scheduling (Workload-aware allocation, committed date distinct from requested date)
     */
    public function assignTicket(Request $request, $id)
    {
        $auth = $this->resolveAuthUser($request);
        if ($auth && $auth->role === 'student') {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden: Students cannot assign or reassign creative tickets.'
            ], 403);
        }

        $validated = $request->validate([
            'assigned_to' => 'required|exists:users,id',
            'committed_delivery_date' => 'required|date',
            'estimated_hours' => 'nullable|numeric|min:0.5',
            'collaborators' => 'nullable|array',
            'reason' => 'nullable|string', // mandatory on reassignment
        ]);

        $ticket = DB::table('design_tickets')->where('id', $id)->first();
        if (!$ticket) {
            return response()->json(['status' => 'error', 'message' => 'Ticket not found'], 404);
        }

        // Prevent assignment to inactive designers (PDF Module 1 & 4)
        $assigneeProfile = DB::table('design_user_profiles')->where('user_id', $validated['assigned_to'])->first();
        if ($assigneeProfile && !$assigneeProfile->is_active) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cannot assign ticket to an inactive designer. Please activate their profile or select an active designer.',
            ], 422);
        }

        $actorId = $this->requireAuthUser($request)->id;

        $isReassignment = !empty($ticket->assigned_to) && $ticket->assigned_to != $validated['assigned_to'];
        if ($isReassignment && empty($validated['reason'])) {
            return response()->json([
                'status' => 'error',
                'message' => 'Reassignment requires a mandatory reason recorded in the audit log.',
            ], 422);
        }

        $prevDesignerId = $ticket->assigned_to;
        $prevDesigner = $prevDesignerId ? DB::table('users')->where('id', $prevDesignerId)->value('name') : 'Unassigned';
        $newDesigner = DB::table('users')->where('id', $validated['assigned_to'])->value('name');
        $oldCommitted = $ticket->committed_delivery_date;
        $newCommitted = Carbon::parse($validated['committed_delivery_date'])->format('Y-m-d');
        $deadlineChanged = !empty($oldCommitted) && Carbon::parse($oldCommitted)->format('Y-m-d') !== $newCommitted;

        DB::transaction(function () use ($id, $validated, $ticket, $isReassignment, $prevDesigner, $newDesigner, $actorId) {
            DB::table('design_tickets')->where('id', $id)->update([
                'assigned_to' => $validated['assigned_to'],
                'committed_delivery_date' => Carbon::parse($validated['committed_delivery_date']),
                'estimated_hours' => $validated['estimated_hours'] ?? $ticket->estimated_hours,
                'collaborators' => isset($validated['collaborators']) ? json_encode($validated['collaborators']) : $ticket->collaborators,
                'status' => ($ticket->status === 'New') ? 'Assigned' : $ticket->status,
                'ball_is_with' => 'Designer',
                'updated_at' => Carbon::now(),
            ]);

            $auditAction = $isReassignment ? 'reassigned' : 'assigned';
            $reason = $validated['reason'] ?? ($isReassignment ? 'Lead reassigned ticket' : 'Initial workload allocation');
            $this->logAudit($id, $actorId, $auditAction, $prevDesigner, $newDesigner, $reason);
        });

        // 1. Notify newly assigned Designer
        $this->notifyUser(
            $id,
            $validated['assigned_to'],
            $isReassignment ? 'Ticket reassigned to you' : 'New ticket assigned to you',
            $isReassignment ? "Reassigned: {$ticket->ticket_number}" : "Assigned: {$ticket->ticket_number}",
            "You are assigned to '{$ticket->title}'. Committed delivery date: {$validated['committed_delivery_date']}."
        );

        // 2. Notify Requester
        if ($ticket->requester_id) {
            $this->notifyUser(
                $id,
                $ticket->requester_id,
                'Ticket assigned to designer',
                "Assigned: {$ticket->ticket_number}",
                "Your request '{$ticket->title}' has been assigned to {$newDesigner} with committed delivery by {$validated['committed_delivery_date']}."
            );
        }

        // 3. If reassignment, notify previously assigned designer
        if ($isReassignment && $prevDesignerId && $prevDesignerId != $validated['assigned_to']) {
            $this->notifyUser(
                $id,
                $prevDesignerId,
                'Ticket reassigned',
                "Reassigned: {$ticket->ticket_number}",
                "Ticket '{$ticket->title}' was reassigned to {$newDesigner}. Reason: " . ($validated['reason'] ?? 'Workload rebalance')
            );
        }

        // 4. If committed deadline was modified, notify both
        if ($deadlineChanged) {
            $this->notifyUser(
                $id,
                $validated['assigned_to'],
                'Committed deadline changed',
                "Deadline Updated: {$ticket->ticket_number}",
                "Committed delivery date set to {$validated['committed_delivery_date']}."
            );
            if ($ticket->requester_id) {
                $this->notifyUser(
                    $id,
                    $ticket->requester_id,
                    'Committed deadline changed',
                    "Deadline Updated: {$ticket->ticket_number}",
                    "Committed delivery date set to {$validated['committed_delivery_date']}."
                );
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => "Ticket {$ticket->ticket_number} assigned to {$newDesigner}.",
        ]);
    }

    /**
     * @route PATCH /api/design/tickets/{id}/status
     * Lifecycle status transitions (On Hold, Cancelled, In Progress, etc.)
     */
    public function updateTicketStatus(Request $request, $id)
    {
        $validated = $request->validate([
            'status' => 'required|string|in:New,Assigned,In Progress,Submitted,In Review,Revision,Approved,Closed,On Hold,Cancelled',
            'reason' => 'nullable|string',
            'actual_hours' => 'nullable|numeric',
        ]);

        $ticket = DB::table('design_tickets')->where('id', $id)->first();
        if (!$ticket) {
            return response()->json(['status' => 'error', 'message' => 'Ticket not found'], 404);
        }

        // On Hold and Cancelled require a stated reason (PDF Module 4/5)
        if (in_array($validated['status'], ['On Hold', 'Cancelled']) && empty($validated['reason'])) {
            return response()->json([
                'status' => 'error',
                'message' => "A stated reason is mandatory when placing a ticket {$validated['status']}.",
            ], 422);
        }

        $auth = $this->resolveAuthUser($request);
        // Designers cannot close or approve their own tickets
        if (in_array($validated['status'], ['Approved', 'Closed'])) {
            if ($auth && $auth->role === 'student') {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Forbidden: Designers cannot approve or close creative tickets.',
                ], 403);
            }
            if ($auth && $ticket->assigned_to && $auth->id == $ticket->assigned_to) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Forbidden: Assigned designers cannot approve or close their own tickets.',
                ], 403);
            }
        }

        $ballMap = [
            'New' => 'Design Lead',
            'Assigned' => 'Designer',
            'In Progress' => 'Designer',
            'Submitted' => 'Requester',
            'In Review' => 'Requester',
            'Revision' => 'Designer',
            'Approved' => 'Design Lead',
            'Closed' => '-',
            'On Hold' => 'Design Lead',
            'Cancelled' => '-',
        ];

        $updateData = [
            'status' => $validated['status'],
            'ball_is_with' => $ballMap[$validated['status']] ?? 'Designer',
            'updated_at' => Carbon::now(),
        ];

        if ($validated['status'] === 'On Hold') {
            $updateData['on_hold_reason'] = $validated['reason'];
        }
        if ($validated['status'] === 'Cancelled') {
            $updateData['cancellation_reason'] = $validated['reason'];
        }
        if (isset($validated['actual_hours'])) {
            $updateData['actual_hours_logged'] = $validated['actual_hours'];
        }

        $actorId = $this->requireAuthUser($request)->id;
        $oldStatus = $ticket->status;
        $newStatus = $validated['status'];

        DB::transaction(function () use ($id, $ticket, $updateData, $validated, $actorId, $oldStatus, $newStatus) {
            // Auto-archive to Asset Library if moving to Closed
            if ($validated['status'] === 'Closed' && $ticket->status !== 'Closed') {
                $this->archiveTicketToAssets($ticket);
            }

            DB::table('design_tickets')->where('id', $id)->update($updateData);

            $this->logAudit($id, $actorId, 'status_change', $oldStatus, $newStatus, $validated['reason'] ?? null);
        });

        // Notify Designer & Requester of status transition
        $statusMsg = "Ticket {$ticket->ticket_number} moved from {$oldStatus} to {$newStatus}." . (!empty($validated['reason']) ? " Reason: {$validated['reason']}" : "");
        if ($ticket->assigned_to && $ticket->assigned_to != $actorId) {
            $this->notifyUser($id, $ticket->assigned_to, 'Status changed to ' . $newStatus, "Status Update: {$ticket->ticket_number}", $statusMsg);
        }
        if ($ticket->requester_id && $ticket->requester_id != $actorId) {
            $this->notifyUser($id, $ticket->requester_id, 'Status changed to ' . $newStatus, "Status Update: {$ticket->ticket_number}", $statusMsg);
        }

        return response()->json([
            'status' => 'success',
            'message' => "Ticket {$ticket->ticket_number} status updated to {$validated['status']}.",
        ]);
    }

    /**
     * @route POST /api/design/tickets/{id}/versions
     * PDF Module 6: Sequential versions under single ticket (V1, V2, V3)
     */
    public function uploadVersion(Request $request, $id)
    {
        $ticket = DB::table('design_tickets')->where('id', $id)->first();
        if (!$ticket) {
            return response()->json(['status' => 'error', 'message' => 'Ticket not found'], 404);
        }

        $auth = $this->resolveAuthUser($request);

        // Check if student is assigned to this ticket
        if ($auth && $auth->role === 'student') {
            if ($ticket->assigned_to != $auth->id) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Forbidden: You are only authorized to upload deliverables for tickets assigned to you.'
                ], 403);
            }
        }

        // Check ticket status
        if (in_array($ticket->status, ['Approved', 'Closed', 'Cancelled'])) {
            return response()->json([
                'status' => 'error',
                'message' => "Cannot upload versions to a ticket marked as {$ticket->status}."
            ], 403);
        }

        $changeNotes = $request->input('change_notes') ?? $request->input('change_summary');
        if (empty($changeNotes) || !is_string($changeNotes)) {
            return response()->json(['status' => 'error', 'message' => 'Change notes describing what was updated are required.'], 422);
        }

        $fileUrl = $request->input('file_url');
        $fileName = $request->input('file_name');
        $fileType = $request->input('file_type', 'image');
        $fileSizeKb = 0;

        if ($request->hasFile('file')) {
            $request->validate([
                'file' => 'required|file|max:51200|mimes:png,jpg,jpeg,webp,svg,pdf,mp4,webm,zip,tar,gz',
            ]);
            $uploaded = $request->file('file');
            $fileName = $uploaded->getClientOriginalName();
            $fileSizeKb = (int)ceil($uploaded->getSize() / 1024);
            $mime = $uploaded->getMimeType();
            if (str_starts_with($mime, 'image/')) $fileType = 'image';
            elseif (str_starts_with($mime, 'video/')) $fileType = 'video';
            elseif ($mime === 'application/pdf') $fileType = 'pdf';
            else $fileType = 'archive';

            $path = $uploaded->store('design_deliverables', 'public');
            $fileUrl = '/storage/' . ltrim($path, '/');
        } elseif (!empty($fileUrl)) {
            if (!filter_var($fileUrl, FILTER_VALIDATE_URL) && !str_starts_with($fileUrl, '/')) {
                return response()->json(['status' => 'error', 'message' => 'A valid deliverable file or URL is required.'], 422);
            }
            if (empty($fileName)) $fileName = 'Deliverable_URL';
        } else {
            return response()->json(['status' => 'error', 'message' => 'Please select a deliverable file or enter a valid URL.'], 422);
        }

        $uploaderId = $auth->id ?? ($ticket->assigned_to ?? 6);

        $res = DB::transaction(function () use ($id, $uploaderId, $fileUrl, $fileName, $fileType, $fileSizeKb, $changeNotes) {
            // Determine next sequential version number
            $lastVersion = DB::table('design_versions')->where('ticket_id', $id)->lockForUpdate()->max('version_number');
            $versionNum = ($lastVersion ?? 0) + 1;

            // Reset previous is_current flags
            DB::table('design_versions')->where('ticket_id', $id)->update(['is_current' => false]);

            $now = Carbon::now();
            $versionId = DB::table('design_versions')->insertGetId([
                'ticket_id' => $id,
                'version_number' => $versionNum,
                'uploader_id' => $uploaderId,
                'file_url' => $fileUrl,
                'file_name' => $fileName ?? "Deliverable_V{$versionNum}",
                'file_type' => $fileType,
                'file_size_kb' => $fileSizeKb ?: 1024,
                'change_notes' => $changeNotes,
                'is_current' => true,
                'is_approved' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            // Transition ticket to 'Submitted' and set ball to Design Lead
            DB::table('design_tickets')->where('id', $id)->update([
                'current_version_id' => $versionId,
                'status' => 'Submitted',
                'ball_is_with' => 'Design Lead',
                'updated_at' => $now,
            ]);

            $this->logAudit($id, $uploaderId, 'version_upload', "V" . ($versionNum - 1), "V{$versionNum}", $changeNotes);

            return ['version_id' => $versionId, 'version_number' => $versionNum];
        });

        $versionNum = $res['version_number'];

        // Notify Requester that version is ready for review
        if ($ticket->requester_id) {
            $this->notifyUser(
                $id,
                $ticket->requester_id,
                'Version submitted, approval pending',
                "V{$versionNum} Ready for Review: {$ticket->ticket_number}",
                "A new version V{$versionNum} has been uploaded for '{$ticket->title}'. Please review and approve or request revisions."
            );
        }

        // Notify Design Heads
        $designHeads = DB::table('users')->where('role', 'design_head')->pluck('id');
        foreach ($designHeads as $dhId) {
            if ($dhId != $uploaderId) {
                $this->notifyUser(
                    $id,
                    $dhId,
                    'Version submitted',
                    "V{$versionNum} Submitted: {$ticket->ticket_number}",
                    "Version V{$versionNum} uploaded for '{$ticket->title}'."
                );
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => "Version V{$versionNum} uploaded successfully.",
            'version_id' => $res['version_id'],
            'version_number' => $versionNum,
        ], 201);
    }

    /**
     * @route POST /api/design/tickets/{id}/comments
     * Threaded comments attached to specific version (PDF Module 6)
     */
    public function addComment(Request $request, $id)
    {
        $validated = $request->validate([
            'version_id' => 'required|exists:design_versions,id',
            'comment' => 'required|string',
            'parent_id' => 'nullable|exists:design_comments,id',
        ]);

        $ticket = DB::table('design_tickets')->where('id', $id)->first();
        $userId = $this->requireAuthUser($request)->id;

        $commentId = DB::table('design_comments')->insertGetId([
            'ticket_id' => $id,
            'version_id' => $validated['version_id'],
            'user_id' => $userId,
            'parent_id' => $validated['parent_id'] ?? null,
            'comment' => $validated['comment'],
            'status' => 'open',
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);

        // If ticket was in Submitted state, comment moves it to In Review
        DB::table('design_tickets')->where('id', $id)->where('status', 'Submitted')->update([
            'status' => 'In Review',
            'ball_is_with' => 'Requester',
        ]);

        // Notify opposite party of new comment feedback
        if ($ticket) {
            if ($ticket->assigned_to && $ticket->assigned_to != $userId) {
                $this->notifyUser($id, $ticket->assigned_to, 'New feedback comment', "Feedback: {$ticket->ticket_number}", "New feedback comment: \"{$validated['comment']}\"");
            }
            if ($ticket->requester_id && $ticket->requester_id != $userId) {
                $this->notifyUser($id, $ticket->requester_id, 'New feedback comment', "Feedback: {$ticket->ticket_number}", "New comment: \"{$validated['comment']}\"");
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Comment added to version thread.',
            'comment_id' => $commentId,
        ], 201);
    }

    /**
     * @route PATCH /api/design/comments/{id}/resolve
     * Comment status open / resolved (PDF Module 6)
     */
    public function resolveComment(Request $request, $id)
    {
        $userId = $this->requireAuthUser($request)->id;

        $comment = DB::table('design_comments')->where('id', $id)->first();
        if (!$comment) {
            return response()->json(['status' => 'error', 'message' => 'Comment not found'], 404);
        }

        $newStatus = ($comment->status === 'resolved') ? 'open' : 'resolved';
        DB::table('design_comments')->where('id', $id)->update([
            'status' => $newStatus,
            'resolved_by' => ($newStatus === 'resolved') ? $userId : null,
            'resolved_at' => ($newStatus === 'resolved') ? Carbon::now() : null,
            'updated_at' => Carbon::now(),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => "Comment marked as {$newStatus}.",
            'current_status' => $newStatus,
        ]);
    }

    /**
     * @route POST /api/design/tickets/{id}/approve
     * PDF Module 7: Approval & Sign-off (Requester approves -> packages delivery formats)
     */
    public function approveDeliverable(Request $request, $id)
    {
        $ticket = DB::table('design_tickets')->where('id', $id)->first();
        if (!$ticket) {
            return response()->json(['status' => 'error', 'message' => 'Ticket not found'], 404);
        }

        $auth = $this->resolveAuthUser($request);
        if ($auth && $auth->role === 'student') {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden: Students cannot approve or reject creative deliverables.'
            ], 403);
        }
        $userId = $auth->id ?? $ticket->requester_id;

        // Policy: Designers cannot approve their own work (PDF Module 7 constraint)
        if ($ticket->assigned_to && $ticket->assigned_to == $userId) {
            return response()->json([
                'status' => 'error',
                'message' => 'Policy constraint: Designers cannot approve their own work. Approval must be provided by the requester or another authorized reviewer.',
            ], 403);
        }

        $hasDeliverable = DB::table('design_versions')->where('ticket_id', $id)->exists();
        if (!$hasDeliverable) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cannot approve ticket: no deliverables have been submitted yet.',
            ], 422);
        }

        if (!in_array($ticket->status, ['In Progress', 'Submitted', 'In Review', 'Revision'], true)) {
            return response()->json([
                'status' => 'error',
                'message' => "Cannot approve ticket while status is '{$ticket->status}'.",
            ], 422);
        }

        $now = Carbon::now();

        DB::transaction(function () use ($id, $ticket, $userId, $now) {
            // Mark current version approved
            if ($ticket->current_version_id) {
                DB::table('design_versions')->where('id', $ticket->current_version_id)->update(['is_approved' => true]);
            }

            DB::table('design_tickets')->where('id', $id)->update([
                'status' => 'Approved',
                'ball_is_with' => 'Design Lead',
                'approved_by' => $userId,
                'approved_at' => $now,
                'updated_at' => $now,
            ]);

            $this->logAudit($id, $userId, 'approved', $ticket->status, 'Approved', 'Deliverable signed off by requester');

            // Auto-archive to Asset Library (PDF Module 8: "Auto-archive on approval, with no manual upload step")
            $this->archiveTicketToAssets($ticket);
        });

        // Notify Designer and Requester
        if ($ticket->assigned_to) {
            $this->notifyUser(
                $id,
                $ticket->assigned_to,
                'Ticket approved and closed',
                "Approved: {$ticket->ticket_number}",
                "Your design for '{$ticket->title}' has been signed off! Packaging formats ready."
            );
        }
        if ($ticket->requester_id && $ticket->requester_id != $userId) {
            $this->notifyUser(
                $id,
                $ticket->requester_id,
                'Ticket approved and closed',
                "Approved: {$ticket->ticket_number}",
                "Deliverable for '{$ticket->title}' was approved."
            );
        }

        return response()->json([
            'status' => 'success',
            'message' => "Ticket {$ticket->ticket_number} successfully signed off and auto-archived to Asset Library.",
        ]);
    }

    /**
     * @route POST /api/design/tickets/{id}/reject
     * PDF Module 7: Rejection requires written reasons, which automatically open a new revision round
     */
    public function rejectDeliverable(Request $request, $id)
    {
        $validated = $request->validate([
            'rejection_reason' => 'required|string|min:5',
        ]);

        $ticket = DB::table('design_tickets')->where('id', $id)->first();
        if (!$ticket) {
            return response()->json(['status' => 'error', 'message' => 'Ticket not found'], 404);
        }

        $auth = $this->resolveAuthUser($request);
        if ($auth && $auth->role === 'student') {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden: Students cannot approve or reject creative deliverables.'
            ], 403);
        }
        $userId = $auth->id ?? $ticket->requester_id;

        $hasDeliverable = DB::table('design_versions')->where('ticket_id', $id)->exists();
        if (!$hasDeliverable) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cannot request revision: no deliverables have been submitted yet.',
            ], 422);
        }

        if (!in_array($ticket->status, ['In Progress', 'Submitted', 'In Review', 'Revision'], true)) {
            return response()->json([
                'status' => 'error',
                'message' => "Cannot request revision while status is '{$ticket->status}'.",
            ], 422);
        }

        $now = Carbon::now();

        $newRevisionCount = ($ticket->revision_count ?? 0) + 1;

        DB::transaction(function () use ($id, $ticket, $userId, $now, $newRevisionCount, $validated) {
            DB::table('design_tickets')->where('id', $id)->update([
                'status' => 'Revision',
                'ball_is_with' => 'Designer',
                'revision_count' => $newRevisionCount,
                'updated_at' => $now,
            ]);

            $this->logAudit($id, $userId, 'rejected', $ticket->status, 'Revision', $validated['rejection_reason']);

            // Create comment thread entry explaining rejection
            if ($ticket->current_version_id) {
                DB::table('design_comments')->insert([
                    'ticket_id' => $id,
                    'version_id' => $ticket->current_version_id,
                    'user_id' => $userId,
                    'comment' => "REVISION REQUESTED: " . $validated['rejection_reason'],
                    'status' => 'open',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });

        // Notify Designer (PDF Module 9)
        if ($ticket->assigned_to) {
            $this->notifyUser(
                $id,
                $ticket->assigned_to,
                'Revision requested',
                "Changes Requested: {$ticket->ticket_number} (Round {$newRevisionCount})",
                $validated['rejection_reason']
            );
        }

        return response()->json([
            'status' => 'success',
            'message' => "Revision round {$newRevisionCount} opened with requested feedback.",
        ]);
    }

    /**
     * Helper to auto-archive approved deliverable to Asset Library (PDF Module 8)
     */
    protected function archiveTicketToAssets($ticket)
    {
        $existing = DB::table('design_assets')->where('source_ticket_id', $ticket->id)->first();
        if ($existing) {
            return $existing->id;
        }

        $version = DB::table('design_versions')->where('id', $ticket->current_version_id)->first();
        $previewUrl = $version ? $version->file_url : 'https://images.unsplash.com/photo-1618005182384-a83a8bd57fbe?w=800';

        $now = Carbon::now();
        return DB::table('design_assets')->insertGetId([
            'title' => $ticket->title,
            'project_id' => $ticket->project_id ?? null,
            'brand_kit_name' => $ticket->brand_kit_name ?? 'RLabZ Core Platform',
            'campaign' => $ticket->requesting_division . ' Initiative',
            'division' => $ticket->requesting_division,
            'work_type' => $ticket->work_type,
            'source_ticket_id' => $ticket->id,
            'designer_id' => $ticket->assigned_to,
            'preview_url' => $previewUrl,
            'deliverable_url' => $previewUrl,
            'source_file_url' => $previewUrl,
            'packaged_formats' => json_encode([
                'print_pdf' => "{$ticket->ticket_number}_print.pdf",
                'web_png' => "{$ticket->ticket_number}_web.png",
                'source_figma_psd' => "{$ticket->ticket_number}_source.zip",
            ]),
            'tags' => json_encode([$ticket->work_type, $ticket->requesting_division, 'Archived']),
            'usage_count' => 1,
            'metadata' => json_encode([
                'ticket_number' => $ticket->ticket_number,
                'project_id' => $ticket->project_id,
                'brand_kit_name' => $ticket->brand_kit_name ?? 'RLabZ Core Platform',
                'approved_by' => $ticket->approved_by,
                'type_specific' => json_decode($ticket->type_specific_fields ?? '{}', true),
            ]),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * @route GET /api/design/assets
     * PDF Module 8: Asset Library (Searchable archive, stops repeat work)
     */
    public function getAssets(Request $request)
    {
        $auth = $this->resolveAuthUser($request);
        $projectScope = $this->resolveUserProjectScope($auth);

        $query = DB::table('design_assets')
            ->leftJoin('users as designers', 'design_assets.designer_id', '=', 'designers.id')
            ->leftJoin('projects', 'design_assets.project_id', '=', 'projects.id')
            ->leftJoin('design_tickets', 'design_assets.source_ticket_id', '=', 'design_tickets.id')
            ->select(
                'design_assets.*',
                'designers.name as designer_name',
                'projects.title as project_title',
                'projects.client_name as project_client_name',
                'design_tickets.type_specific_fields as ticket_type_specific_fields'
            );

        if ($request->has('project_id') && $request->project_id !== 'all') {
            $query->where('design_assets.project_id', $request->project_id);
        }
        if ($request->has('work_type') && $request->work_type !== 'all') {
            $query->where('design_assets.work_type', $request->work_type);
        }
        if ($request->has('division') && $request->division !== 'all') {
            $query->where('design_assets.division', $request->division);
        }
        if ($request->has('search') && !empty($request->search)) {
            $s = '%' . $request->search . '%';
            $query->where(function ($q) use ($s) {
                $q->where('design_assets.title', 'like', $s)
                  ->orWhere('design_assets.campaign', 'like', $s)
                  ->orWhere('design_assets.tags', 'like', $s)
                  ->orWhere('design_assets.brand_kit_name', 'like', $s)
                  ->orWhere('projects.title', 'like', $s);
            });
        }

        $assets = $query->orderBy('created_at', 'desc')->get();

        $assets->transform(function ($item) use ($projectScope) {
            $item->tags = json_decode($item->tags ?? '[]', true);
            $item->packaged_formats = json_decode($item->packaged_formats ?? '{}', true);
            $item->metadata = json_decode($item->metadata ?? '{}', true);
            $item->type_specific_fields = json_decode($item->ticket_type_specific_fields ?? '{}', true) ?: [];
            unset($item->ticket_type_specific_fields);
            return $this->normalizeProjectMetadata($item, $projectScope, true);
        });

        return response()->json([
            'status' => 'success',
            'data' => $assets,
        ]);
    }

    /**
     * @route POST /api/design/assets/{id}/clone
     * PDF Module 8: "Clone-to-new-request action, pre-fills a fresh brief from existing asset"
     */
    public function cloneAssetToRequest(Request $request, $id)
    {
        $asset = DB::table('design_assets')->where('id', $id)->first();
        if (!$asset) {
            return response()->json(['status' => 'error', 'message' => 'Asset not found'], 404);
        }

        // Increment usage counter (PDF Module 8: "Usage counter showing how often an asset has been reused or cloned")
        DB::table('design_assets')->where('id', $id)->increment('usage_count');

        $clonedBrief = [
            'work_type' => $asset->work_type,
            'title' => "Clone of " . $asset->title,
            'purpose' => "Reusing creative foundations from {$asset->title} ({$asset->campaign})",
            'requesting_division' => $asset->division ?? 'design',
            'project_id' => $asset->project_id,
            'brand_kit_name' => $asset->brand_kit_name ?? 'RLabZ Core Platform',
            'priority' => 'normal',
            'brand_constraints' => 'Maintain consistent branding with prior asset ID #' . $asset->id,
            'reference_links' => $asset->deliverable_url ?? $asset->preview_url,
            'type_specific_fields' => json_decode($asset->metadata ?? '{}', true)['type_specific'] ?? [],
        ];

        return response()->json([
            'status' => 'success',
            'message' => "Asset #{$id} cloned. Usage counter incremented to " . ($asset->usage_count + 1) . ".",
            'clonedBrief' => $clonedBrief,
        ]);
    }

    /**
     * @route GET /api/design/team-capacity
     * PDF Module 4: Per-designer load panel (open tickets, hours committed, overdue, upcoming deadlines, conflicts)
     */
    public function getTeamCapacity(Request $request)
    {
        $auth = $this->requireAuthUser($request);
        $authRole = strtolower((string) ($auth->role ?? ''));
        $authPerms = is_array($auth->permissions ?? null) ? $auth->permissions : [];
        $isHeadOrAdmin = in_array($authRole, ['design_head', 'admin'], true) || in_array('system.admin', $authPerms, true);

        // Get all active design team members (design_user_profiles) + design_head
        $profiles = DB::table('design_user_profiles')->get()->keyBy('user_id');
        $profileUserIds = $profiles->where('is_active', 1)->pluck('user_id')->toArray();

        $users = DB::table('users')
            ->where(function ($q) use ($profileUserIds) {
                $q->whereIn('id', $profileUserIds)
                  ->orWhere('role', 'design_head');
            })
            ->select('id', 'name', 'email', 'role', 'avatar')
            ->get()
            ->unique('id')
            ->values();

        $now = Carbon::now();

        $capacityReport = $users->map(function ($u) use ($profiles, $now, $isHeadOrAdmin, $auth) {
            $prof = $profiles->get($u->id);
            $hasDefinedCapacity = $prof && $prof->weekly_capacity_hours !== null;
            $weeklyCap = $hasDefinedCapacity ? (int) $prof->weekly_capacity_hours : ($u->role === 'design_head' ? 30 : null);
            $skills = $prof ? json_decode($prof->skill_tags ?? '[]', true) : ['UI', 'General Design'];

            // Fetch open tickets
            $openTickets = DB::table('design_tickets')
                ->where('assigned_to', $u->id)
                ->whereNotIn('status', ['Approved', 'Closed', 'Cancelled'])
                ->orderByRaw('COALESCE(committed_delivery_date, required_by) ASC')
                ->get();

            // Calculate hours committed
            $hoursCommitted = round((float) $openTickets->sum('estimated_hours'), 1);
            $utilizationPct = ($weeklyCap && $weeklyCap > 0) ? round(($hoursCommitted / $weeklyCap) * 100) : null;
            $availableCapacity = ($weeklyCap !== null) ? round(max(0, $weeklyCap - $hoursCommitted), 1) : null;

            // Determine next free slot
            $latestDue = $openTickets->max('committed_delivery_date');
            $nextFreeSlot = $latestDue ? Carbon::parse($latestDue)->addHours(4)->format('M d, H:i') : 'Immediate Availability';

            $overdueList = [];
            $upcomingList = [];
            $dueDateCounts = [];

            foreach ($openTickets as $ot) {
                $dueRaw = $ot->committed_delivery_date ?: $ot->required_by;
                $dueDateStr = $dueRaw ? Carbon::parse($dueRaw)->toDateString() : null;
                if ($dueDateStr) {
                    $dueDateCounts[$dueDateStr] = ($dueDateCounts[$dueDateStr] ?? 0) + 1;
                }

                $summary = [
                    'id' => $ot->id,
                    'ticket_number' => $ot->ticket_number,
                    'title' => $ot->title,
                    'status' => $ot->status,
                    'priority' => $ot->priority,
                    'due_date' => $dueRaw,
                    'estimated_hours' => (float) ($ot->estimated_hours ?? 0),
                ];

                if ($dueRaw && Carbon::parse($dueRaw)->lt($now)) {
                    $overdueList[] = $summary;
                } elseif ($dueRaw) {
                    $upcomingList[] = $summary;
                }
            }

            $conflicts = [];
            foreach ($dueDateCounts as $dateStr => $cnt) {
                if ($cnt >= 2) {
                    $conflicts[] = "{$cnt} deliverables due on {$dateStr}";
                }
            }
            if ($weeklyCap !== null && $hoursCommitted > $weeklyCap) {
                $conflicts[] = "Committed {$hoursCommitted}h exceeds {$weeklyCap}h/week capacity";
            }

            $canSeeDetails = $isHeadOrAdmin || ((int) $u->id === (int) $auth->id);

            return [
                'user_id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->role,
                'avatar' => $u->avatar,
                'skill_tags' => $skills,
                'weekly_capacity_hours' => $weeklyCap,
                'available_capacity_hours' => $availableCapacity,
                'hours_committed_this_week' => $hoursCommitted,
                'open_tickets_count' => $openTickets->count(),
                'overdue_count' => count($overdueList),
                'overdue_tickets' => $canSeeDetails ? array_slice($overdueList, 0, 5) : [],
                'upcoming_deadlines' => $canSeeDetails ? array_slice($upcomingList, 0, 5) : [],
                'scheduling_conflicts' => $canSeeDetails ? $conflicts : [],
                'utilization_percentage' => $utilizationPct ?? 0,
                'next_free_slot' => $nextFreeSlot,
                'is_active' => $prof ? (bool)$prof->is_active : true,
            ];
        });

        // Queue of unassigned requests, sortable by required-by date and priority (PDF Module 4)
        $unassignedQueue = DB::table('design_tickets')
            ->leftJoin('users', 'design_tickets.requester_id', '=', 'users.id')
            ->whereNull('design_tickets.assigned_to')
            ->whereNotIn('design_tickets.status', ['Closed', 'Cancelled'])
            ->select('design_tickets.*', 'users.name as requester_name')
            ->orderBy('design_tickets.required_by', 'asc')
            ->get();

        return response()->json([
            'status' => 'success',
            'team' => $capacityReport,
            'unassignedQueue' => $unassignedQueue,
        ]);
    }

    /**
     * @route GET /api/design/schedule/calendar
     * PDF Module 4: Dynamic rolling calendar view of the division's committed deliveries
     */
    public function getFortnightCalendar(Request $request)
    {
        $startParam = $request->query('start_date');
        $startDate = $startParam ? Carbon::parse($startParam)->startOfDay() : Carbon::now()->startOfDay();
        $endParam = $request->query('end_date');
        if ($endParam) {
            $endDate = Carbon::parse($endParam)->endOfDay();
            $days = max(1, min(90, $startDate->diffInDays($endDate) + 1));
            $endDate = (clone $startDate)->addDays($days - 1)->endOfDay();
        } else {
            $days = (int)($request->query('days', 14));
            if ($days <= 0 || $days > 90) {
                $days = 14;
            }
            $endDate = (clone $startDate)->addDays($days - 1)->endOfDay();
        }

        $deliveries = DB::table('design_tickets')
            ->leftJoin('users as designers', 'design_tickets.assigned_to', '=', 'designers.id')
            ->leftJoin('users as requesters', 'design_tickets.requester_id', '=', 'requesters.id')
            ->whereBetween('design_tickets.committed_delivery_date', [$startDate, $endDate])
            ->whereNotIn('design_tickets.status', ['Cancelled'])
            ->select(
                'design_tickets.id',
                'design_tickets.ticket_number',
                'design_tickets.title',
                'design_tickets.work_type',
                'design_tickets.status',
                'design_tickets.priority',
                'design_tickets.committed_delivery_date',
                'design_tickets.required_by',
                'design_tickets.brand_kit_name',
                'designers.name as assigned_to_name',
                'requesters.name as requester_name'
            )
            ->orderBy('design_tickets.committed_delivery_date', 'asc')
            ->get();

        // Overdue tickets (committed date passed or required-by passed without approval/closure)
        $now = Carbon::now();
        $overdueTickets = DB::table('design_tickets')
            ->leftJoin('users as designers', 'design_tickets.assigned_to', '=', 'designers.id')
            ->whereNotIn('design_tickets.status', ['Approved', 'Closed', 'Cancelled'])
            ->where(function ($q) use ($now) {
                $q->where(function ($sub) use ($now) {
                    $sub->whereNotNull('design_tickets.committed_delivery_date')
                        ->where('design_tickets.committed_delivery_date', '<', $now);
                })->orWhere(function ($sub) use ($now) {
                    $sub->whereNull('design_tickets.committed_delivery_date')
                        ->where('design_tickets.required_by', '<', $now);
                });
            })
            ->select(
                'design_tickets.id',
                'design_tickets.ticket_number',
                'design_tickets.title',
                'design_tickets.work_type',
                'design_tickets.status',
                'design_tickets.priority',
                'design_tickets.committed_delivery_date',
                'design_tickets.required_by',
                'designers.name as assigned_to_name'
            )
            ->get();

        // Uncommitted active tickets
        $uncommittedTickets = DB::table('design_tickets')
            ->leftJoin('users as designers', 'design_tickets.assigned_to', '=', 'designers.id')
            ->whereNull('design_tickets.committed_delivery_date')
            ->whereNotIn('design_tickets.status', ['Approved', 'Closed', 'Cancelled'])
            ->select(
                'design_tickets.id',
                'design_tickets.ticket_number',
                'design_tickets.title',
                'design_tickets.work_type',
                'design_tickets.status',
                'design_tickets.priority',
                'design_tickets.required_by',
                'designers.name as assigned_to_name'
            )
            ->get();

        return response()->json([
            'status' => 'success',
            'startDate' => $startDate->toDateString(),
            'endDate' => $endDate->toDateString(),
            'days' => $days,
            'fortnightDeliveries' => $deliveries,
            'overdueTickets' => $overdueTickets,
            'uncommittedTickets' => $uncommittedTickets,
        ]);
    }

    /**
     * @route GET /api/design/reports
     * PDF Module 10: Reports worth having from day one (Turnaround, on-time %, revision rates, capacity utilization)
     */
    public function getReports(Request $request)
    {
        $auth = $this->resolveAuthUser($request);
        $projectScope = $this->resolveUserProjectScope($auth);

        $allTickets = DB::table('design_tickets')
            ->leftJoin('projects', 'design_tickets.project_id', '=', 'projects.id')
            ->leftJoin('users as requesters', 'design_tickets.requester_id', '=', 'requesters.id')
            ->leftJoin('users as assignees', 'design_tickets.assigned_to', '=', 'assignees.id')
            ->select(
                'design_tickets.*',
                'projects.title as project_title',
                'projects.client_name as project_client_name',
                'requesters.name as requester_name',
                'assignees.name as assigned_to_name',
                'assignees.email as assigned_to_email',
                'assignees.role as assigned_to_role'
            )
            ->get()
            ->map(function ($t) use ($projectScope) {
                $t->type_specific_fields = json_decode($t->type_specific_fields ?? '{}', true) ?: [];
                return $this->normalizeProjectMetadata($t, $projectScope);
            });

        $projectFilter = $request->query('project_filter', 'all');
        $divisionFilter = $request->query('division', 'all');
        $workTypeFilter = $request->query('work_type', 'all');
        $statusFilter = $request->query('status', 'all');
        $userFilter = $request->query('assigned_to', 'all');
        $startDateFilter = $request->query('start_date');
        $endDateFilter = $request->query('end_date');

        $authRole = strtolower((string) ($auth->role ?? ''));
        $authPerms = is_array($auth->permissions ?? null) ? $auth->permissions : [];
        $isHeadOrAdmin = in_array($authRole, ['design_head', 'admin'], true) || in_array('system.admin', $authPerms, true);

        if (!$isHeadOrAdmin && $userFilter !== 'all' && (string) $userFilter !== (string) ($auth->id ?? '')) {
            return response()->json(['error' => 'Forbidden: You may only view your own user report.'], 403);
        }

        $tickets = $allTickets->filter(function ($t) use ($projectFilter, $divisionFilter, $workTypeFilter, $statusFilter, $userFilter, $startDateFilter, $endDateFilter) {
            if ($projectFilter !== 'all') {
                if (is_numeric($projectFilter)) {
                    if ((int) $t->project_id !== (int) $projectFilter) return false;
                } elseif (in_array($projectFilter, ['external', 'general', 'none'], true)) {
                    if ($t->project_relation_type !== $projectFilter) return false;
                }
            }
            if ($divisionFilter !== 'all' && $t->requesting_division !== $divisionFilter) return false;
            if ($workTypeFilter !== 'all' && $t->work_type !== $workTypeFilter) return false;
            if ($statusFilter !== 'all') {
                if ($statusFilter === 'completed' && !in_array($t->status, ['Approved', 'Closed'], true)) return false;
                if ($statusFilter === 'pending' && in_array($t->status, ['Approved', 'Closed', 'Cancelled'], true)) return false;
                if (!in_array($statusFilter, ['completed', 'pending'], true) && $t->status !== $statusFilter) return false;
            }
            if ($userFilter !== 'all') {
                if ($userFilter === 'unassigned') {
                    if (!empty($t->assigned_to)) return false;
                } elseif (is_numeric($userFilter)) {
                    if ((int) $t->assigned_to !== (int) $userFilter) return false;
                }
            }
            if (!empty($startDateFilter) && !empty($t->created_at)) {
                if (Carbon::parse($t->created_at)->lt(Carbon::parse($startDateFilter)->startOfDay())) return false;
            }
            if (!empty($endDateFilter) && !empty($t->created_at)) {
                if (Carbon::parse($t->created_at)->gt(Carbon::parse($endDateFilter)->endOfDay())) return false;
            }
            return true;
        })->values();

        // 1. Volume by division & work type
        $byDivision = $tickets->groupBy('requesting_division')->map->count();
        $byWorkType = $tickets->groupBy('work_type')->map->count();

        // 2. On-time delivery percentage against committed dates
        $closedOrApproved = $tickets->whereIn('status', ['Approved', 'Closed']);
        $onTimeCount = $closedOrApproved->filter(function ($t) {
            if (!$t->committed_delivery_date) return true;
            $approvedAt = $t->approved_at ? Carbon::parse($t->approved_at) : Carbon::parse($t->updated_at);
            return $approvedAt->lte(Carbon::parse($t->committed_delivery_date));
        })->count();

        $onTimePercentage = $closedOrApproved->count() > 0 ? round(($onTimeCount / $closedOrApproved->count()) * 100) : 0;

        // 3. Average revision rounds per ticket & which requesters drive the most
        $avgRevisionRounds = round($tickets->avg('revision_count') ?? 0, 1);
        $revisionsByRequester = $tickets
            ->groupBy(fn ($t) => $t->requester_name ?: 'Unknown')
            ->map(function ($group, $name) {
                return [
                    'name' => $name,
                    'total_revisions' => (int) $group->sum('revision_count'),
                    'tickets_raised' => $group->count(),
                ];
            })
            ->sortByDesc('total_revisions')
            ->values();

        // 4. Average turnaround split by work type in days
        $turnaroundByType = [];
        $workTypes = ['poster', 'social_creative', 'video_motion', 'presentation', 'other'];

        foreach ($workTypes as $wt) {
            $wtTickets = $tickets->where('work_type', $wt)->whereIn('status', ['Approved', 'Closed']);
            if ($wtTickets->count() > 0) {
                $totalHours = 0;
                foreach ($wtTickets as $t) {
                    $end = $t->approved_at ? Carbon::parse($t->approved_at) : Carbon::parse($t->updated_at);
                    $start = Carbon::parse($t->created_at);
                    $totalHours += max(0, $end->diffInHours($start));
                }
                $avgDays = round(($totalHours / $wtTickets->count()) / 24, 1);
                $turnaroundByType[$wt] = $avgDays;
            } else {
                $turnaroundByType[$wt] = 0.0;
            }
        }

        // 5. Project-wise summary (preserving cumulative actual_hours_logged)
        $projectSummary = [
            'totalRequests' => $tickets->count(),
            'completedRequests' => $tickets->whereIn('status', ['Approved', 'Closed'])->count(),
            'pendingRequests' => $tickets->whereNotIn('status', ['Approved', 'Closed', 'Cancelled'])->count(),
            'estimatedHours' => round((float) $tickets->sum('estimated_hours'), 1),
            'actualLoggedHours' => round((float) $tickets->sum('actual_hours_logged'), 1),
        ];

        $byProject = $tickets->groupBy(function ($t) {
            if ($t->project_relation_type === 'erp' && $t->project_id) {
                return 'erp:' . $t->project_id;
            }
            return $t->project_relation_type ?: 'none';
        })->map(function ($group, $key) {
            $first = $group->first();
            $relationType = $first->project_relation_type ?: 'none';
            $label = match ($relationType) {
                'erp' => $first->project_title ?: "Project #{$first->project_id}",
                'external' => 'External Software Projects',
                'general' => 'General Creative Work',
                default => 'Not Project Linked',
            };
            return [
                'key' => $key,
                'project_id' => $relationType === 'erp' ? (int) $first->project_id : null,
                'project_relation_type' => $relationType,
                'label' => $label,
                'client_name' => $relationType === 'erp' ? ($first->project_client_name ?? null) : null,
                'can_view_project' => (bool) ($first->can_view_project ?? false),
                'total_requests' => $group->count(),
                'completed_requests' => $group->whereIn('status', ['Approved', 'Closed'])->count(),
                'pending_requests' => $group->whereNotIn('status', ['Approved', 'Closed', 'Cancelled'])->count(),
                'estimated_hours' => round((float) $group->sum('estimated_hours'), 1),
                'actual_logged_hours' => round((float) $group->sum('actual_hours_logged'), 1),
            ];
        })->sortByDesc('total_requests')->values();

        $availableProjects = DB::table('projects')
            ->select('id', 'title', 'client_name', 'status')
            ->orderBy('title', 'asc')
            ->get();

        // 6. User-Wise Summary & Effort (scoped for non-head users)
        $now = Carbon::now();
        $userScopedTickets = $isHeadOrAdmin
            ? $tickets
            : $tickets->filter(fn ($t) => (int) ($t->assigned_to ?? 0) === (int) ($auth->id ?? 0))->values();

        $byUser = $userScopedTickets->groupBy(fn ($t) => $t->assigned_to ? (string) $t->assigned_to : 'unassigned')
            ->map(function ($group, $key) use ($now) {
                $first = $group->first();
                $isUnassigned = ($key === 'unassigned');
                $overdueCount = $group->filter(function ($t) use ($now) {
                    if (in_array($t->status, ['Approved', 'Closed', 'Cancelled'], true)) return false;
                    $dueRaw = $t->committed_delivery_date ?: $t->required_by;
                    return $dueRaw && Carbon::parse($dueRaw)->lt($now);
                })->count();

                return [
                    'user_id' => $isUnassigned ? null : (int) $first->assigned_to,
                    'name' => $isUnassigned ? 'Unassigned Queue' : ($first->assigned_to_name ?: "User #{$first->assigned_to}"),
                    'email' => $isUnassigned ? null : ($first->assigned_to_email ?? null),
                    'role' => $isUnassigned ? null : ($first->assigned_to_role ?? null),
                    'total_requests' => $group->count(),
                    'completed_requests' => $group->whereIn('status', ['Approved', 'Closed'])->count(),
                    'pending_requests' => $group->whereNotIn('status', ['Approved', 'Closed', 'Cancelled'])->count(),
                    'overdue_requests' => $overdueCount,
                    'estimated_hours' => round((float) $group->sum('estimated_hours'), 1),
                    'actual_logged_hours' => round((float) $group->sum('actual_hours_logged'), 1),
                ];
            })->sortByDesc('total_requests')->values();

        $availableDesigners = [];
        if ($isHeadOrAdmin) {
            $profileIds = DB::table('design_user_profiles')->pluck('user_id')->toArray();
            $availableDesigners = DB::table('users')
                ->whereIn('id', $profileIds)
                ->orWhere('role', 'design_head')
                ->select('id', 'name', 'role')
                ->orderBy('name', 'asc')
                ->get();
        }

        return response()->json([
            'status' => 'success',
            'metrics' => [
                'onTimePercentage' => $onTimePercentage,
                'avgRevisionRounds' => $avgRevisionRounds,
                'totalRequests' => $tickets->count(),
                'activeRequests' => $tickets->whereNotIn('status', ['Approved', 'Closed', 'Cancelled'])->count(),
            ],
            'projectSummary' => $projectSummary,
            'byProject' => $byProject,
            'byUser' => $byUser,
            'availableDesigners' => $availableDesigners,
            'availableProjects' => $availableProjects,
            'byDivision' => $byDivision,
            'byWorkType' => $byWorkType,
            'turnaroundByType' => $turnaroundByType,
            'revisionsByRequester' => $revisionsByRequester,
        ]);
    }

    /**
     * @route GET /api/design/brand-kit
     * PDF Module 2: Multi-brand kit & guidelines library (RLabZ + External clients/institutions)
     */
    public function getBrandKit(Request $request)
    {
        $projects = DB::table('projects')
            ->select('id', 'title', 'client_name', 'status', 'project_type', 'source_type')
            ->orderBy('title', 'asc')
            ->get();

        $activeOnly = filter_var($request->query('active_only', false), FILTER_VALIDATE_BOOLEAN);
        $dbKitsQuery = DB::table('design_brand_kits')->orderBy('id', 'asc');
        if ($activeOnly) {
            $dbKitsQuery->where('is_active', true);
        }
        $dbKits = $dbKitsQuery->get();

        $brandKits = [];
        foreach ($dbKits as $k) {
            $brandKits[$k->slug] = [
                'id' => $k->slug,
                'db_id' => $k->id,
                'name' => $k->name,
                'description' => $k->description,
                'applicable_entity' => $k->applicable_entity,
                'institution_or_client' => $k->institution_or_client,
                'brandingPortalUrl' => $k->branding_portal_url,
                'logo_url' => $k->logo_url,
                'brandColors' => is_string($k->brand_colors) ? json_decode($k->brand_colors, true) : ($k->brand_colors ?: []),
                'typography' => is_string($k->typography) ? json_decode($k->typography, true) : ($k->typography ?: []),
                'guidelines' => is_string($k->guidelines) ? json_decode($k->guidelines, true) : ($k->guidelines ?: []),
                'downloadableKits' => is_string($k->downloadable_kits) ? json_decode($k->downloadable_kits, true) : ($k->downloadable_kits ?: []),
                'is_active' => (bool)$k->is_active,
            ];
        }

        $selectedKey = $request->query('kit_id');
        $activeKit = $brandKits[$selectedKey] ?? ($brandKits['rlabz_core'] ?? reset($brandKits));

        return response()->json([
            'status' => 'success',
            'availableProjects' => $projects,
            'brandKits' => array_values($brandKits),
            'selectedKitKey' => $activeKit ? $activeKit['id'] : 'rlabz_core',
            'brandingPortalUrl' => $activeKit['brandingPortalUrl'] ?? 'https://branding.rlabz.rajagiri.edu',
            'brandColors' => $activeKit['brandColors'] ?? [],
            'typography' => $activeKit['typography'] ?? [],
            'guidelines' => $activeKit['guidelines'] ?? [],
            'downloadableKits' => $activeKit['downloadableKits'] ?? [],
            'activeKit' => $activeKit,
        ]);
    }

    /**
     * @route POST /api/design/brand-kits
     * Authorised creation of new Brand Kit for external client/institution
     */
    public function createBrandKit(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'description' => 'nullable|string',
            'applicable_entity' => 'nullable|string|max:150',
            'institution_or_client' => 'nullable|string|max:150',
            'branding_portal_url' => 'nullable|string|max:255',
            'logo_url' => 'nullable|string|max:255',
            'brand_colors' => 'nullable|array',
            'typography' => 'nullable|array',
            'guidelines' => 'nullable|array',
            'downloadable_kits' => 'nullable|array',
        ]);

        $userId = $this->requireAuthUser($request)->id;

        // Generate a clean slug
        $baseSlug = preg_replace('/[^a-z0-9]+/i', '_', strtolower(trim($validated['name'])));
        $baseSlug = trim($baseSlug, '_') ?: 'custom_brand';
        
        // Prevent collision with rlabz_core
        if ($baseSlug === 'rlabz_core') {
            $baseSlug = 'rlabz_custom_' . time();
        }

        $slug = $baseSlug;
        $counter = 1;
        while (DB::table('design_brand_kits')->where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}_{$counter}";
            $counter++;
        }

        $now = Carbon::now();
        $kitId = DB::table('design_brand_kits')->insertGetId([
            'slug' => $slug,
            'name' => $validated['name'],
            'description' => $validated['description'] ?? 'Approved brand identity guidelines and asset package.',
            'applicable_entity' => $validated['applicable_entity'] ?? $validated['institution_or_client'] ?? 'External Entity',
            'institution_or_client' => $validated['institution_or_client'] ?? $validated['applicable_entity'] ?? null,
            'branding_portal_url' => $validated['branding_portal_url'] ?? null,
            'logo_url' => $validated['logo_url'] ?? null,
            'brand_colors' => isset($validated['brand_colors']) ? json_encode($validated['brand_colors']) : json_encode([]),
            'typography' => isset($validated['typography']) ? json_encode($validated['typography']) : json_encode([]),
            'guidelines' => isset($validated['guidelines']) ? json_encode($validated['guidelines']) : json_encode([]),
            'downloadable_kits' => isset($validated['downloadable_kits']) ? json_encode($validated['downloadable_kits']) : json_encode([]),
            'is_active' => true,
            'created_by' => $userId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->logAudit(null, $userId, 'brand_kit_created', null, $validated['name'], "Created new Brand Kit: {$validated['name']} ({$slug})");

        return response()->json([
            'status' => 'success',
            'message' => "Brand Kit '{$validated['name']}' created successfully.",
            'kit_id' => $slug,
            'db_id' => $kitId,
        ], 201);
    }

    /**
     * @route PUT /api/design/brand-kits/{id}
     * Edit Brand Kit guidelines, tokens, and assets
     */
    public function updateBrandKit(Request $request, $id)
    {
        $kit = DB::table('design_brand_kits')->where('slug', $id)->orWhere('id', $id)->first();
        if (!$kit) {
            return response()->json(['status' => 'error', 'message' => 'Brand Kit not found'], 404);
        }

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:150',
            'description' => 'nullable|string',
            'applicable_entity' => 'nullable|string|max:150',
            'institution_or_client' => 'nullable|string|max:150',
            'branding_portal_url' => 'nullable|string|max:255',
            'logo_url' => 'nullable|string|max:255',
            'brand_colors' => 'nullable|array',
            'typography' => 'nullable|array',
            'guidelines' => 'nullable|array',
            'downloadable_kits' => 'nullable|array',
            'is_active' => 'nullable|boolean',
        ]);

        $userId = $this->requireAuthUser($request)->id;

        $updateData = ['updated_at' => Carbon::now()];
        if (isset($validated['name'])) $updateData['name'] = $validated['name'];
        if (isset($validated['description'])) $updateData['description'] = $validated['description'];
        if (isset($validated['applicable_entity'])) $updateData['applicable_entity'] = $validated['applicable_entity'];
        if (isset($validated['institution_or_client'])) $updateData['institution_or_client'] = $validated['institution_or_client'];
        if (isset($validated['branding_portal_url'])) $updateData['branding_portal_url'] = $validated['branding_portal_url'];
        if (isset($validated['logo_url'])) $updateData['logo_url'] = $validated['logo_url'];
        if (isset($validated['brand_colors'])) $updateData['brand_colors'] = json_encode($validated['brand_colors']);
        if (isset($validated['typography'])) $updateData['typography'] = json_encode($validated['typography']);
        if (isset($validated['guidelines'])) $updateData['guidelines'] = json_encode($validated['guidelines']);
        if (isset($validated['downloadable_kits'])) $updateData['downloadable_kits'] = json_encode($validated['downloadable_kits']);
        if (isset($validated['is_active'])) $updateData['is_active'] = $validated['is_active'];

        DB::table('design_brand_kits')->where('id', $kit->id)->update($updateData);

        $this->logAudit(null, $userId, 'brand_kit_updated', $kit->name, $validated['name'] ?? $kit->name, "Updated Brand Kit specifications");

        return response()->json([
            'status' => 'success',
            'message' => "Brand Kit '{$kit->name}' updated successfully.",
        ]);
    }

    /**
     * @route PATCH /api/design/brand-kits/{id}/status
     * Toggle Brand Kit active/inactive status
     */
    public function toggleBrandKitStatus(Request $request, $id)
    {
        $kit = DB::table('design_brand_kits')->where('slug', $id)->orWhere('id', $id)->first();
        if (!$kit) {
            return response()->json(['status' => 'error', 'message' => 'Brand Kit not found'], 404);
        }

        // Do not allow deactivating default RLabZ brand kit
        if ($kit->slug === 'rlabz_core') {
            return response()->json([
                'status' => 'error',
                'message' => 'The default RLabZ Core Brand Kit cannot be deactivated.',
            ], 422);
        }

        $newStatus = !$kit->is_active;
        DB::table('design_brand_kits')->where('id', $kit->id)->update([
            'is_active' => $newStatus,
            'updated_at' => Carbon::now(),
        ]);

        $userId = $this->requireAuthUser($request)->id;
        $statusStr = $newStatus ? 'restored' : 'archived';
        $this->logAudit(null, $userId, 'brand_kit_status_changed', (string)$kit->is_active, (string)$newStatus, "Brand kit '{$kit->name}' {$statusStr}");

        return response()->json([
            'status' => 'success',
            'message' => "Brand Kit '{$kit->name}' {$statusStr} successfully.",
            'is_active' => $newStatus,
        ]);
    }

    /**
     * @route DELETE /api/design/brand-kits/{id}
     * Permanently delete an unused Brand Kit (blocks if referenced by tickets or assets)
     */
    public function deleteBrandKit(Request $request, $id)
    {
        $kit = DB::table('design_brand_kits')->where('slug', $id)->orWhere('id', $id)->first();
        if (!$kit) {
            return response()->json(['status' => 'error', 'message' => 'Brand Kit not found'], 404);
        }

        if ($kit->slug === 'rlabz_core') {
            return response()->json([
                'status' => 'error',
                'message' => 'The default RLabZ Core Brand Kit cannot be deleted.',
            ], 422);
        }

        $ticketRefs = DB::table('design_tickets')
            ->where('brand_kit_name', $kit->name)
            ->orWhere('brand_kit_name', $kit->slug)
            ->count();

        $assetRefs = DB::table('design_assets')
            ->where('brand_kit_name', $kit->name)
            ->orWhere('brand_kit_name', $kit->slug)
            ->count();

        if ($ticketRefs > 0 || $assetRefs > 0) {
            return response()->json([
                'status' => 'error',
                'in_use' => true,
                'ticket_count' => $ticketRefs,
                'asset_count' => $assetRefs,
                'message' => "Cannot permanently delete '{$kit->name}': it is referenced by {$ticketRefs} design ticket(s) and {$assetRefs} asset(s). Archive this Brand Kit instead to preserve historical records.",
            ], 422);
        }

        $userId = $this->requireAuthUser($request)->id;

        DB::transaction(function () use ($kit, $userId) {
            DB::table('design_brand_kits')->where('id', $kit->id)->delete();
            $this->logAudit(null, $userId, 'brand_kit_deleted', $kit->name, null, "Permanently deleted unused Brand Kit: {$kit->name} ({$kit->slug})");
        });

        return response()->json([
            'status' => 'success',
            'message' => "Brand Kit '{$kit->name}' deleted permanently.",
        ]);
    }

    /**
     * @route GET /api/design/users
     * Team Management: View Design Team members with capacity, skills, workload & assigned work
     */
    public function getDesignUsers(Request $request)
    {
        $auth = $this->requireAuthUser($request);
        $authRole = strtolower((string) ($auth->role ?? ''));
        $authPerms = is_array($auth->permissions ?? null) ? $auth->permissions : [];
        $isHeadOrAdmin = in_array($authRole, ['design_head', 'admin'], true) || in_array('system.admin', $authPerms, true);
        $projectScope = $this->resolveUserProjectScope($auth);

        $profiles = DB::table('design_user_profiles')->get()->keyBy('user_id');
        $profileUserIds = $profiles->keys()->toArray();

        // Include users with design_user_profiles or design_head role
        $users = DB::table('users')
            ->whereIn('id', $profileUserIds)
            ->orWhere('role', 'design_head')
            ->select('id', 'name', 'email', 'phone', 'avatar', 'role', 'department', 'created_at')
            ->get();

        // Calculate workload & committed hours from active tickets
        $workloads = DB::table('design_tickets')
            ->whereIn('status', ['New', 'Assigned', 'In Progress', 'Submitted', 'In Review', 'Revision'])
            ->whereNotNull('assigned_to')
            ->select(
                'assigned_to',
                DB::raw('COUNT(id) as open_tickets_count'),
                DB::raw('SUM(estimated_hours) as hours_committed')
            )
            ->groupBy('assigned_to')
            ->get()
            ->keyBy('assigned_to');

        // Load assigned requests grouped by assigned_to (scoped so non-head users only receive their own)
        $assignedTicketsQuery = DB::table('design_tickets')
            ->leftJoin('projects', 'design_tickets.project_id', '=', 'projects.id')
            ->whereNotNull('design_tickets.assigned_to')
            ->whereNotIn('design_tickets.status', ['Cancelled'])
            ->select(
                'design_tickets.id',
                'design_tickets.ticket_number',
                'design_tickets.title',
                'design_tickets.assigned_to',
                'design_tickets.status',
                'design_tickets.priority',
                'design_tickets.committed_delivery_date',
                'design_tickets.required_by',
                'design_tickets.estimated_hours',
                'design_tickets.actual_hours_logged',
                'design_tickets.project_id',
                'design_tickets.type_specific_fields',
                'projects.title as project_title',
                'projects.client_name as project_client_name'
            )
            ->orderByRaw("CASE WHEN design_tickets.status IN ('Approved','Closed') THEN 1 ELSE 0 END ASC")
            ->orderByRaw('COALESCE(design_tickets.committed_delivery_date, design_tickets.required_by) ASC');

        if (!$isHeadOrAdmin) {
            $assignedTicketsQuery->where('design_tickets.assigned_to', $auth->id);
        }

        $ticketsByUser = $assignedTicketsQuery->get()->map(function ($t) use ($projectScope) {
            $t->type_specific_fields = json_decode($t->type_specific_fields ?? '{}', true) ?: [];
            $this->normalizeProjectMetadata($t, $projectScope);
            unset($t->type_specific_fields);
            return $t;
        })->groupBy('assigned_to');

        $result = $users->map(function ($u) use ($profiles, $workloads, $ticketsByUser, $isHeadOrAdmin, $auth) {
            $prof = $profiles->get($u->id);
            $wl = $workloads->get($u->id);

            $designRole = 'Designer';
            if ($u->role === 'design_head') $designRole = 'Design Lead';
            elseif ($u->role === 'director' || $u->id == 1) $designRole = 'Admin';
            elseif ($u->role === 'student') $designRole = 'Student Designer';
            else $designRole = 'Designer';

            $canSeeAssigned = $isHeadOrAdmin || ((int) $u->id === (int) $auth->id);
            $assignedRequests = $canSeeAssigned ? ($ticketsByUser->get($u->id)?->values()->all() ?? []) : [];

            return [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'phone' => $u->phone ?? '+91 98470 00000',
                'avatar' => $u->avatar,
                'system_role' => $u->role,
                'design_role' => $designRole,
                'division' => $prof->division ?? ($u->department ?? 'Creative Studio'),
                'skill_tags' => $prof ? json_decode($prof->skill_tags ?? '[]', true) : ['poster', 'UI'],
                'weekly_capacity_hours' => $prof ? (int)$prof->weekly_capacity_hours : 20,
                'is_active' => $prof ? (bool)$prof->is_active : true,
                'open_tickets_count' => $wl ? (int)$wl->open_tickets_count : 0,
                'hours_committed_this_week' => $wl ? (float)$wl->hours_committed : 0,
                'assigned_requests' => $assignedRequests,
                'notification_preferences' => $prof ? json_decode($prof->notification_preferences ?? '{"in_app":true,"email":true}', true) : ['in_app' => true, 'email' => true],
                'joining_date' => Carbon::parse($u->created_at)->format('Y-m-d'),
            ];
        });

        return response()->json([
            'status' => 'success',
            'data' => $result,
        ]);
    }

    /**
     * @route GET /api/design/team-candidates
     * Search existing ERP users to add to the design team
     */
    public function searchEligibleTeamCandidates(Request $request)
    {
        $q = trim($request->input('q', ''));
        $existingTeamUserIds = DB::table('design_user_profiles')
            ->where('is_active', 1)
            ->pluck('user_id')
            ->toArray();

        $query = DB::table('users')
            ->leftJoin('student_profiles', 'users.id', '=', 'student_profiles.student_id')
            ->select(
                'users.id',
                'users.name',
                'users.email',
                'users.role',
                'users.department',
                'student_profiles.course',
                'student_profiles.batch',
                'student_profiles.designation as student_designation'
            );

        if (!empty($q)) {
            $s = '%' . $q . '%';
            $query->where(function ($sub) use ($s) {
                $sub->where('users.name', 'like', $s)
                    ->orWhere('users.email', 'like', $s)
                    ->orWhere('users.role', 'like', $s);
            });
        }

        $candidates = $query->limit(20)->get()->map(function ($u) use ($existingTeamUserIds) {
            $isOnTeam = in_array($u->id, $existingTeamUserIds);
            return [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->role,
                'department' => $u->department ?? 'General',
                'is_student' => ($u->role === 'student'),
                'academic_summary' => ($u->role === 'student') ? "{$u->course} · {$u->batch} · " . ucfirst($u->student_designation ?? 'Nova') : null,
                'is_on_design_team' => $isOnTeam,
            ];
        });

        return response()->json([
            'status' => 'success',
            'data' => $candidates,
        ]);
    }

    /**
     * @route POST /api/design/team-members
     * Add existing ERP user to Design Team
     */
    public function addExistingUserToTeam(Request $request)
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'skill_tags' => 'required|array|min:1',
            'weekly_capacity_hours' => 'required|integer|min:1|max:80',
            'division' => 'nullable|string|max:100',
            'notification_preferences' => 'nullable|array',
        ]);

        $userId = $validated['user_id'];
        $user = DB::table('users')->where('id', $userId)->first();

        // Check if already on team and active
        $existing = DB::table('design_user_profiles')->where('user_id', $userId)->first();
        if ($existing && $existing->is_active) {
            return response()->json([
                'status' => 'error',
                'message' => "User {$user->name} already belongs to the Design Team.",
            ], 422);
        }

        $division = $validated['division'] ?? ($user->department ?: 'Design');

        DB::table('design_user_profiles')->updateOrInsert(
            ['user_id' => $userId],
            [
                'division' => $division,
                'skill_tags' => json_encode($validated['skill_tags']),
                'weekly_capacity_hours' => $validated['weekly_capacity_hours'],
                'notification_preferences' => json_encode($validated['notification_preferences'] ?? ['in_app' => true, 'email' => true]),
                'is_active' => true,
                'updated_at' => now(),
                'created_at' => $existing ? $existing->created_at : now(),
            ]
        );

        $auth = $this->resolveAuthUser($request);
        $actorId = $auth->id ?? ($auth->sub ?? null);
        $this->logAudit(null, $actorId, 'team_member_added', null, [
            'user_id' => $userId,
            'name' => $user->name,
            'skills' => $validated['skill_tags'],
            'capacity' => $validated['weekly_capacity_hours'],
        ], "Added {$user->name} to Design Team.");

        return response()->json([
            'status' => 'success',
            'message' => "{$user->name} added to the Design Team successfully.",
        ], 201);
    }

    /**
     * @route POST /api/design/create-designer
     * Create new designer account (reuses Coordinator/Admin account creation workflow)
     */
    public function createNewDesignerAccount(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:6',
            'phone' => 'nullable|string|max:20',
            'account_type' => 'required|string|in:student,non-student',
            'skill_tags' => 'required|array|min:1',
            'weekly_capacity_hours' => 'required|integer|min:1|max:80',
            'division' => 'nullable|string|max:100',
            // Student specific fields if student
            'course' => 'nullable|string|max:100',
            'batch' => 'nullable|string|max:50',
            'semester' => 'nullable|integer|min:1|max:12',
            'student_designation' => 'nullable|string|in:nova,orbit,spark',
        ]);

        $isStudent = ($validated['account_type'] === 'student');
        $role = $isStudent ? 'student' : 'developer'; // narrow supported designer role
        $permissions = $isStudent
            ? ['view-student', 'view-projects', 'view-communication', 'view-design']
            : ['view-design', 'view-projects', 'view-communication'];

        $userId = DB::table('users')->insertGetId([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => \Illuminate\Support\Facades\Hash::make($validated['password']),
            'phone' => $validated['phone'] ?? null,
            'role' => $role,
            'permissions' => json_encode($permissions),
            'department' => $validated['division'] ?? 'Design & Creative Studio',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Student Profile (if student designer)
        if ($isStudent) {
            DB::table('student_profiles')->insert([
                'student_id' => $userId,
                'course' => $validated['course'] ?? 'MCA',
                'batch' => $validated['batch'] ?? date('Y') . '-' . (date('Y') + 2),
                'semester' => (int)($validated['semester'] ?? 1),
                'designation' => $validated['student_designation'] ?? 'nova',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Design Profile
        DB::table('design_user_profiles')->insert([
            'user_id' => $userId,
            'division' => $validated['division'] ?? 'Design',
            'skill_tags' => json_encode($validated['skill_tags']),
            'weekly_capacity_hours' => (int)$validated['weekly_capacity_hours'],
            'notification_preferences' => json_encode(['in_app' => true, 'email' => true]),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $auth = $this->resolveAuthUser($request);
        $actorId = $auth->id ?? ($auth->sub ?? null);
        $this->logAudit(null, $actorId, 'designer_account_created', null, [
            'user_id' => $userId,
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $role,
        ], "Created new {$validated['account_type']} designer account for {$validated['name']}.");

        return response()->json([
            'status' => 'success',
            'message' => "Designer account for {$validated['name']} created successfully.",
            'user' => [
                'id' => $userId,
                'name' => $validated['name'],
                'email' => $validated['email'],
                'role' => $role,
            ]
        ], 201);
    }

    /**
     * @route PATCH /api/design/users/{id}/status
     * Activate or deactivate design team membership
     */
    public function toggleTeamMemberStatus(Request $request, $id)
    {
        $membership = DB::table('design_user_profiles')->where('user_id', $id)->first();
        if (!$membership) {
            return response()->json(['error' => 'Design profile not found'], 404);
        }

        $newActive = $request->has('is_active') ? (bool)$request->is_active : !$membership->is_active;

        DB::table('design_user_profiles')->where('user_id', $id)->update([
            'is_active' => $newActive,
            'updated_at' => now(),
        ]);

        $auth = $this->resolveAuthUser($request);
        $actorId = $auth->id ?? ($auth->sub ?? null);
        $action = $newActive ? 'membership_activated' : 'membership_deactivated';
        $user = DB::table('users')->where('id', $id)->first();
        $userName = $user ? $user->name : "User #{$id}";

        $this->logAudit(null, $actorId, $action, (string)$membership->is_active, (string)$newActive, "{$action} for {$userName}");

        return response()->json([
            'status' => 'success',
            'message' => "Membership for {$userName} " . ($newActive ? 'activated' : 'deactivated') . " successfully.",
            'is_active' => $newActive,
        ]);
    }

    /**
     * @route PUT /api/design/users/{id}/profile
     * Update user skills, capacity, division
     */
    public function updateUserProfile(Request $request, $id)
    {
        $auth = $this->resolveAuthUser($request);
        $role = strtolower((string) ($auth->role ?? ''));
        if (!in_array($role, ['design_head', 'admin'], true)) {
            if (($auth->id ?? null) != $id) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Forbidden: You cannot edit other team members.'
                ], 403);
            }
            if ($request->has('is_active') || $request->has('division') || $request->has('weekly_capacity_hours')) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Forbidden: You cannot modify administrative workspace access, division, or capacity allocation.'
                ], 403);
            }
        }

        $validated = $request->validate([
            'skill_tags' => 'nullable|array',
            'weekly_capacity_hours' => 'nullable|integer|min:0|max:80',
            'division' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        $data = [
            'updated_at' => Carbon::now(),
        ];
        if (isset($validated['skill_tags'])) $data['skill_tags'] = json_encode($validated['skill_tags']);
        if (isset($validated['weekly_capacity_hours'])) $data['weekly_capacity_hours'] = $validated['weekly_capacity_hours'];
        if (isset($validated['division'])) $data['division'] = $validated['division'];
        if (isset($validated['is_active'])) $data['is_active'] = $validated['is_active'];

        DB::table('design_user_profiles')->updateOrInsert(['user_id' => $id], $data);

        return response()->json([
            'status' => 'success',
            'message' => 'Design user profile updated.',
        ]);
    }

    /**
     * @route POST /api/design/tickets/{id}/reassign
     * Reassign ticket with required permission and recorded reason
     */
    public function reassignTicket(Request $request, $id)
    {
        $auth = $this->resolveAuthUser($request);
        if ($auth && $auth->role === 'student') {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden: Students cannot assign or reassign creative tickets.'
            ], 403);
        }

        $validated = $request->validate([
            'assigned_to' => 'required|integer|exists:users,id',
            'reason' => 'required|string|max:1000',
            'committed_delivery_date' => 'nullable|date',
            'estimated_hours' => 'nullable|numeric|min:0.5',
        ]);

        $ticket = DB::table('design_tickets')->where('id', $id)->first();
        if (!$ticket) {
            return response()->json(['error' => 'Ticket not found'], 404);
        }

        $prevAssigneeId = $ticket->assigned_to;
        $prevAssignee = $prevAssigneeId ? DB::table('users')->where('id', $prevAssigneeId)->value('name') : 'Unassigned';
        $newAssignee = DB::table('users')->where('id', $validated['assigned_to'])->value('name');

        $update = [
            'assigned_to' => $validated['assigned_to'],
            'updated_at' => now(),
        ];
        if (!empty($validated['committed_delivery_date'])) {
            $update['committed_delivery_date'] = $validated['committed_delivery_date'];
        }
        if (!empty($validated['estimated_hours'])) {
            $update['estimated_hours'] = $validated['estimated_hours'];
        }

        DB::table('design_tickets')->where('id', $id)->update($update);

        $auth = $this->resolveAuthUser($request);
        $actorId = $auth->id ?? ($auth->sub ?? null);
        $this->logAudit($id, $actorId, 'reassigned', $prevAssignee, $newAssignee, $validated['reason']);

        // Notify new designer
        $this->notifyUser(
            $id,
            $validated['assigned_to'],
            'ticket_reassigned',
            'Ticket Reassigned to You',
            "You have been assigned ticket {$ticket->ticket_number} ({$ticket->title}). Reason: {$validated['reason']}"
        );

        return response()->json([
            'status' => 'success',
            'message' => "Ticket {$ticket->ticket_number} reassigned to {$newAssignee}.",
        ]);
    }

    /**
     * @route GET /api/design/notifications
     * Reuses shared notifications table and synthesizes active action alerts
     */
    public function getNotifications(Request $request)
    {
        $auth = $this->resolveAuthUser($request);
        $userId = $auth->id ?? ($auth->sub ?? null);
        if (!$userId) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $notifs = DB::table('notifications')
            ->where('user_id', $userId)
            ->orderBy('created_at', 'desc')
            ->limit(30)
            ->get();

        // Synthesize Action Items matching Finance layout (scoped for students)
        $ticketsQuery = DB::table('design_tickets')
            ->leftJoin('projects', 'design_tickets.project_id', '=', 'projects.id')
            ->leftJoin('users as designers', 'design_tickets.assigned_to', '=', 'designers.id')
            ->select(
                'design_tickets.*',
                'projects.title as project_title',
                'designers.name as assigned_to_name'
            );

        if (strtolower((string) ($auth->role ?? '')) === 'student') {
            $ticketsQuery->where('design_tickets.assigned_to', $userId);
        }

        $allTickets = $ticketsQuery->get();

        $alerts = [];
        $now = Carbon::now();

        foreach ($allTickets as $t) {
            // 1. Unassigned Requests Queue
            if (!$t->assigned_to && !in_array($t->status, ['Approved', 'Closed', 'Cancelled'])) {
                $alerts[] = [
                    'id' => "unassigned-{$t->id}",
                    'category' => 'UNASSIGNED',
                    'type' => 'unassigned',
                    'ticketId' => $t->id,
                    'ticketNumber' => $t->ticket_number,
                    'title' => $t->title,
                    'projectName' => $t->project_title ?: $t->requesting_division,
                    'daysLeft' => $t->required_by ? (int)ceil($now->diffInDays(Carbon::parse($t->required_by), false)) : 0,
                    'isOverdue' => $t->required_by ? Carbon::parse($t->required_by)->isPast() : false,
                    'message' => "New creative brief '{$t->ticket_number}: {$t->title}' awaits designer allocation.",
                    'dateStr' => $t->required_by ? Carbon::parse($t->required_by)->format('M d, Y') : '',
                ];
            }

            // 2. Pending Approvals (Submitted / In Review)
            if (in_array($t->status, ['Submitted', 'In Review'])) {
                $alerts[] = [
                    'id' => "approval-{$t->id}",
                    'category' => 'APPROVAL',
                    'type' => 'approval',
                    'ticketId' => $t->id,
                    'ticketNumber' => $t->ticket_number,
                    'title' => $t->title,
                    'projectName' => $t->project_title ?: $t->requesting_division,
                    'daysLeft' => $t->committed_delivery_date ? (int)ceil($now->diffInDays(Carbon::parse($t->committed_delivery_date), false)) : 0,
                    'isOverdue' => false,
                    'message' => "Deliverable for '{$t->ticket_number}' has been submitted and is awaiting review.",
                    'dateStr' => $t->committed_delivery_date ? Carbon::parse($t->committed_delivery_date)->format('M d, Y') : '',
                ];
            }

            // 3. Active Revisions
            if ($t->status === 'Revision') {
                $alerts[] = [
                    'id' => "revision-{$t->id}",
                    'category' => 'REVISION',
                    'type' => 'revision',
                    'ticketId' => $t->id,
                    'ticketNumber' => $t->ticket_number,
                    'title' => $t->title,
                    'projectName' => $t->project_title ?: $t->requesting_division,
                    'daysLeft' => $t->committed_delivery_date ? (int)ceil($now->diffInDays(Carbon::parse($t->committed_delivery_date), false)) : 0,
                    'isOverdue' => false,
                    'message' => "Revision round active on '{$t->ticket_number}' (Assigned to {$t->assigned_to_name}).",
                    'dateStr' => $t->committed_delivery_date ? Carbon::parse($t->committed_delivery_date)->format('M d, Y') : '',
                ];
            }

            // 4. Overdue or Approaching Deadlines
            if (!in_array($t->status, ['Approved', 'Closed', 'Cancelled'])) {
                $targetDate = $t->committed_delivery_date ? Carbon::parse($t->committed_delivery_date) : ($t->required_by ? Carbon::parse($t->required_by) : null);
                if ($targetDate) {
                    $daysLeft = (int)ceil($now->diffInDays($targetDate, false));
                    if ($targetDate->isPast()) {
                        $alerts[] = [
                            'id' => "overdue-{$t->id}",
                            'category' => 'OVERDUE',
                            'type' => 'overdue',
                            'ticketId' => $t->id,
                            'ticketNumber' => $t->ticket_number,
                            'title' => $t->title,
                            'projectName' => $t->project_title ?: $t->requesting_division,
                            'daysLeft' => $daysLeft,
                            'isOverdue' => true,
                            'message' => "Deliverable '{$t->ticket_number}' is overdue by " . abs($daysLeft) . " day(s).",
                            'dateStr' => $targetDate->format('M d, Y'),
                        ];
                    } elseif ($daysLeft <= 2) {
                        $alerts[] = [
                            'id' => "deadline-{$t->id}",
                            'category' => 'DEADLINE',
                            'type' => 'deadline',
                            'ticketId' => $t->id,
                            'ticketNumber' => $t->ticket_number,
                            'title' => $t->title,
                            'projectName' => $t->project_title ?: $t->requesting_division,
                            'daysLeft' => $daysLeft,
                            'isOverdue' => false,
                            'message' => "Committed deadline approaching for '{$t->ticket_number}' in {$daysLeft} day(s).",
                            'dateStr' => $targetDate->format('M d, Y'),
                        ];
                    }
                }
            }
        }

        // Deduplicate alerts by id
        $uniqueAlerts = collect($alerts)->unique('id')->values()->all();

        return response()->json([
            'status' => 'success',
            'data' => $notifs,
            'alerts' => $uniqueAlerts,
            'unreadCount' => $notifs->where('is_read', 0)->count() + count($uniqueAlerts),
        ]);
    }

    /**
     * @route PATCH /api/design/notifications/{id}/read
     */
    public function markNotificationRead(Request $request, $id)
    {
        $auth = $this->resolveAuthUser($request);
        $userId = $auth->id ?? ($auth->sub ?? null);
        if (!$userId) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $notification = DB::table('notifications')->where('id', $id)->first();
        if (!$notification) {
            return response()->json(['error' => 'Notification not found'], 404);
        }

        if ((int) $notification->user_id !== (int) $userId) {
            return response()->json(['error' => 'Forbidden: Cannot mark another user\'s notification as read'], 403);
        }

        DB::table('notifications')
            ->where('id', $id)
            ->where('user_id', $userId)
            ->update(['is_read' => 1]);

        return response()->json(['status' => 'success']);
    }

    /**
     * @route GET /api/design/audit-logs
     * PDF Module 11: Admin-level global view, filterable by user and date range
     */
    public function getAuditLogs(Request $request)
    {
        $query = DB::table('design_audit_logs')
            ->leftJoin('users', 'design_audit_logs.user_id', '=', 'users.id')
            ->leftJoin('design_tickets', 'design_audit_logs.ticket_id', '=', 'design_tickets.id')
            ->select(
                'design_audit_logs.*',
                'users.name as actor_name',
                'users.email as actor_email',
                'design_tickets.ticket_number',
                'design_tickets.title as ticket_title'
            );

        if ($request->has('user_id') && !empty($request->user_id)) {
            $query->where('design_audit_logs.user_id', $request->user_id);
        }
        if ($request->has('ticket_id') && !empty($request->ticket_id)) {
            $query->where('design_audit_logs.ticket_id', $request->ticket_id);
        }

        $logs = $query->orderBy('design_audit_logs.created_at', 'desc')->limit(100)->get();

        return response()->json([
            'status' => 'success',
            'data' => $logs,
        ]);
    }

    /**
     * @route POST /api/design/tickets/{id}/time-log
     * Record design time spent on a ticket.
     */
    public function logTicketTime(Request $request, $id)
    {
        $user = $this->requireAuthUser($request);

        $ticket = DB::table('design_tickets')->where('id', $id)->first();
        if (!$ticket) {
            return response()->json(['status' => 'error', 'message' => 'Ticket not found'], 404);
        }

        $permissions = is_array($user->permissions ?? null) ? $user->permissions : [];
        $isGlobalManager = in_array($user->role ?? '', ['admin', 'design_head'], true)
            || in_array('system.admin', $permissions, true);

        if (!$isGlobalManager && (int) $ticket->assigned_to !== (int) $user->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized: You can only log time on tickets assigned to you.',
            ], 403);
        }

        $validated = $request->validate([
            'hours' => 'required|numeric|min:0.25|max:24',
            'description' => 'required|string|max:1000',
        ]);

        $hours = (float) $validated['hours'];
        $description = trim($validated['description']);
        $previousHours = (float) ($ticket->actual_hours_logged ?? 0);
        $newTotal = $previousHours + $hours;

        DB::transaction(function () use ($id, $hours, $user, $previousHours, $newTotal, $description) {
            DB::table('design_tickets')->where('id', $id)->update([
                'actual_hours_logged' => DB::raw("COALESCE(actual_hours_logged, 0) + {$hours}"),
                'updated_at' => Carbon::now(),
            ]);

            DB::table('design_work_logs')->insert([
                'ticket_id' => $id,
                'user_id' => $user->id,
                'work_date' => Carbon::now()->toDateString(),
                'hours_worked' => $hours,
                'notes' => $description,
                'approval_status' => 'approved',
                'approved_by' => $user->id,
                'approved_at' => Carbon::now(),
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]);

            DB::table('design_audit_logs')->insert([
                'ticket_id' => $id,
                'user_id' => $user->id,
                'action' => 'time_logged',
                'previous_value' => (string) $previousHours,
                'new_value' => (string) $newTotal,
                'reason' => $description,
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]);
        });

        return response()->json([
            'status' => 'success',
            'message' => "Logged {$hours} hours successfully.",
            'total_hours' => $newTotal,
        ]);
    }
}
