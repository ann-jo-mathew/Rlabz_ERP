<?php

namespace Modules\Finance\Services;

use Modules\Finance\Models\ProjectFinance;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\StudentPayment;
use Modules\Finance\Models\HostingCharge;
use Modules\Finance\Models\DesignBudgetAllocation;
use Modules\Finance\Models\DesignRate;
use Modules\Finance\Models\DesignRateHistory;
use Modules\Finance\Models\DesignPayment;
use Modules\Director\Models\Notification;
use Modules\Project\Models\Project;
use Modules\Project\Models\Task;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;
use DB;

class FinanceService
{
    public const DESIGN_WORK_TYPES = [
        'poster'          => 'Poster / Static Graphic',
        'social_creative' => 'Social Media Creative',
        'video_motion'    => 'Video / Reel / Motion Graphic',
        'presentation'    => 'Presentation / Document',
        'other'           => 'Other Work',
    ];

    public const DESIGN_VERIFIED_STATUSES = ['Approved', 'Closed'];
    // ─────────────────────────────────────────────────────────────────────────
    // BUSINESS VALIDATION RULES
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Rule A + Rule B combined guard for all financial write operations.
     *
     * Rule A: Project budget must be set and > 0.
     * Rule B: Project status must not be 'closed', 'completed', or 'cancelled'.
     *
     * @param  \Modules\Project\Models\Project  $project
     * @return array{valid: bool, message: string, http_status: int}
     */
    public function validateProjectForFinancialWrite(Project $project): array
    {
        // Proposed or rejected projects are pending executive approval
        if (in_array(strtolower($project->status ?? ''), ['proposed', 'rejected'])) {
            $label = ucfirst($project->status ?? 'Proposed');
            return [
                'valid'       => false,
                'message'     => "Financial actions disabled: Project is {$label} and pending executive approval.",
                'http_status' => 422,
            ];
        }

        // Rule B – Status lock
        $lockedStatuses = ['closed', 'completed', 'cancelled'];
        if (in_array($project->status, $lockedStatuses)) {
            $label = ucfirst($project->status);
            return [
                'valid'       => false,
                'message'     => "Financial distributions are locked for {$label} projects.",
                'http_status' => 422,
            ];
        }

        // Rule A – Budget guard
        if (is_null($project->budget) || (float) $project->budget <= 0) {
            return [
                'valid'       => false,
                'message'     => 'Cannot allocate costs: Project does not have an approved budget set.',
                'http_status' => 422,
            ];
        }

        return ['valid' => true, 'message' => '', 'http_status' => 200];
    }

    /**
     * Build a finance_lock descriptor for a project (used in list responses
     * so the frontend can disable write actions without an extra API call).
     *
     * @param  \Modules\Project\Models\Project  $project
     * @return array{locked: bool, reason: string|null}
     */
    public function buildFinanceLock(Project $project): array
    {
        $lockedStatuses = ['closed', 'completed', 'cancelled'];
        if (in_array($project->status, $lockedStatuses)) {
            return ['locked' => true, 'reason' => 'status', 'label' => ucfirst($project->status)];
        }
        if (is_null($project->budget) || (float) $project->budget <= 0) {
            return ['locked' => true, 'reason' => 'no_budget', 'label' => 'No Approved Budget'];
        }
        return ['locked' => false, 'reason' => null, 'label' => null];
    }

    // ─────────────────────────────────────────────────────────────────────────

    public function getApprovedHourlyRate($projectStudentId = null)
    {
        $setting = DB::table('finance_settings')->first();
        return $setting ? (float) $setting->student_hourly_rate : 0;
    }

    public function getConsumedOverhead($projectFinanceId)
    {
        $pf = ProjectFinance::with(['hostingCharges', 'maintenanceSupportCharges'])->find($projectFinanceId);
        if (!$pf) return 0.0;
        return (float) $pf->consumed_overhead;
    }

    public function evaluateOverheadCeiling($projectFinanceId, $additionalAmount = 0)
    {
        $pf = ProjectFinance::with(['hostingCharges', 'maintenanceSupportCharges'])->find($projectFinanceId);
        if (!$pf) {
            return [
                'valid'             => false,
                'exceeded'          => false,
                'overhead_budget'   => 0.0,
                'consumed_overhead' => 0.0,
                'new_total'         => 0.0,
                'remaining'         => 0.0,
                'overage'           => 0.0,
                'warning'           => 'Project finance record not found.'
            ];
        }

        $budget   = (float) ($pf->overhead_budget ?? 0);
        $consumed = (float) $pf->consumed_overhead;
        $newTotal = $consumed + (float) $additionalAmount;
        $remaining = max(0, $budget - $consumed);
        $exceeded  = ($budget > 0) && ($newTotal > $budget);
        $overage   = $exceeded ? round($newTotal - $budget, 2) : 0.0;

        return [
            'valid'             => true,
            'exceeded'          => $exceeded,
            'is_over_budget'    => $exceeded,
            'overhead_budget'   => round($budget, 2),
            'consumed_overhead' => round($consumed, 2),
            'new_total'         => round($newTotal, 2),
            'remaining'         => round($remaining, 2),
            'overage'           => $overage,
            'warning'           => $exceeded
                ? "This expense exceeds the allocated overhead budget pool (₹" . number_format($budget, 2) . ") by ₹" . number_format($overage, 2) . "."
                : null
        ];
    }

    /**
     * Compute Student Allocation pool totals for a project finance record.
     *
     * @param  int  $projectFinanceId
     * @param  int  $projectId
     * @return array{student_allocation: float, consumed_student_payroll: float, remaining_student_allocation: float}
     */
    public function getStudentAllocationPool(int $projectFinanceId, int $projectId): array
    {
        $studentAllocation = (float) DB::table('development_allocations')
            ->where('project_finance_id', $projectFinanceId)
            ->where('category', 'student')
            ->sum('amount');

        $consumedStudentPayroll = (float) DB::table('student_payments')
            ->join('project_student', 'student_payments.project_student_id', '=', 'project_student.id')
            ->where('project_student.project_id', $projectId)
            ->sum('student_payments.amount');

        return [
            'student_allocation'           => round($studentAllocation, 2),
            'consumed_student_payroll'     => round($consumedStudentPayroll, 2),
            'remaining_student_allocation' => round($studentAllocation - $consumedStudentPayroll, 2),
        ];
    }

    /**
     * Compute Faculty Allocation pool totals for a project finance record.
     *
     * @param  int  $projectFinanceId
     * @param  int  $projectId
     * @return array{faculty_allocation: float, consumed_faculty_payroll: float, remaining_faculty_allocation: float}
     */
    public function getFacultyAllocationPool(int $projectFinanceId, int $projectId): array
    {
        $facultyAllocation = (float) DB::table('development_allocations')
            ->where('project_finance_id', $projectFinanceId)
            ->where('category', 'faculty')
            ->sum('amount');

        $consumedFacultyPayroll = (float) DB::table('faculty_payments')
            ->join('project_faculty', 'faculty_payments.project_faculty_id', '=', 'project_faculty.id')
            ->where('project_faculty.project_id', $projectId)
            ->sum('faculty_payments.amount');

        return [
            'faculty_allocation'           => round($facultyAllocation, 2),
            'consumed_faculty_payroll'     => round($consumedFacultyPayroll, 2),
            'remaining_faculty_allocation' => round($facultyAllocation - $consumedFacultyPayroll, 2),
        ];
    }

    /**
     * Compute Design Student Payroll budget pool totals for a project finance record.
     *
     * @return array{design_payroll_budget: float, consumed_design_payroll: float, remaining_design_payroll_budget: float}
     */
    public function getProjectDesignPayrollPool(int $projectFinanceId, int $projectId): array
    {
        $pf = ProjectFinance::find($projectFinanceId);
        $budget = (float) ($pf?->design_payroll_budget ?? 0);

        $consumed = (Schema::hasTable('design_payments') && Schema::hasColumn('design_payments', 'project_id'))
            ? (float) DesignPayment::where('project_id', $projectId)->sum('amount')
            : 0.0;

        return [
            'design_payroll_budget'           => round($budget, 2),
            'consumed_design_payroll'         => round($consumed, 2),
            'remaining_design_payroll_budget' => round($budget - $consumed, 2),
        ];
    }

    /**
     * Evaluate non-blocking soft warnings for project Design Student Payroll budget usage.
     */
    public function evaluateProjectDesignPayrollCeiling(int $projectFinanceId, float $additionalAmount = 0.0): array
    {
        $pf = ProjectFinance::find($projectFinanceId);
        if (!$pf) {
            return [
                'valid'                  => false,
                'approaching'            => false,
                'exceeded'               => false,
                'design_payroll_budget'  => 0.0,
                'consumed'               => 0.0,
                'new_total'              => 0.0,
                'remaining'              => 0.0,
                'overage'                => 0.0,
                'warning'                => 'Project finance record not found.',
            ];
        }

        $budget = (float) ($pf->design_payroll_budget ?? 0);
        $consumed = (Schema::hasTable('design_payments') && Schema::hasColumn('design_payments', 'project_id'))
            ? (float) DesignPayment::where('project_id', $pf->project_id)->sum('amount')
            : 0.0;
        $newTotal = round($consumed + $additionalAmount, 2);
        $remaining = round($budget - $consumed, 2);
        $exceeded = $newTotal > $budget;
        $overage = $exceeded ? round($newTotal - $budget, 2) : 0.0;
        $approaching = !$exceeded && $budget > 0 && ($newTotal / $budget) >= 0.8;

        $warning = null;
        if ($exceeded) {
            $warning = "Design payroll payout exceeds the allocated project Design Budget (₹" . number_format($budget, 2) . ") by ₹" . number_format($overage, 2) . ".";
        } elseif ($approaching) {
            $pct = round(($newTotal / $budget) * 100);
            $warning = "Approaching Design Budget limit ({$pct}% used; ₹" . number_format(max(0, $budget - $newTotal), 2) . " remaining after payout).";
        }

        return [
            'valid'                  => true,
            'approaching'            => $approaching,
            'exceeded'               => $exceeded,
            'is_over_budget'         => $exceeded,
            'design_payroll_budget'  => round($budget, 2),
            'consumed'               => round($consumed, 2),
            'new_total'              => $newTotal,
            'remaining'              => $remaining,
            'overage'                => $overage,
            'warning'                => $warning,
        ];
    }

