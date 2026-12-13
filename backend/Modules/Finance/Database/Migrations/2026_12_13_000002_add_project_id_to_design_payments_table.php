<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('design_payments') && !Schema::hasColumn('design_payments', 'project_id')) {
            Schema::table('design_payments', function (Blueprint $table) {
                $table->unsignedBigInteger('project_id')->nullable()->after('student_id');
                $table->foreign('project_id')->references('id')->on('projects')->onDelete('set null');
                $table->index('project_id', 'idx_dsnpay_project_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('design_payments') && Schema::hasColumn('design_payments', 'project_id')) {
            Schema::table('design_payments', function (Blueprint $table) {
                $table->dropForeign(['project_id']);
                $table->dropIndex('idx_dsnpay_project_id');
                $table->dropColumn('project_id');
            });
        }
    }
};
