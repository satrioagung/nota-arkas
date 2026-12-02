<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_generations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')
                ->constrained('transactions')
                ->cascadeOnDelete();
            $table->string('document_type', 50);
            $table->string('file_path');
            $table->timestamp('generated_at');
            $table->timestamp('created_at')->nullable();

            $table->index(['transaction_id', 'document_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_generations');
    }
};
