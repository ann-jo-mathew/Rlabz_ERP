<?php

namespace Modules\Finance\Services;

use Modules\Finance\Models\ProjectFinance;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\StudentPayment;
use Modules\Finance\Models\HostingCharge;
use Modules\Dashboard\Models\Notification;
use Modules\Project\Models\Project;
use Modules\Project\Models\Task;
use Carbon\Carbon;
use DB;

class FinanceService
{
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
        $marketingExpenses = \Modules\Finance\Models\MarketingExpense::sum('amount');

        $totalOtherExpenses = $hostingCharges + $sslRenewals + $maintenanceCharges + $marketingExpenses;
        $totalExpenses = $studentPayments + $facultyPayments + $totalOtherExpenses;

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
}
