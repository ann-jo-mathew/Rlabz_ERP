<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('design_rates', function (Blueprint $table) {
            $table->id();
            $table->string('work_type')->unique();
            $table->string('label');
            $table->decimal('unit_rate', 12, 2)->default(0);
            $table->timestamps();
        });

        $now = now();
        $defaults = [
            ['work_type' => 'poster',          'label' => 'Poster / Static Graphic',      'unit_rate' => 0, 'created_at' => $now, 'updated_at' => $now],
            ['work_type' => 'social_creative', 'label' => 'Social Media Creative',        'unit_rate' => 0, 'created_at' => $now, 'updated_at' => $now],
            ['work_type' => 'video_motion',    'label' => 'Video / Reel / Motion Graphic','unit_rate' => 0, 'created_at' => $now, 'updated_at' => $now],
            ['work_type' => 'presentation',    'label' => 'Presentation / Document',      'unit_rate' => 0, 'created_at' => $now, 'updated_at' => $now],
            ['work_type' => 'other',           'label' => 'Other Work',                   'unit_rate' => 0, 'created_at' => $now, 'updated_at' => $now],
        ];

        DB::table('design_rates')->insert($defaults);
    }

    public function down(): void
    {
        Schema::dropIfExists('design_rates');
    }
};
