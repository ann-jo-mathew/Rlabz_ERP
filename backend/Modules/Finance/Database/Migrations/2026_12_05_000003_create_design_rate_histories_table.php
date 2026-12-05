<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('design_rate_histories', function (Blueprint $table) {
            $table->id();
            $table->string('work_type');
            $table->decimal('old_rate', 12, 2);
            $table->decimal('new_rate', 12, 2);
            $table->unsignedBigInteger('changed_by')->nullable();
            $table->timestamps();

            $table->foreign('changed_by')->references('id')->on('users')->onDelete('set null');
            $table->index('work_type', 'idx_dsnratehist_work_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('design_rate_histories');
    }
};
