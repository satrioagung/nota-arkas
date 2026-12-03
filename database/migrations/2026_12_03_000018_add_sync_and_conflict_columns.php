<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_batches', function (Blueprint $table) {
            $table->unsignedInteger('updated_records')->default(0)->after('imported_records');
            $table->unsignedInteger('conflict_records')->default(0)->after('skipped_records');
            $table->unsignedInteger('missing_records')->default(0)->after('conflict_records');
            $table->json('sync_summary')->nullable()->after('missing_records');
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->string('sync_status', 30)->nullable()->after('status');
            $table->json('sync_conflict_data')->nullable()->after('sync_status');

            $table->index(['institution_id', 'sync_status']);
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex(['institution_id', 'sync_status']);
            $table->dropColumn(['sync_status', 'sync_conflict_data']);
        });

        Schema::table('import_batches', function (Blueprint $table) {
            $table->dropColumn(['updated_records', 'conflict_records', 'missing_records', 'sync_summary']);
        });
    }
};
