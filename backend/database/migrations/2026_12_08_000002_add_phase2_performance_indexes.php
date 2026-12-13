<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 2 database performance indexes matching audited WHERE, JOIN,
     * and ORDER BY patterns across core, notification, design, academic,
     * and finance transaction tables.
     */
    private array $indexes = [
        ['table' => 'users', 'name' => 'idx_users_role_status', 'columns' => ['role', 'status']],
        ['table' => 'notifications', 'name' => 'idx_notif_user_read_created', 'columns' => ['user_id', 'is_read', 'created_at']],
        ['table' => 'design_notifications', 'name' => 'idx_dsn_notif_user_read_created', 'columns' => ['user_id', 'is_read', 'created_at']],
        ['table' => 'audit_logs', 'name' => 'idx_audit_created', 'columns' => ['created_at']],
        ['table' => 'design_audit_logs', 'name' => 'idx_dsn_audit_created', 'columns' => ['created_at']],
        ['table' => 'design_tickets', 'name' => 'idx_dsn_tkt_assigned_status', 'columns' => ['assigned_to', 'status']],
        ['table' => 'design_tickets', 'name' => 'idx_dsn_tkt_status_committed', 'columns' => ['status', 'committed_delivery_date']],
        ['table' => 'design_tickets', 'name' => 'idx_dsn_tkt_updated', 'columns' => ['updated_at']],
        ['table' => 'design_versions', 'name' => 'idx_dsn_ver_ticket_num', 'columns' => ['ticket_id', 'version_number']],
        ['table' => 'design_comments', 'name' => 'idx_dsn_cmt_ticket_created', 'columns' => ['ticket_id', 'created_at']],
        ['table' => 'student_reports', 'name' => 'idx_studrep_weekly_lookup', 'columns' => ['student_id', 'project_id', 'report_type', 'report_date']],
        ['table' => 'student_reports', 'name' => 'idx_studrep_approval_submitted', 'columns' => ['approval_status', 'submitted_at']],
        ['table' => 'student_work_logs', 'name' => 'idx_swl_approval_workdate', 'columns' => ['approval_status', 'work_date']],
        ['table' => 'student_work_logs', 'name' => 'idx_swl_projstud_approval', 'columns' => ['project_student_id', 'approval_status']],
        ['table' => 'tasks', 'name' => 'idx_tasks_assigned_status', 'columns' => ['assigned_to', 'status']],
        ['table' => 'tasks', 'name' => 'idx_tasks_module_status', 'columns' => ['module_id', 'status']],
        ['table' => 'invoices', 'name' => 'idx_invoices_pf_date', 'columns' => ['project_finance_id', 'invoice_date']],
        ['table' => 'client_payments', 'name' => 'idx_cpay_payment_date', 'columns' => ['payment_date']],
        ['table' => 'student_payments', 'name' => 'idx_spay_payment_date', 'columns' => ['payment_date']],
    ];

    private function hasIndex(string $table, string $indexName): bool
    {
        $dbName = DB::getDatabaseName();
        return DB::table('information_schema.STATISTICS')
            ->where('TABLE_SCHEMA', $dbName)
            ->where('TABLE_NAME', $table)
            ->where('INDEX_NAME', $indexName)
            ->exists();
    }

    public function up(): void
    {
        foreach ($this->indexes as $def) {
            $table = $def['table'];
            $name = $def['name'];
            $cols = $def['columns'];

            if (!Schema::hasTable($table) || $this->hasIndex($table, $name)) {
                continue;
            }

            foreach ($cols as $col) {
                if (!Schema::hasColumn($table, $col)) {
                    continue 2;
                }
            }

            Schema::table($table, function (Blueprint $blueprint) use ($cols, $name) {
                $blueprint->index($cols, $name);
            });
        }
    }

    public function down(): void
    {
        foreach (array_reverse($this->indexes) as $def) {
            $table = $def['table'];
            $name = $def['name'];

            if (!Schema::hasTable($table) || !$this->hasIndex($table, $name)) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($name) {
                $blueprint->dropIndex($name);
            });
        }
    }
};

