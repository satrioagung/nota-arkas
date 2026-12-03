<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('institution_settings', function (Blueprint $table) {
            $table->string('logo_path')->nullable()->after('letterhead_path');
            $table->string('treasurer_signature_path')->nullable()->after('signature_path');
        });

        Schema::table('document_generations', function (Blueprint $table) {
            $table->string('package_variant', 30)->default('paket')->after('document_type');
            $table->string('doc_number', 120)->nullable()->after('package_variant');
            $table->string('nota_style', 40)->nullable()->after('doc_number');
            $table->json('metadata')->nullable()->after('file_path');
        });
    }

    public function down(): void
    {
        Schema::table('institution_settings', function (Blueprint $table) {
            $table->dropColumn(['logo_path', 'treasurer_signature_path']);
        });

        Schema::table('document_generations', function (Blueprint $table) {
            $table->dropColumn(['package_variant', 'doc_number', 'nota_style', 'metadata']);
        });
    }
};
