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
use Modules\Dashboard\Models\Notification;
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
        $marketingExpenses = \Modules\Finance\Models\MarketingExpense::sum('amount');

        $totalOtherExpenses = $hostingCharges + $sslRenewals + $maintenanceCharges + $marketingExpenses;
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
            'totalMarketing' => round($marketingExpenses, 2),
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
        return Invoice::with(['projectFinance.project', 'clientPayments', 'items'])->get();
    }

    public function getAllTransactions($sort = null, $projectId = null)
    {
        $clientPayments = \Modules\Finance\Models\ClientPayment::with('invoice.projectFinance.project')->get();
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

        $marketingExpenses = \Modules\Finance\Models\MarketingExpense::join('project_finances', 'marketing_expenses.project_finance_id', '=', 'project_finances.id')
            ->join('projects', 'project_finances.project_id', '=', 'projects.id')
            ->select('marketing_expenses.*', 'projects.title as project_name', 'projects.id as project_id')
            ->get();

        $designPayments = Schema::hasTable('design_payments')
            ? DesignPayment::leftJoin('users', 'design_payments.student_id', '=', 'users.id')
                ->select('design_payments.*', 'users.name as student_name')
                ->get()
            : collect();

        $transactions = [];
        
        foreach ($clientPayments as $cp) {
            $transactions[] = [
                'id' => 'CP-'.$cp->id,
                'date' => $cp->payment_date,
                'projectId' => $cp->invoice->projectFinance->project->id ?? null,
                'projectName' => $cp->invoice->projectFinance->project->title ?? 'Unknown',
                'type' => 'Client Payment',
                'desc' => 'Payment against ' . ($cp->invoice->invoice_number ?? 'Invoice'),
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

        foreach ($marketingExpenses as $me) {
            $desc = $me->title . ($me->vendor ? ' (' . $me->vendor . ')' : '');
            $txnDate = $me->expense_date;
            if ($txnDate instanceof \DateTimeInterface) {
                $txnDate = $txnDate->format('Y-m-d');
            } elseif (!$txnDate && $me->created_at) {
                $txnDate = $me->created_at instanceof \DateTimeInterface ? $me->created_at->format('Y-m-d') : (string)$me->created_at;
            }

            $transactions[] = [
                'id' => 'ME-'.$me->id,
                'date' => $txnDate ?: date('Y-m-d'),
                'projectId' => $me->project_id,
                'projectName' => $me->project_name,
                'type' => 'Marketing Expense',
                'desc' => $desc,
                'amount' => (float) $me->amount,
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

            $transactions[] = [
                'id' => 'DP-' . $dp->id,
                'date' => $txnDate ?: date('Y-m-d'),
                'projectId' => null,
                'projectName' => 'Design Studio',
                'type' => 'Design Payroll',
                'desc' => 'Design Payroll: ' . ($dp->student_name ?? 'Designer') . ($dp->notes ? ' (' . $dp->notes . ')' : ''),
                'amount' => (float) $dp->amount,
                'incomeExpense' => 'Expense',
                'status' => 'Completed'
            ];
        }

        // Optional project filtering
        if ($projectId && $projectId !== 'All') {
            $transactions = array_values(array_filter($transactions, function($t) use ($projectId) {
                return (string)($t['projectId'] ?? '') === (string)$projectId;
            }));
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
        $finances = ProjectFinance::with(['developmentAllocations', 'invoices.clientPayments', 'hostingCharges', 'maintenanceSupportCharges', 'marketingExpenses'])->get()->keyBy('project_id');
        
        $projects->each(function($project) use ($finances) {
            $pf = $finances->get($project->id);
            if ($pf) {
                $pf->append(['total_invoiced', 'total_collected', 'pending_amount', 'total_expenses', 'consumed_overhead', 'remaining_overhead']);
            }
            $project->project_finance = $pf;

            // Attach finance_lock so the frontend can render UI constraints inline
            $project->finance_lock = $this->buildFinanceLock($project);
        });
        
        return $projects;
    }


    public function getProjectFinanceDetails($id)
    {
        $projectFinance = ProjectFinance::with(['project', 'invoices.clientPayments', 'developmentAllocations', 'hostingCharges', 'maintenanceSupportCharges', 'marketingExpenses'])->where('project_id', $id)->first();
        if (!$projectFinance || ($projectFinance->project && in_array(strtolower($projectFinance->project->status ?? ''), ['proposed', 'rejected']))) {
            return null;
        }

        $projectFinance->append(['total_invoiced', 'total_collected', 'pending_amount', 'total_expenses', 'consumed_overhead', 'remaining_overhead']);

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
        $totalPaid = round((float) DesignPayment::sum('amount'), 2);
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
            'total_allocated'  => $totalAllocated,
            'total_paid'       => $totalPaid,
            'remaining_budget' => $remainingBudget,
            'history'          => $history,
        ];
    }

    /**
     * Add funds / top up the global Design Budget pool.
     */
    public function addDesignBudget(float $amountAdded, ?string $note, ?int $userId): array
    {
        DB::transaction(function () use ($amountAdded, $note, $userId) {
            $previousTotal = round((float) DesignBudgetAllocation::lockForUpdate()->sum('amount_added'), 2);
            $newTotal = round($previousTotal + $amountAdded, 2);

            DesignBudgetAllocation::create([
                'amount_added'   => round($amountAdded, 2),
                'previous_total' => $previousTotal,
                'new_total'      => $newTotal,
                'note'           => $note ?: null,
                'created_by'     => $userId,
            ]);
        });

        return $this->getDesignBudgetSummary();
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
    public function getDesignPayrollSummary(): array
    {
        $this->ensureDesignRatesExist();
        $ratesByType = DesignRate::pluck('unit_rate', 'work_type')
            ->map(fn ($v) => (float) $v)
            ->toArray();

        $verifiedCountsMap = [];
        $pendingCountsMap = [];

        if (Schema::hasTable('design_tickets')) {
            $verifiedRows = DB::table('design_tickets')
                ->whereNotNull('assigned_to')
                ->whereIn('status', self::DESIGN_VERIFIED_STATUSES)
                ->select('assigned_to', 'work_type', DB::raw('COUNT(*) as ticket_count'))
                ->groupBy('assigned_to', 'work_type')
                ->get();

            foreach ($verifiedRows as $row) {
                $uid = (int) $row->assigned_to;
                $verifiedCountsMap[$uid][$row->work_type] = (int) $row->ticket_count;
            }

            $pendingRows = DB::table('design_tickets')
                ->whereNotNull('assigned_to')
                ->whereNotIn('status', array_merge(self::DESIGN_VERIFIED_STATUSES, ['Cancelled']))
                ->select('assigned_to', DB::raw('COUNT(*) as pending_count'))
                ->groupBy('assigned_to')
                ->get();

            foreach ($pendingRows as $row) {
                $pendingCountsMap[(int) $row->assigned_to] = (int) $row->pending_count;
            }
        }

        $paymentRows = DesignPayment::leftJoin('users as payers', 'design_payments.paid_by', '=', 'payers.id')
            ->select('design_payments.*', 'payers.name as paid_by_name')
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
                'id'           => $p->id,
                'amount'       => $amt,
                'payment_date' => $pDate,
                'notes'        => $p->notes,
                'paid_by_name' => $p->paid_by_name ?? 'Finance Admin',
                'breakdown'    => $p->breakdown_json,
                'created_at'   => $p->created_at,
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
                ->map(fn ($u) => [
                    'student_id'  => (int) $u->student_id,
                    'name'        => $u->name,
                    'email'       => $u->email,
                    'role'        => $u->role,
                    'designation' => $u->designation ? ucfirst($u->designation) : 'Design Team',
                    'is_active'   => (bool) $u->is_active,
                ])
                ->values();
        }

        $ratesBundle = $this->getDesignRatesWithHistory();

        return [
            'students'           => $students,
            'budget'             => $this->getDesignBudgetSummary(),
            'rates'              => $ratesBundle['rates'],
            'eligible_designers' => $eligibleDesigners,
        ];
    }

    /**
     * Record a Design Payroll payout with a snapshot of verified deliverable counts and rates.
     */
    public function recordDesignPayment(int $studentId, float $amount, string $paymentDate, ?string $notes, ?int $paidBy): array
    {
        $this->ensureDesignRatesExist();
        $ratesByType = DesignRate::pluck('unit_rate', 'work_type')
            ->map(fn ($v) => (float) $v)
            ->toArray();

        $verifiedCounts = [];
        if (Schema::hasTable('design_tickets')) {
            $rows = DB::table('design_tickets')
                ->where('assigned_to', $studentId)
                ->whereIn('status', self::DESIGN_VERIFIED_STATUSES)
                ->select('work_type', DB::raw('COUNT(*) as ticket_count'))
                ->groupBy('work_type')
                ->get();

            foreach ($rows as $row) {
                $verifiedCounts[$row->work_type] = (int) $row->ticket_count;
            }
        }

        $breakdown = $this->buildDesignBreakdown($verifiedCounts, $ratesByType);
        $previousPaid = round((float) DesignPayment::where('student_id', $studentId)->sum('amount'), 2);

        $snapshot = [
            'verified_tickets_count' => $breakdown['verified_tickets_count'],
            'expected_amount'        => $breakdown['expected_amount'],
            'previous_paid'          => $previousPaid,
            'items'                  => array_values(array_filter($breakdown['items'], fn ($i) => $i['count'] > 0)),
        ];

        $payment = DesignPayment::create([
            'student_id'     => $studentId,
            'amount'         => round($amount, 2),
            'breakdown_json' => $snapshot,
            'payment_date'   => $paymentDate,
            'notes'          => $notes ?: null,
            'paid_by'        => $paidBy,
        ]);

        return [
            'payment' => $payment,
            'budget'  => $this->getDesignBudgetSummary(),
        ];
    }
}
