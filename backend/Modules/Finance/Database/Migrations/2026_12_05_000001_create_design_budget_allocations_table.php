<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('design_budget_allocations', function (Blueprint $table) {
            $table->id();
            $table->decimal('amount_added', 12, 2);
            $table->decimal('previous_total', 12, 2);
            $table->decimal('new_total', 12, 2);
            $table->string('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->foreign('created_by')->references('id')->on('users')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('design_budget_allocations');
    }
};
