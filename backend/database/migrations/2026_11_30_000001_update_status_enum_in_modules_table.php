<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::statement("ALTER TABLE `modules` MODIFY COLUMN `status` ENUM('not_started', 'assigned', 'in_progress', 'completed') NOT NULL DEFAULT 'not_started'");
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        DB::statement("ALTER TABLE `modules` MODIFY COLUMN `status` ENUM('not_started', 'in_progress', 'completed') NOT NULL DEFAULT 'not_started'");
    }
};
