<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_templates', function (Blueprint $table) {
            $table->boolean('is_built_in')->default(false)->after('template_name');
            $table->json('field_schema')->nullable()->after('is_built_in');
        });

        DB::table('document_templates')
            ->whereIn('document_type', ['bkp', 'nota', 'honor', 'paket'])
            ->where('is_default', true)
            ->update(['is_built_in' => true]);

        Schema::table('penyedia', function (Blueprint $table) {
            $table->foreignId('nota_template_id')
                ->nullable()
                ->after('stempel')
                ->constrained('document_templates')
                ->nullOnDelete();
        });

        Schema::create('transaction_document_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')
                ->constrained('transactions')
                ->cascadeOnDelete();
            $table->foreignId('template_id')
                ->constrained('document_templates')
                ->cascadeOnDelete();
            $table->string('title', 255)->nullable();
            $table->json('field_data')->nullable();
            $table->string('file_path');
            $table->timestamps();

            $table->index(['transaction_id', 'template_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_document_attachments');

        Schema::table('penyedia', function (Blueprint $table) {
            $table->dropConstrainedForeignId('nota_template_id');
        });

        Schema::table('document_templates', function (Blueprint $table) {
            $table->dropColumn(['is_built_in', 'field_schema']);
        });
    }
};
