<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('design_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->decimal('amount', 12, 2);
            $table->json('breakdown_json')->nullable();
            $table->date('payment_date');
            $table->string('notes')->nullable();
            $table->unsignedBigInteger('paid_by')->nullable();
            $table->timestamps();

            $table->foreign('student_id')->references('id')->on('users')->onDelete('cascade');
            $table->foreign('paid_by')->references('id')->on('users')->onDelete('set null');
            $table->index('student_id', 'idx_dsnpay_student_id');
            $table->index('payment_date', 'idx_dsnpay_payment_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('design_payments');
    }
};
