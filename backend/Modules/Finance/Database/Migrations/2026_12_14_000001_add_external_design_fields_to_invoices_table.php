<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE invoices MODIFY project_finance_id BIGINT UNSIGNED NULL');
        } else {
            Schema::table('invoices', function (Blueprint $table) {
                $table->unsignedBigInteger('project_finance_id')->nullable()->change();
            });
        }

        Schema::table('invoices', function (Blueprint $table) {
            if (!Schema::hasColumn('invoices', 'billing_type')) {
                $table->string('billing_type', 30)->default('project')->after('project_finance_id');
                $table->index('billing_type', 'idx_invoices_billing_type');
            }

            if (!Schema::hasColumn('invoices', 'design_ticket_id')) {
                $table->unsignedBigInteger('design_ticket_id')->nullable()->after('billing_type');
                $table->index('design_ticket_id', 'idx_invoices_design_ticket_id');

                if (Schema::hasTable('design_tickets')) {
                    $table->foreign('design_ticket_id', 'invoices_design_ticket_id_foreign')
                        ->references('id')
                        ->on('design_tickets')
                        ->onDelete('set null');
                }
            }

            if (!Schema::hasColumn('invoices', 'external_client_name')) {
                $table->string('external_client_name')->nullable()->after('design_ticket_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            if (Schema::hasColumn('invoices', 'external_client_name')) {
                $table->dropColumn('external_client_name');
            }

            if (Schema::hasColumn('invoices', 'design_ticket_id')) {
                if (Schema::hasTable('design_tickets')) {
                    try {
                        $table->dropForeign('invoices_design_ticket_id_foreign');
                    } catch (\Throwable $e) {
                        // Ignore if foreign key was not present on this driver
                    }
                }
                $table->dropIndex('idx_invoices_design_ticket_id');
                $table->dropColumn('design_ticket_id');
            }

            if (Schema::hasColumn('invoices', 'billing_type')) {
                $table->dropIndex('idx_invoices_billing_type');
                $table->dropColumn('billing_type');
            }
        });

        $hasNullProjectFinance = DB::table('invoices')->whereNull('project_finance_id')->exists();
        if (!$hasNullProjectFinance) {
            if (DB::getDriverName() === 'mysql') {
                DB::statement('ALTER TABLE invoices MODIFY project_finance_id BIGINT UNSIGNED NOT NULL');
            } else {
                Schema::table('invoices', function (Blueprint $table) {
                    $table->unsignedBigInteger('project_finance_id')->nullable(false)->change();
                });
            }
        }
    }
};
