<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            Schema::hasTable('project_finances')
            && Schema::hasColumn('project_finances', 'marketing_budget')
            && !Schema::hasColumn('project_finances', 'design_payroll_budget')
        ) {
            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                DB::statement('ALTER TABLE project_finances CHANGE marketing_budget design_payroll_budget DECIMAL(12,2) NULL DEFAULT 0.00');
            } else {
                Schema::table('project_finances', function (Blueprint $table) {
                    $table->renameColumn('marketing_budget', 'design_payroll_budget');
                });
            }
        }

        // Clear legacy marketing_expenses rows so stale campaign/poster expenses
        // are never conflated with Design Student Payroll spending.
        if (Schema::hasTable('marketing_expenses')) {
            Schema::disableForeignKeyConstraints();
            DB::table('marketing_expenses')->truncate();
            Schema::enableForeignKeyConstraints();
        }
    }

    public function down(): void
    {
        if (
            Schema::hasTable('project_finances')
            && Schema::hasColumn('project_finances', 'design_payroll_budget')
            && !Schema::hasColumn('project_finances', 'marketing_budget')
        ) {
            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                DB::statement('ALTER TABLE project_finances CHANGE design_payroll_budget marketing_budget DECIMAL(12,2) NULL DEFAULT 0.00');
            } else {
                Schema::table('project_finances', function (Blueprint $table) {
                    $table->renameColumn('design_payroll_budget', 'marketing_budget');
                });
            }
        }
    }
};