    public function getDashboardSummary()
    {
        $totalInvoiced = Invoice::all()->sum('grand_total');
        $totalCollected = Invoice::get()->sum('total_paid'); // using accessor sum

        $hostingCharges = HostingCharge::sum('amount');
        $sslRenewals = DB::table('ssl_renewal_history')->sum('renewal_amount');
        $maintenanceCharges = \Modules\Finance\Models\MaintenanceSupportCharge::sum('amount');
        $studentPayments = StudentPayment::sum('amount');
        $facultyPayments = \Modules\Finance\Models\FacultyPayment::sum('amount');
        $designPayments = Schema::hasTable('design_payments')
            ? (float) DesignPayment::sum('amount')
            : 0.0;

        $totalOtherExpenses = $hostingCharges + $sslRenewals + $maintenanceCharges;
        $totalExpenses = $studentPayments + $facultyPayments + $designPayments + $totalOtherExpenses;

        // Total Profit = Total Revenue/Billing - Total Costs.
        $totalProfit = $totalInvoiced - $totalExpenses;

        // SSL Expiry notifications are now handled by a dedicated asynchronous endpoint/service.
        // The dashboard load should not wait for live SSL fetching.
        $sslExpiring = [];

        return [
            'totalBilling' => round($totalInvoiced, 2),
            'totalCollected' => round($totalCollected, 2),
            'pendingFromClient' => max(0, round($totalInvoiced - $totalCollected, 2)),
            'totalPayroll' => round($studentPayments, 2),
            'totalFaculty' => round($facultyPayments, 2),
            'totalDesignPayroll' => round($designPayments, 2),
            // totalOtherExpenses = hosting + ssl renewals only (NOT maintenance, which is separate)
            'totalOtherExpenses' => round($hostingCharges + $sslRenewals, 2),
            'totalMaintenance' => round($maintenanceCharges, 2),
            'totalExpenses' => round($totalExpenses, 2),
            'totalProfit' => round($totalProfit, 2),
            'projectProfit' => round($totalCollected - $totalExpenses, 2),
            'sslExpiring' => $sslExpiring,
        ];
    }

    /**
     * Turns the SSL expiry warnings above into rows in the generic `notifications`
     * table (one per coordinator per hosting charge), so they surface via the bell
     * icon instead of a standalone page banner. Does not change how expiry itself is
     * calculated — this only mirrors getSslExpiryWarnings()'s existing output.
     * updateOrCreate avoids re-spamming a notification on every dashboard load while
     * still refreshing the message text as days-remaining changes.
     */
    public function syncSslExpiryNotifications($sslExpiring = null)
    {
        $sslExpiring = $sslExpiring ?? $this->getSslExpiryWarnings();
        if ($sslExpiring->isEmpty()) {
            return;
        }

        $coordinatorIds = DB::table('users')->where('role', 'coordinator')->pluck('id');
        if ($coordinatorIds->isEmpty()) {
            return;
        }

        foreach ($sslExpiring as $warning) {
            $message = $warning['expired']
                ? "SSL certificate for project '{$warning['project_title']}' has expired ({$warning['expiry_date']})."
                : "SSL certificate for project '{$warning['project_title']}' is expiring in {$warning['days_until_expiry']} day(s) ({$warning['expiry_date']}).";

            foreach ($coordinatorIds as $userId) {
                Notification::updateOrCreate(
                    [
                        'user_id' => $userId,
                        'type' => 'ssl_expiry',
                        'project_id' => $warning['project_id'],
                    ],
                    [
                        'message' => $message,
                        'urgency' => 'urgent',
                    ]
                );
            }
        }
    }

    /**
     * SSL certificates (hosting_charges.charge_type = 'ssl') that are expiring within the
     * next 30 days or have already expired. Reuses the existing hosting_charges data —
     * no separate SSL certificate table/model. Distinct from ssl_renewal_history, which
     * tracks renewal payments rather than upcoming/overdue expiry.
     */
    public function getSslExpiryWarnings()
    {
        return HostingCharge::with('projectFinance.project')
            ->where('charge_type', 'ssl')
            ->whereNotNull('expiry_date')
            ->where('expiry_date', '<=', Carbon::now()->addDays(30))
            ->orderBy('expiry_date')
            ->get()
            ->map(function ($charge) {
                $expiry = Carbon::parse($charge->expiry_date)->startOfDay();
                $project = $charge->projectFinance->project ?? null;
                // Compare whole days (not time-of-day) so a cert expiring "today" reads as
                // 0 days remaining rather than already expired.
                $daysUntilExpiry = Carbon::now()->startOfDay()->diffInDays($expiry, false);

                return [
                    'hosting_charge_id' => $charge->id,
                    'project_id' => $project->id ?? null,
                    'project_title' => $project->title ?? 'Unknown project',
                    'expiry_date' => $expiry->toDateString(),
                    'days_until_expiry' => $daysUntilExpiry,
                    'expired' => $daysUntilExpiry < 0,
                ];
            })
            ->values();
    }

    public function getAllStudentPayments($projectId = null)
    {
        $query = DB::table('project_student')
            ->join('users', 'project_student.student_id', '=', 'users.id')
            ->join('projects', 'project_student.project_id', '=', 'projects.id')
            ->leftJoin('student_profiles', 'users.id', '=', 'student_profiles.student_id')
            ->select('users.name as student_name', 'student_profiles.designation as designation', 'projects.title as project_name', 'projects.id as project_id', 'project_student.id as project_student_id', 'users.id as user_id');

        if ($projectId) {
            $query->where('project_student.project_id', $projectId);
        }

        $students = $query->get();
        $projectStudentIds = $students->pluck('project_student_id')->filter()->toArray();

        // Batch pre-fetch work logs
        $workLogsMap = [];
        if (!empty($projectStudentIds)) {
            $workLogRows = DB::table('student_work_logs')
                ->join('tasks', 'student_work_logs.task_id', '=', 'tasks.id')
                ->whereIn('student_work_logs.project_student_id', $projectStudentIds)
                ->where('student_work_logs.approval_status', 'approved')
                ->where('tasks.status', 'completed')
                ->select(
                    'student_work_logs.project_student_id',
                    DB::raw('SUM(student_work_logs.hours_worked) as total_hours'),
                    DB::raw('COUNT(DISTINCT tasks.id) as completed_tasks')
                )
                ->groupBy('student_work_logs.project_student_id')
                ->get();
            foreach ($workLogRows as $wlr) {
                $workLogsMap[$wlr->project_student_id] = [
                    'hours' => (float) $wlr->total_hours,
                    'completed_tasks' => (int) $wlr->completed_tasks,
                ];
            }
        }

        // Batch pre-fetch student payments
        $paymentsMap = [];
        if (!empty($projectStudentIds)) {
            $paymentRows = DB::table('student_payments')
                ->whereIn('project_student_id', $projectStudentIds)
                ->select('project_student_id', DB::raw('SUM(amount) as total_paid'))
                ->groupBy('project_student_id')
                ->get();
            foreach ($paymentRows as $pr) {
                $paymentsMap[$pr->project_student_id] = (float) $pr->total_paid;
            }
        }

        $defaultRate = $this->getApprovedHourlyRate();

        foreach ($students as $student) {
            $psId = $student->project_student_id;
            $hours = $workLogsMap[$psId]['hours'] ?? 0;
            $completedTasks = $workLogsMap[$psId]['completed_tasks'] ?? 0;
            $rate = $defaultRate;
            $amountPaid = $paymentsMap[$psId] ?? 0;

            $student->designation = ucfirst($student->designation ?? 'None');
            $student->completed_tasks = $completedTasks;
            $student->approved_hours = $hours;
            $student->hourly_rate = $rate;
            $student->gross_amount = $hours * $rate;
            $student->amount_paid = $amountPaid;
            $student->remaining_payable = max(0, $student->gross_amount - $student->amount_paid);

            if ($student->gross_amount == 0 || $student->amount_paid == 0) {
                $student->status = 'Pending';
            } elseif ($student->remaining_payable == 0) {
                $student->status = 'Paid';
            } else {
                $student->status = 'Partially Paid';
            }
        }

        return $students;
    }

    public function getAllFacultyPayments()
    {
        $faculties = DB::table('project_faculty')
            ->join('users', 'project_faculty.faculty_id', '=', 'users.id')
            ->join('projects', 'project_faculty.project_id', '=', 'projects.id')
            ->select('users.name as faculty_name', 'projects.title as project_name', 'projects.id as project_id', 'project_faculty.id as project_faculty_id')
            ->get();

        $projectFacultyIds = $faculties->pluck('project_faculty_id')->filter()->toArray();
        $facultyPaymentsMap = [];
        if (!empty($projectFacultyIds)) {
            $fPayRows = DB::table('faculty_payments')
                ->whereIn('project_faculty_id', $projectFacultyIds)
                ->select(
                    'project_faculty_id',
                    DB::raw('SUM(amount) as total_amount'),
                    DB::raw('MAX(payment_date) as max_date')
                )
                ->groupBy('project_faculty_id')
                ->get();
            foreach ($fPayRows as $fpr) {
                $facultyPaymentsMap[$fpr->project_faculty_id] = [
                    'amount' => (float) $fpr->total_amount,
                    'payment_date' => $fpr->max_date,
                ];
            }
        }

        foreach ($faculties as $faculty) {
            $pfId = $faculty->project_faculty_id;
            $faculty->amount = $facultyPaymentsMap[$pfId]['amount'] ?? 0;
            $faculty->payment_date = $facultyPaymentsMap[$pfId]['payment_date'] ?? null;
            $faculty->status = $faculty->amount > 0 ? 'Paid' : 'Pending';
        }

        return $faculties;
    }

    public function getAllInvoices()
    {
        $invoices = Invoice::with(['projectFinance.project', 'clientPayments', 'items'])->get();
        return $this->attachDesignTicketMetadata($invoices);
    }

