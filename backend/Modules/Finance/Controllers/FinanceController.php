<?php

namespace Modules\Finance\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Finance\Services\FinanceService;
use Modules\Project\Models\Project;
use DB;

class FinanceController extends Controller
{
    protected $financeService;

    private function currentUserId(Request $request): ?int
    {
        return $request->auth_user['sub'] ?? null;
    }

    public function __construct(FinanceService $financeService)
    {
        $this->financeService = $financeService;
    }

    public function getDashboard()
    {
        $summary = $this->financeService->getDashboardSummary();
        return response()->json($summary);
    }

    public function getProjects()
    {
        $projects = $this->financeService->getAllProjects();
        return response()->json($projects);
    }

    public function getProjectDetails($id)
    {
        $projectFinance = $this->financeService->getProjectFinanceDetails($id);

        if ($projectFinance) {
            return response()->json($projectFinance);
        }

        // Check if the project exists in projects table (excluding proposed and rejected)
        $project = Project::find($id);
        if ($project && !in_array(strtolower($project->status ?? ''), ['proposed', 'rejected'])) {
            $project->finance_lock = $this->financeService->buildFinanceLock($project);
            return response()->json([
                'initialized' => false,
                'project'     => $project,
                'message'     => 'Financial breakdown has not been initialized for this project yet.'
            ], 200);
        }

        return response()->json(['error' => 'Project not found'], 404);
    }

    public function getStudentPayments(Request $request)
    {
        $projectId = $request->query('project_id') ? (int) $request->query('project_id') : null;
        $payments = $this->financeService->getAllStudentPayments($projectId);
        return response()->json($payments);
    }

    public function getFacultyPayments()
    {
        $payments = $this->financeService->getAllFacultyPayments();
        return response()->json($payments);
    }

    public function getInvoices(Request $request)
    {
        $perPage = (int) $request->input('per_page', 20);
        $paginator = \Modules\Finance\Models\Invoice::with(['projectFinance.project', 'clientPayments', 'items'])
            ->orderBy('id', 'desc')
            ->paginate($perPage);

        $this->financeService->attachDesignTicketMetadata($paginator->getCollection());

        return response()->json([
            'status' => 'success',
            'data' => $paginator->items(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ]
        ]);
    }

    public function getExternalDesignTickets()
    {
        return response()->json($this->financeService->getExternalDesignTickets());
    }

    public function getTransactions(Request $request)
    {
        $sort = $request->query('sort');
        $projectId = $request->query('project_id') ?: $request->query('projectId');
        $designTicketId = $request->query('design_ticket_id') ? (int) $request->query('design_ticket_id') : null;
        $all = collect($this->financeService->getAllTransactions($sort, $projectId, $designTicketId));
        
        $perPage = (int) $request->query('per_page', 20);
        $page = (int) $request->query('page', 1);
        $total = $all->count();
        $items = $all->slice(($page - 1) * $perPage, $perPage)->values();

        return response()->json([
            'status' => 'success',
            'data' => $items,
            'pagination' => [
                'current_page' => $page,
                'last_page' => (int) ceil($total / max($perPage, 1)),
                'per_page' => $perPage,
                'total' => $total,
            ]
        ]);
    }

    public function updateAllocations(Request $request, $id)
    {
        $validated = $request->validate([
            'student_allocation' => 'required|numeric|min:0',
            'faculty_allocation' => 'required|numeric|min:0',
            'rlabz_allocation'   => 'required|numeric|min:0'
        ]);

        // ── Business Validation: Rule A + Rule B ──────────────────────────────
        $project = Project::findOrFail($id);
        $check = $this->financeService->validateProjectForFinancialWrite($project);
        if (!$check['valid']) {
            return response()->json(['message' => $check['message']], $check['http_status']);
        }
        // ─────────────────────────────────────────────────────────────────────

        $projectFinance = \Modules\Finance\Models\ProjectFinance::where('project_id', $id)->firstOrFail();

        // legacyAllocateCost — original allocation logic preserved below.
        // Do NOT remove; existing integrations may call this method directly.
        // Remove existing allocations
        DB::table('development_allocations')->where('project_finance_id', $projectFinance->id)->delete();

        // Insert new allocations
        DB::table('development_allocations')->insert([
            ['project_finance_id' => $projectFinance->id, 'category' => 'student', 'amount' => $validated['student_allocation'], 'created_at' => now(), 'updated_at' => now()],
            ['project_finance_id' => $projectFinance->id, 'category' => 'faculty', 'amount' => $validated['faculty_allocation'], 'created_at' => now(), 'updated_at' => now()],
            ['project_finance_id' => $projectFinance->id, 'category' => 'rlabz',   'amount' => $validated['rlabz_allocation'],   'created_at' => now(), 'updated_at' => now()],
        ]);

        return response()->json(['message' => 'Allocations updated successfully']);
    }

