<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add missing next_plan and challenges columns expected by
     * StudentController::saveReport, StudentController::getReports,
     * StudentReport::syncWeekly, and CoordinatorController reviewer views.
     */
    public function up(): void
    {
        Schema::table('student_reports', function (Blueprint $table) {
            if (!Schema::hasColumn('student_reports', 'next_plan')) {
                if (Schema::hasColumn('student_reports', 'tasks_completed')) {
                    $table->text('next_plan')->nullable()->after('tasks_completed');
                } else {
                    $table->text('next_plan')->nullable();
                }
            }

            if (!Schema::hasColumn('student_reports', 'challenges')) {
                if (Schema::hasColumn('student_reports', 'next_plan')) {
                    $table->text('challenges')->nullable()->after('next_plan');
                } else {
                    $table->text('challenges')->nullable();
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('student_reports', function (Blueprint $table) {
            if (Schema::hasColumn('student_reports', 'challenges')) {
                $table->dropColumn('challenges');
            }
            if (Schema::hasColumn('student_reports', 'next_plan')) {
                $table->dropColumn('next_plan');
            }
        });
    }
};
