<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')
                ->constrained('institutions')
                ->cascadeOnDelete();
            $table->string('document_type', 50);
            $table->string('template_name', 120);
            $table->json('configuration')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->index(['institution_id', 'document_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_templates');
    }
};