    /**
     * Create a new ProjectFinance record for a project.
     * POST /finance/projects
     *
     * Enforces Rule A (budget > 0) and Rule B (status not locked) before persisting.
     */
    public function addProjectFinance(Request $request)
    {
        $validated = $request->validate([
            'project_id'            => 'required|exists:projects,id',
            'estimated_cost'        => 'nullable|numeric|min:0',
            'dev_student'           => 'nullable|numeric|min:0',
            'dev_faculty'           => 'nullable|numeric|min:0',
            'dev_rlabz'             => 'nullable|numeric|min:0',
            'design_payroll_budget' => 'nullable|numeric|min:0',
            'overhead_budget'       => 'nullable|numeric|min:0',
            'host_ssl'              => 'nullable|numeric|min:0',
            'host_domain'           => 'nullable|numeric|min:0',
            'host_api'              => 'nullable|numeric|min:0',
            'maintenance_support'   => 'nullable|numeric|min:0',
        ]);

        // ── Business Validation: Rule A + Rule B ──────────────────────────────
        $project = Project::findOrFail($validated['project_id']);
        $check = $this->financeService->validateProjectForFinancialWrite($project);
        if (!$check['valid']) {
            return response()->json(['message' => $check['message']], $check['http_status']);
        }
        // ─────────────────────────────────────────────────────────────────────

        // Prevent duplicate finance records for the same project
        if (\Modules\Finance\Models\ProjectFinance::where('project_id', $validated['project_id'])->exists()) {
            return response()->json(['message' => 'A finance record already exists for this project.'], 422);
        }

        $devTotal = ($validated['dev_student'] ?? 0)
                  + ($validated['dev_faculty'] ?? 0)
                  + ($validated['dev_rlabz']   ?? 0);

        $overheadBudget = isset($validated['overhead_budget']) && $validated['overhead_budget'] !== null
            ? (float) $validated['overhead_budget']
            : (
                (float) ($validated['host_ssl'] ?? 0)
              + (float) ($validated['host_domain'] ?? 0)
              + (float) ($validated['host_api'] ?? 0)
              + (float) ($validated['maintenance_support'] ?? 0)
            );

        $designPayrollBudget = (float) ($validated['design_payroll_budget'] ?? 0.00);

        $pf = \Modules\Finance\Models\ProjectFinance::create([
            'project_id'               => $validated['project_id'],
            'total_development_amount' => $devTotal,
            'design_payroll_budget'    => $designPayrollBudget,
            'overhead_budget'          => $overheadBudget,
            'created_by'               => $this->currentUserId($request),
        ]);

        // Development allocations
        $allocations = [];
        foreach (['student' => 'dev_student', 'faculty' => 'dev_faculty', 'rlabz' => 'dev_rlabz'] as $cat => $key) {
            if (!empty($validated[$key])) {
                $allocations[] = ['project_finance_id' => $pf->id, 'category' => $cat, 'amount' => $validated[$key], 'created_at' => now(), 'updated_at' => now()];
            }
        }
        if (!empty($allocations)) {
            DB::table('development_allocations')->insert($allocations);
        }

        return response()->json(['message' => 'Project finance record created successfully', 'data' => $pf->load('developmentAllocations')], 201);
    }

    public function recordClientPayment(Request $request)
    {
        $validated = $request->validate([
            'invoice_id' => 'required|exists:invoices,id',
            'amount' => 'required|numeric|min:0.01',
            'payment_date' => 'required|date',
            'payment_method' => 'nullable|string',
            'payment_reference' => 'nullable|string',
            'remarks' => 'nullable|string'
        ]);
        
        $validated['recorded_by'] = $this->currentUserId($request);

        $payment = \Modules\Finance\Models\ClientPayment::create($validated);

        return response()->json([
            'message' => 'Payment recorded successfully',
            'data' => $payment
        ]);
    }

