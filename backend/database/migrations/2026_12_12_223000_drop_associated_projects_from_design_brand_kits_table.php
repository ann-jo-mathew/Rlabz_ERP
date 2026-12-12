<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('design_brand_kits') && Schema::hasColumn('design_brand_kits', 'associated_projects')) {
            Schema::table('design_brand_kits', function (Blueprint $table) {
                $table->dropColumn('associated_projects');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('design_brand_kits') && !Schema::hasColumn('design_brand_kits', 'associated_projects')) {
            Schema::table('design_brand_kits', function (Blueprint $table) {
                $table->json('associated_projects')->nullable()->after('institution_or_client');
            });
        }
    }
};
