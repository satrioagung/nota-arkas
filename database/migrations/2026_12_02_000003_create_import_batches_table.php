<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')
                ->constrained('institutions')
                ->restrictOnDelete();
            $table->string('original_filename');
            $table->string('source_hash', 64)->index();
            $table->unsignedSmallInteger('academic_year')->nullable();
            $table->unsignedInteger('total_records')->default(0);
            $table->unsignedInteger('imported_records')->default(0);
            $table->unsignedInteger('skipped_records')->default(0);
            $table->string('status', 30)->default('pending');
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'academic_year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_batches');
    }
};
