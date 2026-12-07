<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('users') || !Schema::hasColumn('users', 'permissions')) {
            return;
        }

        $requiredStudentPerms = [
            'view-projects',
            'project.view_assigned',
            'project.task.update',
            'project.history.view',
            'project.team.view',
        ];

        $students = DB::table('users')
            ->where('role', 'student')
            ->select('id', 'permissions')
            ->get();

        foreach ($students as $student) {
            $current = json_decode($student->permissions ?: '[]', true);
            if (!is_array($current)) {
                $current = [];
            }

            $merged = array_values(array_unique(array_merge($current, $requiredStudentPerms)));
            if ($merged !== $current) {
                DB::table('users')
                    ->where('id', $student->id)
                    ->update([
                        'permissions' => json_encode($merged),
                        'updated_at' => now(),
                    ]);
            }
        }
    }

    public function down(): void
    {
        // Intentionally left additive so admin-managed user permissions are not stripped.
    }
};