    public function recordStudentPayment(Request $request, $id)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'payment_date' => 'required|date',
            'designation' => 'nullable|string',
            'approved_hours' => 'nullable|numeric',
            'hourly_rate' => 'nullable|numeric'
        ]);
        
        $validated['project_student_id'] = $id;

        $payment = \Modules\Finance\Models\StudentPayment::create($validated);

        return response()->json([
            'message' => 'Student payment processed successfully',
            'data' => $payment,
            'id' => $id
        ]);
    }

    public function recordFacultyPayment(Request $request)
    {
        $validated = $request->validate([
            'project_faculty_id' => 'required|exists:project_faculty,id',
            'amount' => 'required|numeric|min:0.01',
            'payment_date' => 'required|date',
            'status' => 'nullable|string'
        ]);

        $payment = \Modules\Finance\Models\FacultyPayment::create($validated);

        return response()->json([
            'message' => 'Faculty payment processed successfully',
            'data' => $payment
        ]);
    }
    public function getStudentHourlyRateHistory()
    {
        $history = \DB::table('student_hourly_rate_history')
            ->join('users', 'student_hourly_rate_history.updated_by', '=', 'users.id')
            ->select('student_hourly_rate_history.*', 'users.name as updated_by_name')
            ->orderBy('created_at', 'desc')
            ->get();
        return response()->json($history);
    }

    public function updateStudentHourlyRate(Request $request)
    {
        $validated = $request->validate([
            'new_rate' => 'required|numeric|min:0'
        ]);

        $setting = \DB::table('finance_settings')->first();
        $oldRate = $setting ? $setting->student_hourly_rate : 0;

        \DB::table('student_hourly_rate_history')->insert([
            'old_rate' => $oldRate,
            'new_rate' => $validated['new_rate'],
            'updated_by' => $this->currentUserId($request),
            'created_at' => now(),
            'updated_at' => now()
        ]);

        if ($setting) {
            \DB::table('finance_settings')->update(['student_hourly_rate' => $validated['new_rate'], 'updated_at' => now()]);
        } else {
            \DB::table('finance_settings')->insert(['student_hourly_rate' => $validated['new_rate'], 'created_at' => now(), 'updated_at' => now()]);
        }

        return response()->json(['message' => 'Rate updated successfully', 'new_rate' => $validated['new_rate']]);
    }

    public function renewSsl(Request $request, $hostingChargeId)
    {
        $validated = $request->validate([
            'renewal_date' => 'required|date',
            'new_expiry_date' => 'required|date',
            'renewal_amount' => 'required|numeric|min:0',
            'payment_reference' => 'nullable|string',
            'remarks' => 'nullable|string'
        ]);

        $hostingCharge = \Modules\Finance\Models\HostingCharge::findOrFail($hostingChargeId);

        $overheadCheck = $this->financeService->evaluateOverheadCeiling((int) $hostingCharge->project_finance_id, (float) $validated['renewal_amount']);

        \DB::table('ssl_renewal_history')->insert([
            'hosting_charge_id' => $hostingCharge->id,
            'renewal_date' => $validated['renewal_date'],
            'previous_expiry_date' => $hostingCharge->expiry_date,
            'new_expiry_date' => $validated['new_expiry_date'],
            'renewal_amount' => $validated['renewal_amount'],
            'payment_reference' => $validated['payment_reference'] ?? null,
            'remarks' => $validated['remarks'] ?? null,
            'renewed_by' => $this->currentUserId($request),
            'created_at' => now(),
            'updated_at' => now()
        ]);

        $hostingCharge->expiry_date = $validated['new_expiry_date'];
        $hostingCharge->save();

        return response()->json([
            'message' => 'SSL renewed successfully',
            'data' => $hostingCharge,
            'overhead_check' => $overheadCheck
        ]);
    }

    public function getSslRenewalHistory()
    {
        $history = \DB::table('ssl_renewal_history')
            ->join('hosting_charges', 'ssl_renewal_history.hosting_charge_id', '=', 'hosting_charges.id')
            ->join('project_finances', 'hosting_charges.project_finance_id', '=', 'project_finances.id')
            ->join('projects', 'project_finances.project_id', '=', 'projects.id')
            ->leftJoin('users', 'ssl_renewal_history.renewed_by', '=', 'users.id')
            ->select(
                'ssl_renewal_history.*',
                'projects.id as project_id',
                'projects.title as project_name',
                'hosting_charges.reference_details as hosting_details',
                'users.name as renewed_by_name'
            )
            ->orderBy('ssl_renewal_history.renewal_date', 'desc')
            ->get();
        return response()->json($history);
    }

    public function getStudentHourlyRate()
    {
        $setting = \DB::table('finance_settings')->first();
        $rate = $setting ? (float) $setting->student_hourly_rate : 0;
        return response()->json(['student_hourly_rate' => $rate]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Design Payroll, Global Design Budget Pool & Deliverable Rate Card
    // ─────────────────────────────────────────────────────────────────────────

    public function getDesignBudget()
    {
        return response()->json($this->financeService->getDesignBudgetSummary());
    }

    public function getDesignRates()
    {
        return response()->json($this->financeService->getDesignRatesWithHistory());
    }

    public function updateDesignRates(Request $request)
    {
        $rawRates = $request->input('rates');
        $ratesMap = [];

        if (is_array($rawRates)) {
            if (array_is_list($rawRates)) {
                $request->validate([
                    'rates'               => 'required|array|min:1',
                    'rates.*.work_type'   => 'required|string',
                    'rates.*.unit_rate'   => 'required|numeric|min:0',
                ]);
                foreach ($rawRates as $item) {
                    $ratesMap[$item['work_type']] = (float) $item['unit_rate'];
                }
            } else {
                foreach ($rawRates as $workType => $val) {
                    if (!is_numeric($val) || (float) $val < 0) {
                        return response()->json(['message' => "Invalid unit rate for {$workType}. Must be a non-negative number."], 422);
                    }
                    $ratesMap[$workType] = (float) $val;
                }
            }
        } else {
            foreach (array_keys(FinanceService::DESIGN_WORK_TYPES) as $wt) {
                if ($request->has($wt)) {
                    $val = $request->input($wt);
                    if (!is_numeric($val) || (float) $val < 0) {
                        return response()->json(['message' => "Invalid unit rate for {$wt}. Must be a non-negative number."], 422);
                    }
                    $ratesMap[$wt] = (float) $val;
                }
            }
        }

        if (empty($ratesMap)) {
            return response()->json(['message' => 'At least one deliverable unit rate is required.'], 422);
        }

        $result = $this->financeService->updateDesignRates($ratesMap, $this->currentUserId($request));

        return response()->json([
            'message' => 'Design deliverable rates updated successfully.',
            ...$result,
        ]);
    }

    public function updateProjectDesignBudget(Request $request, $id)
    {
        $validated = $request->validate([
            'design_payroll_budget' => 'required|numeric|min:0',
        ]);

        $project = Project::findOrFail($id);
        $check = $this->financeService->validateProjectForFinancialWrite($project);
        if (!$check['valid']) {
            return response()->json(['message' => $check['message']], $check['http_status']);
        }

        $pf = \Modules\Finance\Models\ProjectFinance::where('project_id', $id)->firstOrFail();
        $newBudget = round((float) $validated['design_payroll_budget'], 2);

        $pf->design_payroll_budget = $newBudget;
        $pf->save();

        $pool = $this->financeService->getProjectDesignPayrollPool((int) $pf->id, (int) $pf->project_id);
        $warnings = [];

        if ($newBudget < $pool['consumed_design_payroll']) {
            $overage = round($pool['consumed_design_payroll'] - $newBudget, 2);
            $warnings[] = "Updated Design Budget (₹" . number_format($newBudget, 2) . ") is below already paid design payroll (₹" . number_format($pool['consumed_design_payroll'], 2) . ") by ₹" . number_format($overage, 2) . ".";
        }

        $projectBudget = (float) ($project->budget ?? 0);
        $totalAllocated = (float) ($pf->total_development_amount ?? 0) + (float) ($pf->overhead_budget ?? 0) + $newBudget;
        if ($projectBudget > 0 && $totalAllocated > $projectBudget) {
            $warnings[] = "Combined project allocations (₹" . number_format($totalAllocated, 2) . ") exceed the approved project budget (₹" . number_format($projectBudget, 2) . ").";
        }

        return response()->json([
            'message'  => 'Design Budget updated successfully.',
            'warnings' => $warnings,
            ...$pool,
        ]);
    }

    public function getDesignPayments(Request $request)
    {
        $projectId = $request->query('project_id') ? (int) $request->query('project_id') : null;
        $scope = $request->query('scope') ? (string) $request->query('scope') : null;
        $designTicketId = $request->query('design_ticket_id') ? (int) $request->query('design_ticket_id') : null;
        return response()->json($this->financeService->getDesignPayrollSummary($projectId, $scope, $designTicketId));
    }
}
