<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')
                ->constrained('institutions')
                ->restrictOnDelete();
            $table->foreignId('import_batch_id')
                ->nullable()
                ->constrained('import_batches')
                ->nullOnDelete();
            $table->string('source_transaction_id', 64)->nullable();
            $table->string('source_note_id', 64)->nullable();
            $table->json('source_snapshot')->nullable();
            $table->date('transaction_date');
            $table->string('receipt_number', 60)->nullable();
            $table->text('description');
            $table->decimal('amount', 15, 2)->default(0);
            $table->foreignId('store_id')
                ->nullable()
                ->constrained('stores')
                ->nullOnDelete();
            $table->foreignId('supplier_id')
                ->nullable()
                ->constrained('suppliers')
                ->nullOnDelete();
            $table->json('manual_data')->nullable();
            $table->string('status', 30)->default('draft');
            $table->timestamps();

            $table->unique(
                ['institution_id', 'source_transaction_id'],
                'transactions_institution_source_tx_unique'
            );
            $table->index(['institution_id', 'transaction_date']);
            $table->index(['institution_id', 'source_note_id']);
            $table->index(['institution_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
