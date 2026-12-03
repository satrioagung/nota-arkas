<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_templates', function (Blueprint $table) {
            $table->string('source_format', 20)->default('html')->after('document_type');
            $table->string('docx_path')->nullable()->after('field_schema');
            $table->json('scanned_variables')->nullable()->after('docx_path');
        });
    }

    public function down(): void
    {
        Schema::table('document_templates', function (Blueprint $table) {
            $table->dropColumn(['source_format', 'docx_path', 'scanned_variables']);
        });
    }
};
