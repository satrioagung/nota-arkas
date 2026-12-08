<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('arkas_budgets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('source_anggaran_id');
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->unsignedInteger('id_ref_sumber_dana')->nullable();
            $table->string('sumber_dana_kode', 32)->nullable();
            $table->string('sumber_dana_name')->nullable();
            $table->decimal('pagu_jumlah', 15, 2)->default(0);
            $table->boolean('is_approve')->default(true);
            $table->boolean('is_aktif')->default(true);
            $table->integer('is_revisi')->default(0);
            $table->string('principal_name')->nullable();
            $table->string('principal_nip')->nullable();
            $table->string('treasurer_name')->nullable();
            $table->string('treasurer_nip')->nullable();
            $table->string('wilayah_desa')->nullable();
            $table->string('wilayah_kecamatan')->nullable();
            $table->string('wilayah_kabupaten')->nullable();
            $table->string('wilayah_provinsi')->nullable();
            $table->json('aktivasi_periods')->nullable();
            $table->timestamps();

            $table->unique(['institution_id', 'source_anggaran_id']);
            $table->index(['institution_id', 'tahun_anggaran']);
        });

        Schema::create('arkas_ledger_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('arkas_budget_id')->constrained('arkas_budgets')->cascadeOnDelete();
            $table->string('source_anggaran_id');
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->unsignedTinyInteger('bulan');
            $table->unsignedSmallInteger('id_ref_bku');
            $table->string('kode_bku', 16)->nullable();
            $table->date('tanggal_transaksi')->nullable();
            $table->string('kode_kegiatan', 64)->nullable();
            $table->string('nama_kegiatan')->nullable();
            $table->string('snp_kode', 16)->nullable();
            $table->string('snp_nama')->nullable();
            $table->string('sub_program_kode', 16)->nullable();
            $table->string('sub_program_nama')->nullable();
            $table->string('kode_rekening', 64)->nullable();
            $table->string('nama_rekening')->nullable();
            $table->string('no_bukti', 100)->nullable();
            $table->text('uraian')->nullable();
            $table->decimal('saldo', 15, 2)->default(0);
            $table->decimal('is_ppn', 15, 2)->default(0);
            $table->decimal('is_pph_21', 15, 2)->default(0);
            $table->decimal('is_pph_22', 15, 2)->default(0);
            $table->decimal('is_pph_23', 15, 2)->default(0);
            $table->decimal('is_pph_4', 15, 2)->default(0);
            $table->decimal('is_sspd', 15, 2)->default(0);
            $table->string('source_kas_umum_id');
            $table->string('parent_id_kas_umum')->nullable();
            $table->string('source_create_date', 40)->nullable();
            $table->timestamps();

            $table->unique(['institution_id', 'source_kas_umum_id']);
            $table->index(['institution_id', 'tahun_anggaran', 'bulan', 'id_ref_bku'], 'arkas_ledger_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('arkas_ledger_entries');
        Schema::dropIfExists('arkas_budgets');
    }
};
