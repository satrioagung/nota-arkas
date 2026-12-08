<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('institutions', function (Blueprint $table): void {
            $table->boolean('is_public_enabled')->default(false)->after('treasurer_nip');
            $table->string('public_slug')->nullable()->unique()->after('is_public_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('institutions', function (Blueprint $table): void {
            $table->dropUnique(['public_slug']);
            $table->dropColumn(['is_public_enabled', 'public_slug']);
        });
    }
};
