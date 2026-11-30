<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('modules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->onDelete('cascade');
            $table->decimal('weight_percentage', 5, 2)->nullable();
            $table->string('module_name', 150);
            $table->text('description')->nullable();
            $table->enum('status', ['not_started', 'assigned', 'in_progress', 'completed'])->default('not_started');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();

            $table->index(['project_id', 'status'], 'idx_modules_project_status');
        });
    }

    public function down()
    {
        Schema::dropIfExists('modules');
    }
};
