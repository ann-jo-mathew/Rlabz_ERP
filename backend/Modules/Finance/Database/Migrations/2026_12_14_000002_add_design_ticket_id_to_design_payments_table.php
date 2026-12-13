<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('design_payments') && !Schema::hasColumn('design_payments', 'design_ticket_id')) {
            Schema::table('design_payments', function (Blueprint $table) {
                $afterCol = Schema::hasColumn('design_payments', 'project_id') ? 'project_id' : 'student_id';
                $table->unsignedBigInteger('design_ticket_id')->nullable()->after($afterCol);
                $table->index('design_ticket_id', 'idx_dsnpay_design_ticket_id');

                if (Schema::hasTable('design_tickets')) {
                    $table->foreign('design_ticket_id', 'design_payments_design_ticket_id_foreign')
                        ->references('id')
                        ->on('design_tickets')
                        ->onDelete('set null');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('design_payments') && Schema::hasColumn('design_payments', 'design_ticket_id')) {
            Schema::table('design_payments', function (Blueprint $table) {
                if (Schema::hasTable('design_tickets')) {
                    try {
                        $table->dropForeign('design_payments_design_ticket_id_foreign');
                    } catch (\Throwable $e) {
                        // Ignore if foreign key was not present
                    }
                }
                $table->dropIndex('idx_dsnpay_design_ticket_id');
                $table->dropColumn('design_ticket_id');
            });
        }
    }
};
