<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('institutions', function (Blueprint $table): void {
            $table->string('management_mode', 20)->default('arkas')->after('education_level');
            $table->string('institution_category', 80)->nullable()->after('management_mode');
            $table->string('leader_title', 80)->default('Kepala Sekolah')->after('institution_category');
        });
    }

    public function down(): void
    {
        Schema::table('institutions', function (Blueprint $table): void {
            $table->dropColumn(['management_mode', 'institution_category', 'leader_title']);
        });
    }
};