    /**
     * Fetch design tickets not tied to any ERP project (for External Design invoicing).
     */
    public function getExternalDesignTickets(): array
    {
        if (!Schema::hasTable('design_tickets')) {
            return [];
        }

        $externalTicketIds = $this->getExternalDesignTicketIds();

        return DB::table('design_tickets')
            ->whereNull('project_id')
            ->select('id', 'ticket_number', 'title', 'work_type', 'status', 'type_specific_fields', 'created_at')
            ->orderByDesc('id')
            ->get()
            ->map(function ($row) {
                $fields = json_decode($row->type_specific_fields ?? '{}', true);
                if (!is_array($fields)) {
                    $fields = [];
                }
                $workTypeLabel = self::DESIGN_WORK_TYPES[$row->work_type] ?? $row->work_type;

                return [
                    'id'                    => (int) $row->id,
                    'ticket_number'         => $row->ticket_number,
                    'title'                 => $row->title,
                    'work_type'             => $row->work_type,
                    'work_type_label'       => $workTypeLabel,
                    'status'                => $row->status,
                    'project_relation_type' => $fields['project_relation_type'] ?? 'none',
                    'external_project_name' => $fields['external_project_name'] ?? null,
                    'is_external_design'    => isset($externalTicketIds[(int) $row->id]),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Return standalone tickets explicitly related to external work or billed externally.
     *
     * @return array<int, true>
     */
    private function getExternalDesignTicketIds(): array
    {
        if (!Schema::hasTable('design_tickets')) {
            return [];
        }

        $ticketIds = [];
        $tickets = DB::table('design_tickets')
            ->whereNull('project_id')
            ->select('id', 'type_specific_fields')
            ->get();

        foreach ($tickets as $ticket) {
            $fields = json_decode($ticket->type_specific_fields ?? '{}', true);
            if (is_array($fields) && ($fields['project_relation_type'] ?? null) === 'external') {
                $ticketIds[] = (int) $ticket->id;
            }
        }

        if (Schema::hasTable('invoices') && Schema::hasColumn('invoices', 'design_ticket_id')) {
            $hasBillingType = Schema::hasColumn('invoices', 'billing_type');
            $hasProjectFinanceId = Schema::hasColumn('invoices', 'project_finance_id');

            if ($hasBillingType || $hasProjectFinanceId) {
                $invoiceQuery = DB::table('invoices')->whereNotNull('design_ticket_id');
                if ($hasBillingType && $hasProjectFinanceId) {
                    $invoiceQuery->where(function ($query) {
                        $query->where('billing_type', 'external_design')
                            ->orWhereNull('project_finance_id');
                    });
                } elseif ($hasBillingType) {
                    $invoiceQuery->where('billing_type', 'external_design');
                } else {
                    $invoiceQuery->whereNull('project_finance_id');
                }

                $ticketIds = array_merge($ticketIds, $invoiceQuery->pluck('design_ticket_id')->map(
                    fn ($id) => (int) $id
                )->all());
            }
        }

        return array_fill_keys(array_values(array_unique($ticketIds)), true);
    }

    /**
     * Attach read-only design_ticket summary metadata onto a collection/array of Invoice models.
     */
    public function attachDesignTicketMetadata($invoices)
    {
        if (empty($invoices)) {
            return $invoices;
        }

        $ticketIds = [];
        foreach ($invoices as $inv) {
            if (!empty($inv->design_ticket_id)) {
                $ticketIds[] = (int) $inv->design_ticket_id;
            }
        }
        $ticketIds = array_values(array_unique($ticketIds));

        $ticketsMap = [];
        if (!empty($ticketIds) && Schema::hasTable('design_tickets')) {
            $rows = DB::table('design_tickets')
                ->whereIn('id', $ticketIds)
                ->select('id', 'ticket_number', 'title', 'work_type', 'status', 'type_specific_fields')
                ->get();

            foreach ($rows as $row) {
                $fields = json_decode($row->type_specific_fields ?? '{}', true);
                if (!is_array($fields)) {
                    $fields = [];
                }
                $ticketsMap[(int) $row->id] = [
                    'id'                    => (int) $row->id,
                    'ticket_number'         => $row->ticket_number,
                    'title'                 => $row->title,
                    'work_type'             => $row->work_type,
                    'work_type_label'       => self::DESIGN_WORK_TYPES[$row->work_type] ?? $row->work_type,
                    'status'                => $row->status,
                    'external_project_name' => $fields['external_project_name'] ?? null,
                ];
            }
        }

        foreach ($invoices as $inv) {
            $tid = !empty($inv->design_ticket_id) ? (int) $inv->design_ticket_id : null;
            $inv->setAttribute('design_ticket', $tid ? ($ticketsMap[$tid] ?? null) : null);
        }

        return $invoices;
    }

    public function getAllTransactions($sort = null, $projectId = null, ?int $designTicketId = null)
    {
        $clientPayments = \Modules\Finance\Models\ClientPayment::with('invoice.projectFinance.project')->get();
        $externalDesignTicketIds = $this->getExternalDesignTicketIds();
        $designTicketIds = $clientPayments
            ->map(fn ($cp) => $cp->invoice?->design_ticket_id)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $designTicketsById = [];
        if (!empty($designTicketIds) && Schema::hasTable('design_tickets')) {
            $ticketRows = DB::table('design_tickets')
                ->whereIn('id', $designTicketIds)
                ->select('id', 'ticket_number', 'title')
                ->get();
            foreach ($ticketRows as $tr) {
                $designTicketsById[(int) $tr->id] = [
                    'ticket_number' => $tr->ticket_number,
                    'title'         => $tr->title,
                ];
            }
        }
        $studentPayments = StudentPayment::join('project_student', 'student_payments.project_student_id', '=', 'project_student.id')
            ->join('users', 'project_student.student_id', '=', 'users.id')
            ->join('projects', 'project_student.project_id', '=', 'projects.id')
            ->select('student_payments.*', 'users.name as student_name', 'projects.title as project_name', 'projects.id as project_id')
            ->get();
        
        $facultyPayments = \Modules\Finance\Models\FacultyPayment::join('project_faculty', 'faculty_payments.project_faculty_id', '=', 'project_faculty.id')
            ->join('users', 'project_faculty.faculty_id', '=', 'users.id')
            ->join('projects', 'project_faculty.project_id', '=', 'projects.id')
            ->select('faculty_payments.*', 'users.name as faculty_name', 'projects.title as project_name', 'projects.id as project_id')
            ->get();

        $hostingCharges = HostingCharge::join('project_finances', 'hosting_charges.project_finance_id', '=', 'project_finances.id')
            ->join('projects', 'project_finances.project_id', '=', 'projects.id')
            ->select('hosting_charges.*', 'projects.title as project_name', 'projects.id as project_id')
            ->get();

        $maintenanceCharges = \Modules\Finance\Models\MaintenanceSupportCharge::join('project_finances', 'maintenance_support_charges.project_finance_id', '=', 'project_finances.id')
            ->join('projects', 'project_finances.project_id', '=', 'projects.id')
            ->select('maintenance_support_charges.*', 'projects.title as project_name', 'projects.id as project_id')
            ->get();

        $sslRenewals = \DB::table('ssl_renewal_history')
            ->join('hosting_charges', 'ssl_renewal_history.hosting_charge_id', '=', 'hosting_charges.id')
            ->join('project_finances', 'hosting_charges.project_finance_id', '=', 'project_finances.id')
            ->join('projects', 'project_finances.project_id', '=', 'projects.id')
            ->select('ssl_renewal_history.*', 'projects.title as project_name', 'projects.id as project_id')
            ->get();

        $hasDpProjectCol = Schema::hasTable('design_payments') && Schema::hasColumn('design_payments', 'project_id');
        $hasDpTicketCol = Schema::hasTable('design_payments')
            && Schema::hasColumn('design_payments', 'design_ticket_id')
            && Schema::hasTable('design_tickets');

        $designPayments = Schema::hasTable('design_payments')
            ? DesignPayment::leftJoin('users', 'design_payments.student_id', '=', 'users.id')
                ->when($hasDpProjectCol, fn ($q) => $q->leftJoin('projects as payment_projects', 'design_payments.project_id', '=', 'payment_projects.id'))
                ->when($hasDpTicketCol, fn ($q) => $q->leftJoin('design_tickets as dt', 'design_payments.design_ticket_id', '=', 'dt.id'))
                ->when($hasDpTicketCol, fn ($q) => $q->leftJoin('projects as ticket_projects', 'dt.project_id', '=', 'ticket_projects.id'))
                ->select(array_values(array_filter([
                    'design_payments.*',
                    'users.name as student_name',
                    $hasDpProjectCol ? 'payment_projects.title as payment_project_title' : null,
                    $hasDpTicketCol ? 'dt.project_id as design_ticket_project_id' : null,
                    $hasDpTicketCol ? 'ticket_projects.title as ticket_project_title' : null,
                    $hasDpTicketCol ? 'dt.ticket_number as design_ticket_number' : null,
                    $hasDpTicketCol ? 'dt.title as design_ticket_title' : null,
                ])))
                ->get()
            : collect();

        $extClientByTicketId = [];
        if ($hasDpTicketCol && Schema::hasColumn('invoices', 'design_ticket_id')) {
            $dpTicketIds = $designPayments->pluck('design_ticket_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
            if (!empty($dpTicketIds)) {
                $invClients = Invoice::whereIn('design_ticket_id', $dpTicketIds)
                    ->whereNotNull('external_client_name')
                    ->select('design_ticket_id', 'external_client_name')
                    ->orderByDesc('id')
                    ->get();
                foreach ($invClients as $ic) {
                    $tid = (int) $ic->design_ticket_id;
                    if (!isset($extClientByTicketId[$tid]) && trim((string) $ic->external_client_name) !== '') {
                        $extClientByTicketId[$tid] = trim((string) $ic->external_client_name);
                    }
                }
            }
        }

        $transactions = [];
        
        foreach ($clientPayments as $cp) {
            $inv = $cp->invoice;
            $proj = $inv?->projectFinance?->project;
            $invNumber = $inv->invoice_number ?? 'Invoice';

            if ($inv && (
                ($inv->billing_type ?? 'project') === 'external_design'
                || (!empty($inv->design_ticket_id) && isset($externalDesignTicketIds[(int) $inv->design_ticket_id]))
                || trim((string) ($inv->external_client_name ?? '')) !== ''
            )) {
                $invoiceTicketId = !empty($inv->design_ticket_id) ? (int) $inv->design_ticket_id : null;
                $ticket = $invoiceTicketId ? ($designTicketsById[$invoiceTicketId] ?? null) : null;
                $clientName = trim((string) ($inv->external_client_name ?? ''));
                $ticketNum = $ticket['ticket_number'] ?? ($inv->design_ticket_id ? "Ticket #{$inv->design_ticket_id}" : null);
                $cpProjectId = null;
                $cpProjectName = $clientName !== ''
                    ? "External Design — {$clientName}"
                    : ($ticketNum ? "External Design — {$ticketNum}" : 'External Design');
                $detailParts = array_filter([
                    $clientName !== '' ? $clientName : null,
                    $ticket ? "{$ticket['ticket_number']} ({$ticket['title']})" : $ticketNum,
                ]);
                $cpDesc = 'Payment against ' . $invNumber . (!empty($detailParts) ? ' — ' . implode(' · ', $detailParts) : '');
                $cpTicketId = $inv->design_ticket_id ? (int) $inv->design_ticket_id : null;
                $cpTicketNumber = $ticket['ticket_number'] ?? ($invoiceTicketId ? "Ticket #{$invoiceTicketId}" : null);
                $cpIsExternal = true;
                $cpExtClient = $clientName !== '' ? $clientName : null;
            } elseif ($proj) {
                $cpProjectId = $proj->id;
                $cpProjectName = $proj->title;
                $cpDesc = 'Payment against ' . $invNumber;
                $cpTicketId = null;
                $cpTicketNumber = null;
                $cpIsExternal = false;
                $cpExtClient = null;
            } else {
                $cpProjectId = null;
                $cpProjectName = 'Unknown';
                $cpDesc = 'Payment against ' . $invNumber;
                $cpTicketId = null;
                $cpTicketNumber = null;
                $cpIsExternal = false;
                $cpExtClient = null;
            }

            $transactions[] = [
                'id' => 'CP-'.$cp->id,
                'date' => $cp->payment_date,
                'projectId' => $cpProjectId,
                'projectName' => $cpProjectName,
                'designTicketId' => $cpTicketId,
                'designTicketNumber' => $cpTicketNumber,
                'externalClientName' => $cpExtClient,
                'isExternalDesign' => $cpIsExternal,
                'type' => 'Client Payment',
                'desc' => $cpDesc,
                'amount' => $cp->amount,
                'incomeExpense' => 'Income',
                'status' => 'Completed'
            ];
        }

        foreach ($studentPayments as $sp) {
            $transactions[] = [
                'id' => 'SP-'.$sp->id,
                'date' => $sp->payment_date,
                'projectId' => $sp->project_id,
                'projectName' => $sp->project_name,
                'type' => 'Student Payroll',
                'desc' => 'Payroll: ' . $sp->student_name,
                'amount' => $sp->amount,
                'incomeExpense' => 'Expense',
                'status' => 'Completed'
            ];
        }

        foreach ($facultyPayments as $fp) {
            $transactions[] = [
                'id' => 'FP-'.$fp->id,
                'date' => $fp->payment_date,
                'projectId' => $fp->project_id,
                'projectName' => $fp->project_name,
                'type' => 'Faculty/Resource',
                'desc' => 'Payment: ' . $fp->faculty_name,
                'amount' => $fp->amount,
                'incomeExpense' => 'Expense',
                'status' => 'Completed'
            ];
        }

        foreach ($hostingCharges as $hc) {
            // Distinguish SSL, Domain, Hosting, etc.
            $typeLabel = ucfirst($hc->charge_type) . ' Charge';
            $transactions[] = [
                'id' => 'HC-'.$hc->id,
                'date' => $hc->purchase_date ?? $hc->created_at->toDateString(),
                'projectId' => $hc->project_id,
                'projectName' => $hc->project_name,
                'type' => 'Hosting & Domain',
                'desc' => $typeLabel . ($hc->name_or_reference ? ': ' . $hc->name_or_reference : ''),
                'amount' => $hc->amount,
                'incomeExpense' => 'Expense',
                'status' => 'Completed'
            ];
        }

        foreach ($sslRenewals as $ssr) {
            $transactions[] = [
                'id' => 'SSL-'.$ssr->id,
                'date' => $ssr->renewal_date,
                'projectId' => $ssr->project_id,
                'projectName' => $ssr->project_name,
                'type' => 'SSL Renewal',
                'desc' => 'SSL Certificate Renewal',
                'amount' => $ssr->renewal_amount,
                'incomeExpense' => 'Expense',
                'status' => 'Completed'
            ];
        }

        foreach ($maintenanceCharges as $mc) {
            $transactions[] = [
                'id' => 'MC-'.$mc->id,
                'date' => $mc->start_date ?? optional($mc->created_at)->toDateString(),
                'projectId' => $mc->project_id,
                'projectName' => $mc->project_name,
                'type' => 'Maintenance Support',
                'desc' => 'Maintenance Charge' . ($mc->description ? ': ' . substr($mc->description, 0, 30) . '...' : ''),
                'amount' => $mc->amount,
                'incomeExpense' => 'Expense',
                'status' => 'Completed'
            ];
        }

        foreach ($designPayments as $dp) {
            $txnDate = $dp->payment_date;
            if ($txnDate instanceof \DateTimeInterface) {
                $txnDate = $txnDate->format('Y-m-d');
            } elseif (!$txnDate && $dp->created_at) {
                $txnDate = $dp->created_at instanceof \DateTimeInterface ? $dp->created_at->format('Y-m-d') : (string) $dp->created_at;
            }

            $dpProjectId = $dp->project_id ?? $dp->design_ticket_project_id ?? null;
            $dpTicketId = !empty($dp->design_ticket_id) ? (int) $dp->design_ticket_id : null;
            $isExternalDesign = $dpTicketId !== null
                && empty($dpProjectId)
                && isset($externalDesignTicketIds[$dpTicketId]);
            $dpExtClient = $isExternalDesign ? ($extClientByTicketId[$dpTicketId] ?? null) : null;
            $dpProjectTitle = $dp->payment_project_title ?? $dp->ticket_project_title ?? null;

            if (!empty($dpProjectTitle)) {
                $dpProjectName = $dpProjectTitle;
            } elseif ($isExternalDesign && !empty($dp->design_ticket_number)) {
                $dpProjectName = $dpExtClient
                    ? "External Design — {$dpExtClient}"
                    : "External Design — {$dp->design_ticket_number}";
            } elseif ($isExternalDesign) {
                $dpProjectName = $dpExtClient ? "External Design — {$dpExtClient}" : 'External Design';
            } else {
                $dpProjectName = 'Design Studio';
            }

            $dpDescParts = ['Design Payroll: ' . ($dp->student_name ?? 'Designer')];
            if (!empty($dp->design_ticket_number)) {
                $dpDescParts[] = "[{$dp->design_ticket_number}]";
            }
            if ($dpExtClient) {
                $dpDescParts[] = "({$dpExtClient})";
            }
            if ($dp->notes) {
                $dpDescParts[] = '- ' . $dp->notes;
            }

            $transactions[] = [
                'id' => 'DP-' . $dp->id,
                'date' => $txnDate ?: date('Y-m-d'),
                'projectId' => $dpProjectId,
                'projectName' => $dpProjectName,
                'designTicketId' => $dpTicketId,
                'designTicketNumber' => $dp->design_ticket_number ?? null,
                'externalClientName' => $dpExtClient,
                'isExternalDesign' => $isExternalDesign,
                'type' => 'Design Payroll',
                'desc' => implode(' ', $dpDescParts),
                'amount' => (float) $dp->amount,
                'incomeExpense' => 'Expense',
                'status' => 'Completed'
            ];
        }

        // Optional project, external-design scope, or ticket filtering
        if ($designTicketId !== null) {
            $transactions = array_values(array_filter($transactions, function ($t) use ($designTicketId) {
                return (int) ($t['designTicketId'] ?? 0) === $designTicketId;
            }));
        } elseif ($projectId && $projectId !== 'All') {
            $projFilterStr = (string) $projectId;
            if ($projFilterStr === 'external_design') {
                $transactions = array_values(array_filter($transactions, fn ($t) => !empty($t['isExternalDesign'])));
            } elseif (str_starts_with($projFilterStr, 'ticket:')) {
                $tidFilter = (int) substr($projFilterStr, strlen('ticket:'));
                $transactions = array_values(array_filter($transactions, fn ($t) => (int) ($t['designTicketId'] ?? 0) === $tidFilter));
            } else {
                $transactions = array_values(array_filter($transactions, function ($t) use ($projFilterStr) {
                    return (string) ($t['projectId'] ?? '') === $projFilterStr;
                }));
            }
        }

        // Ordering / grouping logic
        if ($sort === 'income_first' || $sort === 'grouped') {
            usort($transactions, function($a, $b) {
                if ($a['incomeExpense'] !== $b['incomeExpense']) {
                    return $a['incomeExpense'] === 'Income' ? -1 : 1;
                }
                $timeDiff = strtotime($b['date'] ?? 'now') - strtotime($a['date'] ?? 'now');
                if ($timeDiff !== 0) return $timeDiff;
                return strcmp($b['id'] ?? '', $a['id'] ?? '');
            });
        } elseif ($sort === 'expense_first') {
            usort($transactions, function($a, $b) {
                if ($a['incomeExpense'] !== $b['incomeExpense']) {
                    return $a['incomeExpense'] === 'Expense' ? -1 : 1;
                }
                $timeDiff = strtotime($b['date'] ?? 'now') - strtotime($a['date'] ?? 'now');
                if ($timeDiff !== 0) return $timeDiff;
                return strcmp($b['id'] ?? '', $a['id'] ?? '');
            });
        } elseif ($sort === 'oldest') {
            usort($transactions, function($a, $b) {
                $timeDiff = strtotime($a['date'] ?? 'now') - strtotime($b['date'] ?? 'now');
                if ($timeDiff !== 0) return $timeDiff;
                return strcmp($a['id'] ?? '', $b['id'] ?? '');
            });
        } else {
            // Default chronological (newest first)
            usort($transactions, function($a, $b) {
                $timeDiff = strtotime($b['date'] ?? 'now') - strtotime($a['date'] ?? 'now');
                if ($timeDiff !== 0) return $timeDiff;
                return strcmp($b['id'] ?? '', $a['id'] ?? '');
            });
        }

        return $transactions;
    }

    public function getAllProjects()
    {
        // Proposed and rejected projects are pending executive approval (higher than finance head)
        // and MUST NOT be viewed or listed in Finance until accepted / in_progress.
        // Closed, cancelled, and zero-budget projects remain visible in tables and dropdowns with status tags.
        $projects = Project::whereNotIn('status', ['proposed', 'rejected'])->get();
        $finances = ProjectFinance::with(['developmentAllocations', 'invoices.clientPayments', 'hostingCharges', 'maintenanceSupportCharges'])->get()->keyBy('project_id');
        
        $projects->each(function($project) use ($finances) {
            $pf = $finances->get($project->id);
            if ($pf) {
                $pf->append(['total_invoiced', 'total_collected', 'pending_amount', 'total_expenses', 'consumed_overhead', 'remaining_overhead', 'consumed_design_payroll', 'remaining_design_payroll_budget']);
            }
            $project->project_finance = $pf;

            // Attach finance_lock so the frontend can render UI constraints inline
            $project->finance_lock = $this->buildFinanceLock($project);
        });
        
        return $projects;
    }


    public function getProjectFinanceDetails($id)
    {
        $projectFinance = ProjectFinance::with(['project', 'invoices.clientPayments', 'developmentAllocations', 'hostingCharges', 'maintenanceSupportCharges'])->where('project_id', $id)->first();
        if (!$projectFinance || ($projectFinance->project && in_array(strtolower($projectFinance->project->status ?? ''), ['proposed', 'rejected']))) {
            return null;
        }

        $projectFinance->append(['total_invoiced', 'total_collected', 'pending_amount', 'total_expenses', 'consumed_overhead', 'remaining_overhead', 'consumed_design_payroll', 'remaining_design_payroll_budget']);

        // Fetch students via pivot, since we can't edit Project model
        $students = DB::table('project_student')
            ->join('users', 'project_student.student_id', '=', 'users.id')
            ->leftJoin('student_profiles', 'users.id', '=', 'student_profiles.student_id')
            ->where('project_student.project_id', $id)
            ->select('users.name as resource_name', 'student_profiles.designation as designation', 'project_student.id as project_student_id')
            ->get();
            
        $studentPsIds = $students->pluck('project_student_id')->filter()->toArray();
        $studentWorkMap = [];
        $studentPaidMap = [];
        if (!empty($studentPsIds)) {
            $swRows = DB::table('student_work_logs')
                ->join('tasks', 'student_work_logs.task_id', '=', 'tasks.id')
                ->whereIn('student_work_logs.project_student_id', $studentPsIds)
                ->where('student_work_logs.approval_status', 'approved')
                ->where('tasks.status', 'completed')
                ->select('student_work_logs.project_student_id', DB::raw('SUM(student_work_logs.hours_worked) as total_hours'))
                ->groupBy('student_work_logs.project_student_id')
                ->get();
            foreach ($swRows as $sw) {
                $studentWorkMap[$sw->project_student_id] = (float) $sw->total_hours;
            }

            $spRows = DB::table('student_payments')
                ->whereIn('project_student_id', $studentPsIds)
                ->select('project_student_id', DB::raw('SUM(amount) as total_paid'))
                ->groupBy('project_student_id')
                ->get();
            foreach ($spRows as $sp) {
                $studentPaidMap[$sp->project_student_id] = (float) $sp->total_paid;
            }
        }

        $defaultRate = $this->getApprovedHourlyRate();
        foreach ($students as $student) {
            $student->type = 'Student';
            $hours = $studentWorkMap[$student->project_student_id] ?? 0;
            $student->amount = $hours * $defaultRate;
            $paid = $studentPaidMap[$student->project_student_id] ?? 0;

            if ($student->amount == 0) {
                $student->status = 'No Work';
            } elseif ($paid >= $student->amount) {
                $student->status = 'Paid';
            } elseif ($paid > 0) {
                $student->status = 'Partially Paid';
            } else {
                $student->status = 'Pending';
            }
        }

        // Fetch faculty via pivot
        $faculties = DB::table('project_faculty')
            ->join('users', 'project_faculty.faculty_id', '=', 'users.id')
            ->where('project_faculty.project_id', $id)
            ->select('users.name as resource_name', 'project_faculty.id as project_faculty_id')
            ->get();

        $pfFacultyIds = $faculties->pluck('project_faculty_id')->filter()->toArray();
        $facultyPaidMap = [];
        if (!empty($pfFacultyIds)) {
            $fpRows = DB::table('faculty_payments')
                ->whereIn('project_faculty_id', $pfFacultyIds)
                ->select('project_faculty_id', DB::raw('SUM(amount) as total_paid'))
                ->groupBy('project_faculty_id')
                ->get();
            foreach ($fpRows as $fp) {
                $facultyPaidMap[$fp->project_faculty_id] = (float) $fp->total_paid;
            }
        }

        foreach ($faculties as $faculty) {
            $faculty->designation = 'Faculty Guide';
            $faculty->type = 'Faculty';
            $paid = $facultyPaidMap[$faculty->project_faculty_id] ?? 0;
            $faculty->amount = $paid;
            $faculty->status = $paid > 0 ? 'Paid' : 'Pending';
        }

        $projectFinance->assigned_resources = $students->merge($faculties);

        // Attach project-scoped Design Student Payroll summary & itemized payments
        $designSummary = Schema::hasTable('design_payments')
            ? $this->getDesignPayrollSummary((int) $id)
            : ['students' => [], 'eligible_designers' => []];

        $projectDesignPayments = (Schema::hasTable('design_payments') && Schema::hasColumn('design_payments', 'project_id'))
            ? DesignPayment::leftJoin('users as designers', 'design_payments.student_id', '=', 'designers.id')
                ->leftJoin('users as payers', 'design_payments.paid_by', '=', 'payers.id')
                ->where('design_payments.project_id', $id)
                ->select(
                    'design_payments.*',
                    'designers.name as student_name',
                    'designers.email as student_email',
                    'payers.name as paid_by_name'
                )
                ->orderBy('design_payments.payment_date', 'desc')
                ->orderBy('design_payments.id', 'desc')
                ->get()
                ->map(function ($dp) {
                    $pDate = $dp->payment_date instanceof \DateTimeInterface
                        ? $dp->payment_date->format('Y-m-d')
                        : (string) $dp->payment_date;
                    return [
                        'id'             => $dp->id,
                        'student_id'     => (int) $dp->student_id,
                        'student_name'   => $dp->student_name ?? "Designer #{$dp->student_id}",
                        'student_email'  => $dp->student_email,
                        'amount'         => (float) $dp->amount,
                        'payment_date'   => $pDate,
                        'notes'          => $dp->notes,
                        'paid_by_name'   => $dp->paid_by_name ?? 'Finance Admin',
                        'breakdown_json' => $dp->breakdown_json,
                    ];
                })
                ->values()
            : collect([]);

        $projectFinance->design_payments = $projectDesignPayments;
        $projectFinance->project_design_students = $designSummary['students'] ?? [];
        $projectFinance->eligible_designers = $designSummary['eligible_designers'] ?? [];

        return $projectFinance;
    }

    public function checkSslExpiries()
    {
        // Find SSLs expiring in the next 30 days
        $upcomingExpiries = HostingCharge::where('charge_type', 'ssl')
            ->whereNotNull('expiry_date')
            ->whereBetween('expiry_date', [Carbon::now(), Carbon::now()->addDays(30)])
            ->get();

        // Here we could dispatch notifications or events
        return $upcomingExpiries;
    }

    public function calculateProjectProgress($projectId)
    {
        $totalTasks = Task::where('project_id', $projectId)->count();
        if ($totalTasks === 0) return 0;

        $completedTasks = Task::where('project_id', $projectId)->where('status', 'completed')->count();
        return round(($completedTasks / $totalTasks) * 100, 2);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // DESIGN PAYROLL, GLOBAL DESIGN BUDGET POOL & DELIVERABLE RATE CARD
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Ensure all 5 canonical design deliverable rate rows exist.
     */
    public function ensureDesignRatesExist(): void
    {
        $existingKeys = DesignRate::pluck('work_type')->toArray();
        $now = now();

        foreach (self::DESIGN_WORK_TYPES as $workType => $label) {
            if (!in_array($workType, $existingKeys, true)) {
                DesignRate::create([
                    'work_type'  => $workType,
                    'label'      => $label,
                    'unit_rate'  => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    /**
     * Global Design Budget pool totals and chronological top-up history.
     */
    public function getDesignBudgetSummary(): array
    {
        $totalAllocated = round((float) DesignBudgetAllocation::sum('amount_added'), 2);
        $hasProjectIdCol = Schema::hasTable('design_payments') && Schema::hasColumn('design_payments', 'project_id');
        $hasTicketIdCol = Schema::hasTable('design_payments') && Schema::hasColumn('design_payments', 'design_ticket_id');

        // Global pool funds only unassigned studio payouts; project and external-ticket payouts draw from their own pools.
        $studioPaidQuery = DesignPayment::query();
        if ($hasProjectIdCol) {
            $studioPaidQuery->whereNull('project_id');
        }
        if ($hasTicketIdCol) {
            $studioPaidQuery->whereNull('design_ticket_id');
        }
        $totalPaid = round((float) $studioPaidQuery->sum('amount'), 2);

        $projectFundedPaid = $hasProjectIdCol
            ? round((float) DesignPayment::whereNotNull('project_id')->sum('amount'), 2)
            : 0.0;
        $externalTicketFundedPaid = $hasTicketIdCol
            ? round((float) DesignPayment::whereNotNull('design_ticket_id')->sum('amount'), 2)
            : 0.0;
        $remainingBudget = round($totalAllocated - $totalPaid, 2);

        $history = DesignBudgetAllocation::leftJoin('users', 'design_budget_allocations.created_by', '=', 'users.id')
            ->select('design_budget_allocations.*', 'users.name as created_by_name')
            ->orderBy('design_budget_allocations.id', 'desc')
            ->get()
            ->map(function ($row) {
                return [
                    'id'              => $row->id,
                    'amount_added'    => (float) $row->amount_added,
                    'previous_total'  => (float) $row->previous_total,
                    'new_total'       => (float) $row->new_total,
                    'note'            => $row->note,
                    'created_by'      => $row->created_by,
                    'created_by_name' => $row->created_by_name ?? 'Finance Admin',
                    'created_at'      => $row->created_at,
                ];
            })
            ->values();

        return [
            'total_allocated'             => $totalAllocated,
            'total_paid'                  => $totalPaid,
            'project_funded_paid'         => $projectFundedPaid,
            'external_ticket_funded_paid' => $externalTicketFundedPaid,
            'remaining_budget'            => $remainingBudget,
            'history'                     => $history,
        ];
    }

    /**
     * Aggregate billed amounts, collected client payments, and consumed design payroll
     * per standalone External Design ticket.
     */
    public function getExternalDesignFundingPools(array $extraTicketIds = []): array
    {
        if (!Schema::hasTable('design_tickets')) {
            return [];
        }

        $groupedInvoices = [];
        if (Schema::hasTable('invoices') && Schema::hasColumn('invoices', 'design_ticket_id')) {
            $invoices = Invoice::with(['items', 'clientPayments'])
                ->where(function ($q) {
                    $q->where('billing_type', 'external_design')
                        ->orWhere(function ($q2) {
                            $q2->whereNull('project_finance_id')->whereNotNull('design_ticket_id');
                        });
                })
                ->whereNotNull('design_ticket_id')
                ->orderByDesc('id')
                ->get();

            foreach ($invoices as $inv) {
                $tid = (int) $inv->design_ticket_id;
                if (!isset($groupedInvoices[$tid])) {
                    $groupedInvoices[$tid] = [
                        'total_billed_ex_gst' => 0.0,
                        'total_invoiced'      => 0.0,
                        'total_collected'     => 0.0,
                        'invoice_count'       => 0,
                        'invoice_numbers'     => [],
                        'client_names'        => [],
                    ];
                }

                $itemSubtotal = $inv->items->isNotEmpty()
                    ? (float) $inv->items->sum('amount')
                    : (float) ($inv->amount_before_gst ?? 0);

                $groupedInvoices[$tid]['total_billed_ex_gst'] += $itemSubtotal;
                $groupedInvoices[$tid]['total_invoiced']      += (float) ($inv->grand_total ?? 0);
                $groupedInvoices[$tid]['total_collected']     += (float) ($inv->total_paid ?? 0);
                $groupedInvoices[$tid]['invoice_count']++;

                if (!empty($inv->invoice_number)) {
                    $groupedInvoices[$tid]['invoice_numbers'][] = $inv->invoice_number;
                }
                $client = trim((string) ($inv->external_client_name ?? ''));
                if ($client !== '' && !in_array($client, $groupedInvoices[$tid]['client_names'], true)) {
                    $groupedInvoices[$tid]['client_names'][] = $client;
                }
            }
        }

        $hasDpTicketCol = Schema::hasTable('design_payments') && Schema::hasColumn('design_payments', 'design_ticket_id');
        $consumedByTicket = [];
        if ($hasDpTicketCol) {
            $paidRows = DesignPayment::whereNotNull('design_ticket_id')
                ->select('design_ticket_id', DB::raw('SUM(amount) as total_consumed'))
                ->groupBy('design_ticket_id')
                ->get();
            foreach ($paidRows as $pr) {
                $consumedByTicket[(int) $pr->design_ticket_id] = round((float) $pr->total_consumed, 2);
            }
        }

        $ticketIds = array_values(array_unique(array_filter(array_merge(
            array_keys($groupedInvoices),
            array_keys($consumedByTicket),
            array_map('intval', $extraTicketIds)
        ))));

        if (empty($ticketIds)) {
            return [];
        }

        $externalTicketIds = $this->getExternalDesignTicketIds();
        $ticketIds = array_values(array_intersect(
            $ticketIds,
            array_values(array_unique(array_merge(array_keys($externalTicketIds), array_map('intval', $extraTicketIds))))
        ));
        if (empty($ticketIds)) {
            return [];
        }

        $ticketRows = DB::table('design_tickets')
            ->whereIn('id', $ticketIds)
            ->whereNull('project_id')
            ->select('id', 'ticket_number', 'title', 'work_type', 'status', 'type_specific_fields')
            ->orderByDesc('id')
            ->get();

        $pools = [];
        foreach ($ticketRows as $row) {
            $tid = (int) $row->id;
            $fields = json_decode($row->type_specific_fields ?? '{}', true);
            if (!is_array($fields)) {
                $fields = [];
            }

            $invData = $groupedInvoices[$tid] ?? [
                'total_billed_ex_gst' => 0.0,
                'total_invoiced'      => 0.0,
                'total_collected'     => 0.0,
                'invoice_count'       => 0,
                'invoice_numbers'     => [],
                'client_names'        => [],
            ];

            $totalBilledExGst = round($invData['total_billed_ex_gst'], 2);
            $totalInvoiced    = round($invData['total_invoiced'], 2);
            $totalCollected   = round($invData['total_collected'], 2);
            $consumed         = round($consumedByTicket[$tid] ?? 0.0, 2);
            $remaining        = round($totalCollected - $consumed, 2);

            $pools[] = [
                'design_ticket_id'       => $tid,
                'ticket_number'          => $row->ticket_number,
                'title'                  => $row->title,
                'work_type'              => $row->work_type,
                'work_type_label'        => self::DESIGN_WORK_TYPES[$row->work_type] ?? $row->work_type,
                'status'                 => $row->status,
                'external_project_name'  => $fields['external_project_name'] ?? null,
                'client_name'            => !empty($invData['client_names']) ? implode(', ', $invData['client_names']) : null,
                'invoice_count'          => $invData['invoice_count'],
                'invoice_numbers'        => $invData['invoice_numbers'],
                'total_billed_ex_gst'    => $totalBilledExGst,
                'total_invoiced'         => $totalInvoiced,
                'total_collected'        => $totalCollected,
                'pending_collection'     => max(0.0, round($totalInvoiced - $totalCollected, 2)),
                'consumed_payroll'       => $consumed,
                'remaining_pool'         => $remaining,
                'is_partially_collected' => $totalCollected > 0 && $totalCollected < $totalInvoiced,
                'is_uncollected'         => $totalInvoiced > 0 && $totalCollected <= 0,
            ];
        }

        return $pools;
    }

    /**
     * Evaluate non-blocking soft warnings for payouts funded by an External Design ticket's collected receipts.
     */
    public function evaluateExternalDesignTicketCeiling(int $designTicketId, float $additionalAmount = 0.0): array
    {
        $ticketRow = Schema::hasTable('design_tickets')
            ? DB::table('design_tickets')->where('id', $designTicketId)->select('id', 'ticket_number', 'title')->first()
            : null;

        if (!$ticketRow) {
            return [
                'valid'                  => false,
                'approaching'            => false,
                'exceeded'               => false,
                'is_over_pool'           => false,
                'total_billed_ex_gst'    => 0.0,
                'total_invoiced'         => 0.0,
                'total_collected'        => 0.0,
                'consumed'               => 0.0,
                'new_total'              => 0.0,
                'remaining'              => 0.0,
                'overage'                => 0.0,
                'warning'                => 'Design ticket not found.',
            ];
        }

        $pool = null;
        foreach ($this->getExternalDesignFundingPools() as $p) {
            if ((int) $p['design_ticket_id'] === $designTicketId) {
                $pool = $p;
                break;
            }
        }

        $exGst     = (float) ($pool['total_billed_ex_gst'] ?? 0.0);
        $invoiced  = (float) ($pool['total_invoiced'] ?? 0.0);
        $collected = (float) ($pool['total_collected'] ?? 0.0);
        $consumed  = (float) ($pool['consumed_payroll'] ?? 0.0);
        $newTotal  = round($consumed + $additionalAmount, 2);
        $remaining = round($collected - $consumed, 2);
        $exceeded  = $newTotal > $collected;
        $overage   = $exceeded ? round($newTotal - $collected, 2) : 0.0;
        $approaching = !$exceeded && $collected > 0 && ($newTotal / $collected) >= 0.8;
        $isPartial   = (bool) ($pool['is_partially_collected'] ?? ($collected > 0 && $collected < $invoiced));

        $ticketRef = $ticketRow->ticket_number ?? "Ticket #{$designTicketId}";
        $warning = null;

        if ($exceeded) {
            if ($collected <= 0 && $invoiced > 0) {
                $warning = "Client has collected ₹0.00 of ₹" . number_format($invoiced, 2) . " invoiced for {$ticketRef}. This payout exceeds collected funds by ₹" . number_format($overage, 2) . ".";
            } elseif ($isPartial) {
                $warning = "Partial client collection (₹" . number_format($collected, 2) . " of ₹" . number_format($invoiced, 2) . " invoiced) for {$ticketRef}. Payout exceeds collected funds by ₹" . number_format($overage, 2) . ".";
            } else {
                $warning = "Design payroll payout exceeds collected funds (₹" . number_format($collected, 2) . ") for {$ticketRef} by ₹" . number_format($overage, 2) . ".";
            }
        } elseif ($approaching) {
            $pct = round(($newTotal / $collected) * 100);
            $warning = "Approaching collected funds limit for {$ticketRef} ({$pct}% used; ₹" . number_format(max(0, $collected - $newTotal), 2) . " remaining after payout).";
        } elseif ($isPartial) {
            $warning = "Partial client payment on {$ticketRef}: ₹" . number_format($collected, 2) . " collected of ₹" . number_format($invoiced, 2) . " invoiced.";
        }

        return [
            'valid'                  => true,
            'approaching'            => $approaching,
            'exceeded'               => $exceeded,
            'is_over_pool'           => $exceeded,
            'is_partially_collected' => $isPartial,
            'total_billed_ex_gst'    => round($exGst, 2),
            'total_invoiced'         => round($invoiced, 2),
            'total_collected'        => round($collected, 2),
            'consumed'               => round($consumed, 2),
            'new_total'              => $newTotal,
            'remaining'              => $remaining,
            'overage'                => $overage,
            'warning'                => $warning,
        ];
    }

    /**
     * Fetch active deliverable unit rates for all 5 work types and change history.
     */
    public function getDesignRatesWithHistory(): array
    {
        $this->ensureDesignRatesExist();

        $rateRows = DesignRate::all()->keyBy('work_type');
        $rates = [];
        foreach (self::DESIGN_WORK_TYPES as $workType => $label) {
            $row = $rateRows->get($workType);
            $rates[] = [
                'id'         => $row?->id,
                'work_type'  => $workType,
                'label'      => $row?->label ?? $label,
                'unit_rate'  => (float) ($row?->unit_rate ?? 0),
                'updated_at' => $row?->updated_at,
            ];
        }

        $history = DesignRateHistory::leftJoin('users', 'design_rate_histories.changed_by', '=', 'users.id')
            ->select('design_rate_histories.*', 'users.name as changed_by_name')
            ->orderBy('design_rate_histories.id', 'desc')
            ->get()
            ->map(function ($row) {
                return [
                    'id'              => $row->id,
                    'work_type'       => $row->work_type,
                    'label'           => self::DESIGN_WORK_TYPES[$row->work_type] ?? $row->work_type,
                    'old_rate'        => (float) $row->old_rate,
                    'new_rate'        => (float) $row->new_rate,
                    'changed_by'      => $row->changed_by,
                    'changed_by_name' => $row->changed_by_name ?? 'Finance Admin',
                    'created_at'      => $row->created_at,
                ];
            })
            ->values();

        return [
            'rates'   => $rates,
            'history' => $history,
        ];
    }

    /**
     * Update one or more deliverable unit rates and log changes to history.
     *
     * @param  array<string, numeric>  $ratesMap
     */
    public function updateDesignRates(array $ratesMap, ?int $userId): array
    {
        DB::transaction(function () use ($ratesMap, $userId) {
            $this->ensureDesignRatesExist();

            foreach ($ratesMap as $workType => $newRate) {
                if (!array_key_exists($workType, self::DESIGN_WORK_TYPES)) {
                    continue;
                }

                $rateRow = DesignRate::where('work_type', $workType)->lockForUpdate()->first();
                if (!$rateRow) {
                    continue;
                }

                $oldVal = round((float) $rateRow->unit_rate, 2);
                $newVal = round((float) $newRate, 2);

                if ($oldVal !== $newVal) {
                    $rateRow->unit_rate = $newVal;
                    $rateRow->save();

                    DesignRateHistory::create([
                        'work_type'  => $workType,
                        'old_rate'   => $oldVal,
                        'new_rate'   => $newVal,
                        'changed_by' => $userId,
                    ]);
                }
            }
        });

        return $this->getDesignRatesWithHistory();
    }

    /**
     * Build deliverable breakdown and expected amount for a single student.
     *
     * @param  array<string, int>    $verifiedCountsByType
     * @param  array<string, float>  $ratesByType
     */
    protected function buildDesignBreakdown(array $verifiedCountsByType, array $ratesByType): array
    {
        $items = [];
        $summaryParts = [];
        $expectedAmount = 0.0;
        $totalVerified = 0;

        foreach (self::DESIGN_WORK_TYPES as $workType => $label) {
            $count = (int) ($verifiedCountsByType[$workType] ?? 0);
            $unitRate = (float) ($ratesByType[$workType] ?? 0);
            $subtotal = round($count * $unitRate, 2);

            if ($count > 0) {
                $totalVerified += $count;
                $expectedAmount += $subtotal;
                $shortName = match ($workType) {
                    'poster'          => $count === 1 ? 'Poster' : 'Posters',
                    'social_creative' => $count === 1 ? 'Social' : 'Socials',
                    'video_motion'    => $count === 1 ? 'Video' : 'Videos',
                    'presentation'    => $count === 1 ? 'Deck' : 'Decks',
                    default           => $count === 1 ? 'Other' : 'Others',
                };
                $summaryParts[] = "{$count} {$shortName}";
            }

            $items[] = [
                'work_type' => $workType,
                'label'     => $label,
                'count'     => $count,
                'unit_rate' => $unitRate,
                'subtotal'  => $subtotal,
            ];
        }

        return [
            'items'                  => $items,
            'verified_counts'        => $verifiedCountsByType,
            'verified_tickets_count' => $totalVerified,
            'expected_amount'        => round($expectedAmount, 2),
            'breakdown_summary'      => !empty($summaryParts) ? implode(', ', $summaryParts) : 'No verified deliverables',
        ];
    }

    /**
     * Design payroll ledger: expected earnings from Design Head verified tickets,
     * payouts made, remaining payable, budget summary, and active rates.
     */
    public function getDesignPayrollSummary(?int $projectId = null, ?string $scope = null, ?int $designTicketId = null): array
    {
        $this->ensureDesignRatesExist();
        $ratesByType = DesignRate::pluck('unit_rate', 'work_type')
            ->map(fn ($v) => (float) $v)
            ->toArray();

        $verifiedCountsMap = [];
        $pendingCountsMap = [];
        $verifiedSourcesByStudent = [];
        $activeSourcesByStudent = [];
        $assignedExternalTicketIds = [];

        $externalDesignTicketIds = $this->getExternalDesignTicketIds();

        if (Schema::hasTable('design_tickets')) {
            $ticketQuery = DB::table('design_tickets')
                ->leftJoin('projects', 'design_tickets.project_id', '=', 'projects.id')
                ->whereNotNull('design_tickets.assigned_to')
                ->where('design_tickets.status', '!=', 'Cancelled');
            if ($designTicketId !== null) {
                $ticketQuery->where('design_tickets.id', $designTicketId);
            } elseif ($scope === 'external_design') {
                $ticketQuery->whereNull('design_tickets.project_id');
            } elseif ($projectId !== null) {
                $ticketQuery->where('design_tickets.project_id', $projectId);
            }
            $assignedTicketRows = $ticketQuery
                ->select(
                    'design_tickets.id',
                    'design_tickets.assigned_to',
                    'design_tickets.project_id',
                    'design_tickets.ticket_number',
                    'design_tickets.title',
                    'design_tickets.work_type',
                    'design_tickets.status',
                    'design_tickets.type_specific_fields',
                    'projects.title as project_title'
                )
                ->orderByDesc('design_tickets.id')
                ->get();

            foreach ($assignedTicketRows as $row) {
                $uid = (int) $row->assigned_to;
                $isVerified = in_array($row->status, self::DESIGN_VERIFIED_STATUSES, true);
                $isExternalStandalone = empty($row->project_id)
                    && isset($externalDesignTicketIds[(int) $row->id]);

                if ($scope === 'external_design' && !$isExternalStandalone) {
                    continue;
                }

                if ($isVerified) {
                    $verifiedCountsMap[$uid][$row->work_type] = ($verifiedCountsMap[$uid][$row->work_type] ?? 0) + 1;
                } else {
                    $pendingCountsMap[$uid] = ($pendingCountsMap[$uid] ?? 0) + 1;
                }

                if (!empty($row->project_id)) {
                    $pid = (int) $row->project_id;
                    $sourceKey = "project:{$pid}";
                    $sourceEntry = [
                        'kind'           => 'project',
                        'id'             => $pid,
                        'value'          => $sourceKey,
                        'project_title'  => $row->project_title ?? "Project #{$pid}",
                        'ticket_numbers' => [$row->ticket_number],
                    ];
                } elseif ($isExternalStandalone) {
                    $tid = (int) $row->id;
                    $assignedExternalTicketIds[$tid] = $tid;
                    $sourceKey = "ticket:{$tid}";
                    $sourceEntry = [
                        'kind'           => 'ticket',
                        'id'             => $tid,
                        'value'          => $sourceKey,
                        'ticket_number'  => $row->ticket_number,
                        'title'          => $row->title,
                        'ticket_numbers' => [$row->ticket_number],
                    ];
                } else {
                    $sourceKey = 'studio';
                    $sourceEntry = [
                        'kind'           => 'studio',
                        'id'             => null,
                        'value'          => '',
                        'ticket_numbers' => [$row->ticket_number],
                    ];
                }

                if (!isset($activeSourcesByStudent[$uid][$sourceKey])) {
                    $activeSourcesByStudent[$uid][$sourceKey] = $sourceEntry;
                } elseif (!empty($row->ticket_number) && !in_array($row->ticket_number, $activeSourcesByStudent[$uid][$sourceKey]['ticket_numbers'], true)) {
                    $activeSourcesByStudent[$uid][$sourceKey]['ticket_numbers'][] = $row->ticket_number;
                }

                if ($isVerified) {
                    if (!isset($verifiedSourcesByStudent[$uid][$sourceKey])) {
                        $verifiedSourcesByStudent[$uid][$sourceKey] = $sourceEntry;
                    } elseif (!empty($row->ticket_number) && !in_array($row->ticket_number, $verifiedSourcesByStudent[$uid][$sourceKey]['ticket_numbers'], true)) {
                        $verifiedSourcesByStudent[$uid][$sourceKey]['ticket_numbers'][] = $row->ticket_number;
                    }
                }
            }
        }

        $hasProjectIdCol = Schema::hasColumn('design_payments', 'project_id');
        $hasTicketIdCol = Schema::hasColumn('design_payments', 'design_ticket_id') && Schema::hasTable('design_tickets');

        $paymentQuery = DesignPayment::leftJoin('users as payers', 'design_payments.paid_by', '=', 'payers.id');
        if ($hasProjectIdCol) {
            $paymentQuery->leftJoin('projects', 'design_payments.project_id', '=', 'projects.id');
        }
        if ($hasTicketIdCol) {
            $paymentQuery->leftJoin('design_tickets as dt', 'design_payments.design_ticket_id', '=', 'dt.id');
        }
        if ($designTicketId !== null) {
            if ($hasTicketIdCol) {
                $paymentQuery->where('design_payments.design_ticket_id', $designTicketId);
            } else {
                $paymentQuery->whereRaw('1 = 0');
            }
        } elseif ($scope === 'external_design') {
            if ($hasTicketIdCol && !empty($externalDesignTicketIds)) {
                $paymentQuery->whereIn('design_payments.design_ticket_id', array_keys($externalDesignTicketIds));
            } else {
                $paymentQuery->whereRaw('1 = 0');
            }
        } elseif ($projectId !== null) {
            if ($hasProjectIdCol && $hasTicketIdCol) {
                $paymentQuery->where(function ($query) use ($projectId) {
                    $query->where('design_payments.project_id', $projectId)
                        ->orWhere('dt.project_id', $projectId);
                });
            } elseif ($hasProjectIdCol) {
                $paymentQuery->where('design_payments.project_id', $projectId);
            } else {
                $paymentQuery->whereRaw('1 = 0');
            }
        }
        $paymentQuery->select(array_values(array_filter([
            'design_payments.*',
            'payers.name as paid_by_name',
            $hasProjectIdCol ? 'projects.title as project_title' : null,
            $hasTicketIdCol ? 'dt.ticket_number as design_ticket_number' : null,
            $hasTicketIdCol ? 'dt.title as design_ticket_title' : null,
        ])));

        $paymentRows = $paymentQuery
            ->orderBy('design_payments.payment_date', 'desc')
            ->orderBy('design_payments.id', 'desc')
            ->get();

        $paymentsByStudent = [];
        $paidTotalsByStudent = [];
        $lastPaymentDateByStudent = [];

        foreach ($paymentRows as $p) {
            $sid = (int) $p->student_id;
            $amt = (float) $p->amount;
            $paidTotalsByStudent[$sid] = round(($paidTotalsByStudent[$sid] ?? 0.0) + $amt, 2);

            $pDate = $p->payment_date instanceof \DateTimeInterface
                ? $p->payment_date->format('Y-m-d')
                : (string) $p->payment_date;

            if (!isset($lastPaymentDateByStudent[$sid])) {
                $lastPaymentDateByStudent[$sid] = $pDate;
            }

            $paymentsByStudent[$sid][] = [
                'id'                   => $p->id,
                'project_id'           => $p->project_id ?? null,
                'project_title'        => $p->project_title ?? null,
                'design_ticket_id'     => $p->design_ticket_id ?? null,
                'design_ticket_number' => $p->design_ticket_number ?? null,
                'design_ticket_title'  => $p->design_ticket_title ?? null,
                'amount'               => $amt,
                'payment_date'         => $pDate,
                'notes'                => $p->notes,
                'paid_by_name'         => $p->paid_by_name ?? 'Finance Admin',
                'breakdown'            => $p->breakdown_json,
                'created_at'           => $p->created_at,
            ];
        }

        // Include students who have verified tickets OR existing design_payments records
        $studentIds = array_values(array_unique(array_merge(
            array_keys($verifiedCountsMap),
            array_keys($paidTotalsByStudent)
        )));

        $usersMap = [];
        if (!empty($studentIds)) {
            $users = DB::table('users')
                ->leftJoin('student_profiles', 'users.id', '=', 'student_profiles.student_id')
                ->whereIn('users.id', $studentIds)
                ->select('users.id', 'users.name', 'users.email', 'users.role', 'student_profiles.designation')
                ->get();
            foreach ($users as $u) {
                $usersMap[(int) $u->id] = $u;
            }
        }

        $students = [];
        foreach ($studentIds as $sid) {
            $user = $usersMap[$sid] ?? null;
            $breakdown = $this->buildDesignBreakdown($verifiedCountsMap[$sid] ?? [], $ratesByType);
            $expectedAmount = $breakdown['expected_amount'];
            $amountPaid = $paidTotalsByStudent[$sid] ?? 0.0;
            $remainingPayable = max(0.0, round($expectedAmount - $amountPaid, 2));

            if ($amountPaid <= 0) {
                $status = 'Pending';
            } elseif ($remainingPayable <= 0) {
                $status = 'Paid';
            } else {
                $status = 'Partially Paid';
            }

            $resolvedSourcesMap = $verifiedSourcesByStudent[$sid] ?? [];
            foreach ($activeSourcesByStudent[$sid] ?? [] as $k => $entry) {
                if (!isset($resolvedSourcesMap[$k])) {
                    $resolvedSourcesMap[$k] = $entry;
                } else {
                    $resolvedSourcesMap[$k]['ticket_numbers'] = array_values(array_unique(array_merge(
                        $resolvedSourcesMap[$k]['ticket_numbers'] ?? [],
                        $entry['ticket_numbers'] ?? []
                    )));
                }
            }
            $resolvedSources = array_values($resolvedSourcesMap);

            $students[] = [
                'student_id'             => $sid,
                'user_id'                => $sid,
                'student_name'           => $user->name ?? "Designer #{$sid}",
                'email'                  => $user->email ?? null,
                'role'                   => $user->role ?? 'student',
                'designation'            => $user && $user->designation ? ucfirst($user->designation) : 'Design Team',
                'verified_tickets_count' => $breakdown['verified_tickets_count'],
                'pending_tickets_count'  => $pendingCountsMap[$sid] ?? 0,
                'verified_counts'        => $breakdown['verified_counts'],
                'breakdown'              => $breakdown['items'],
                'breakdown_summary'      => $breakdown['breakdown_summary'],
                'expected_amount'        => $expectedAmount,
                'amount_paid'            => $amountPaid,
                'remaining_payable'      => $remainingPayable,
                'status'                 => $status,
                'last_payment_date'      => $lastPaymentDateByStudent[$sid] ?? null,
                'payments'               => $paymentsByStudent[$sid] ?? [],
                'budget_sources'         => $resolvedSources,
            ];
        }

        usort($students, fn ($a, $b) => strcmp($a['student_name'], $b['student_name']));

        // Also expose active Design Team members so Finance can record bonus/advance payouts if needed
        $eligibleDesigners = [];
        if (Schema::hasTable('design_user_profiles')) {
            $eligibleDesigners = DB::table('design_user_profiles')
                ->join('users', 'design_user_profiles.user_id', '=', 'users.id')
                ->leftJoin('student_profiles', 'users.id', '=', 'student_profiles.student_id')
                ->select('users.id as student_id', 'users.name', 'users.email', 'users.role', 'student_profiles.designation', 'design_user_profiles.is_active')
                ->orderBy('users.name')
                ->get()
                ->map(function ($u) use ($verifiedSourcesByStudent, $activeSourcesByStudent) {
                    $uid = (int) $u->student_id;
                    $resolvedMap = $verifiedSourcesByStudent[$uid] ?? [];
                    foreach ($activeSourcesByStudent[$uid] ?? [] as $k => $entry) {
                        if (!isset($resolvedMap[$k])) {
                            $resolvedMap[$k] = $entry;
                        } else {
                            $resolvedMap[$k]['ticket_numbers'] = array_values(array_unique(array_merge(
                                $resolvedMap[$k]['ticket_numbers'] ?? [],
                                $entry['ticket_numbers'] ?? []
                            )));
                        }
                    }
                    $resolved = array_values($resolvedMap);

                    return [
                        'student_id'     => $uid,
                        'name'           => $u->name,
                        'email'          => $u->email,
                        'role'           => $u->role,
                        'designation'    => $u->designation ? ucfirst($u->designation) : 'Design Team',
                        'is_active'      => (bool) $u->is_active,
                        'budget_sources' => $resolved,
                    ];
                })
                ->values();
        }

        $ratesBundle = $this->getDesignRatesWithHistory();

        return [
            'students'              => $students,
            'budget'                => $this->getDesignBudgetSummary(),
            'rates'                 => $ratesBundle['rates'],
            'eligible_designers'    => $eligibleDesigners,
            'external_design_pools' => $this->getExternalDesignFundingPools(array_values($assignedExternalTicketIds)),
        ];
    }

    /**
     * Record a Design Payroll payout with a snapshot of verified deliverable counts and rates.
     */
    public function recordDesignPayment(int $studentId, float $amount, string $paymentDate, ?string $notes, ?int $paidBy, ?int $projectId = null, ?int $designTicketId = null): array
    {
        $this->ensureDesignRatesExist();
        $ratesByType = DesignRate::pluck('unit_rate', 'work_type')
            ->map(fn ($v) => (float) $v)
            ->toArray();

        $verifiedCounts = [];
        if (Schema::hasTable('design_tickets')) {
            $rowsQuery = DB::table('design_tickets')
                ->where('assigned_to', $studentId)
                ->whereIn('status', self::DESIGN_VERIFIED_STATUSES);
            if ($projectId !== null) {
                $rowsQuery->where('project_id', $projectId);
            } elseif ($designTicketId !== null) {
                $rowsQuery->where('id', $designTicketId);
            }
            $rows = $rowsQuery
                ->select('work_type', DB::raw('COUNT(*) as ticket_count'))
                ->groupBy('work_type')
                ->get();

            foreach ($rows as $row) {
                $verifiedCounts[$row->work_type] = (int) $row->ticket_count;
            }
        }

        $breakdown = $this->buildDesignBreakdown($verifiedCounts, $ratesByType);
        $hasProjectIdCol = Schema::hasColumn('design_payments', 'project_id');
        $hasTicketIdCol = Schema::hasColumn('design_payments', 'design_ticket_id');

        $prevQuery = DesignPayment::where('student_id', $studentId);
        if ($hasProjectIdCol && $projectId !== null) {
            $prevQuery->where('project_id', $projectId);
        } elseif ($hasTicketIdCol && $designTicketId !== null) {
            $prevQuery->where('design_ticket_id', $designTicketId);
        }
        $previousPaid = round((float) $prevQuery->sum('amount'), 2);

        $snapshot = [
            'project_id'             => $projectId,
            'design_ticket_id'       => $designTicketId,
            'verified_tickets_count' => $breakdown['verified_tickets_count'],
            'expected_amount'        => $breakdown['expected_amount'],
            'previous_paid'          => $previousPaid,
            'items'                  => array_values(array_filter($breakdown['items'], fn ($i) => $i['count'] > 0)),
        ];

        $designBudgetCheck = null;
        if ($projectId !== null) {
            $pf = ProjectFinance::where('project_id', $projectId)->first();
            if ($pf) {
                $designBudgetCheck = $this->evaluateProjectDesignPayrollCeiling((int) $pf->id, $amount);
            }
        }

        $designTicketCheck = $designTicketId !== null
            ? $this->evaluateExternalDesignTicketCeiling($designTicketId, $amount)
            : null;

        $payload = [
            'student_id'     => $studentId,
            'amount'         => round($amount, 2),
            'breakdown_json' => $snapshot,
            'payment_date'   => $paymentDate,
            'notes'          => $notes ?: null,
            'paid_by'        => $paidBy,
        ];
        if ($hasProjectIdCol) {
            $payload['project_id'] = $projectId;
        }
        if ($hasTicketIdCol) {
            $payload['design_ticket_id'] = $designTicketId;
        }

        $payment = DesignPayment::create($payload);

        return [
            'payment'             => $payment,
            'budget'              => $this->getDesignBudgetSummary(),
            'design_budget_check' => $designBudgetCheck,
            'design_ticket_check' => $designTicketCheck,
        ];
    }
}
