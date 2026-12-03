<?php

use App\Models\Transaction;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('penyedia', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')
                ->constrained('institutions')
                ->cascadeOnDelete();
            $table->string('tipe', 20)->default('toko');
            $table->string('nama');
            $table->string('deskripsi')->nullable();
            $table->string('owner', 120)->nullable();
            $table->string('nip_nuptk', 40)->nullable();
            $table->string('hp', 30)->nullable();
            $table->text('address')->nullable();
            $table->string('npwp', 30)->nullable();
            $table->string('rekening_bank', 100)->nullable();
            $table->text('kop')->nullable();
            $table->string('stempel')->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'tipe', 'nama'], 'penyedia_institution_tipe_nama_idx');
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('penyedia_id')
                ->nullable()
                ->after('amount')
                ->constrained('penyedia')
                ->nullOnDelete();
            $table->string('receipt_prefix', 30)->nullable()->after('receipt_number');
            $table->unsignedInteger('receipt_num')->nullable()->after('receipt_prefix');

            $table->index(['institution_id', 'receipt_prefix', 'receipt_num'], 'transactions_receipt_natural_idx');
        });

        $this->migrateExistingData();

        Schema::disableForeignKeyConstraints();

        Schema::table('transactions', function (Blueprint $table) {
            if (Schema::hasColumn('transactions', 'store_id')) {
                $table->dropConstrainedForeignId('store_id');
            }
            if (Schema::hasColumn('transactions', 'supplier_id')) {
                $table->dropConstrainedForeignId('supplier_id');
            }
        });

        Schema::dropIfExists('stores');
        Schema::dropIfExists('suppliers');

        Schema::enableForeignKeyConstraints();
    }

    public function down(): void
    {
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('npwp', 30)->nullable();
            $table->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('npwp', 30)->nullable();
            $table->string('business_type', 100)->nullable();
            $table->timestamps();
        });

        Schema::disableForeignKeyConstraints();

        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('store_id')->nullable()->constrained('stores')->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();

            if (Schema::hasColumn('transactions', 'penyedia_id')) {
                $table->dropConstrainedForeignId('penyedia_id');
            }
            $table->dropIndex('transactions_receipt_natural_idx');
            $table->dropColumn(['receipt_prefix', 'receipt_num']);
        });

        Schema::dropIfExists('penyedia');

        Schema::enableForeignKeyConstraints();
    }

    private function migrateExistingData(): void
    {
        $now = now()->toDateTimeString();
        $storeMap = [];
        $supplierMap = [];
        $byInstAndName = [];

        $suppliersByKey = [];
        if (Schema::hasTable('suppliers')) {
            foreach (DB::table('suppliers')->orderBy('id')->get() as $sup) {
                $key = $sup->institution_id.'|'.mb_strtolower(trim((string) $sup->name));
                $suppliersByKey[$key] = $sup;
            }
        }

        if (Schema::hasTable('stores')) {
            foreach (DB::table('stores')->orderBy('id')->get() as $store) {
                $key = $store->institution_id.'|'.mb_strtolower(trim((string) $store->name));
                $matchedSupplier = $suppliersByKey[$key] ?? null;

                $penyediaId = DB::table('penyedia')->insertGetId([
                    'institution_id' => $store->institution_id,
                    'tipe' => 'toko',
                    'nama' => $store->name,
                    'deskripsi' => $matchedSupplier?->business_type,
                    'owner' => null,
                    'nip_nuptk' => null,
                    'hp' => $store->phone ?: $matchedSupplier?->phone,
                    'address' => $store->address ?: $matchedSupplier?->address,
                    'npwp' => $store->npwp ?: $matchedSupplier?->npwp,
                    'rekening_bank' => null,
                    'kop' => null,
                    'stempel' => null,
                    'created_at' => $store->created_at ?? $now,
                    'updated_at' => $store->updated_at ?? $now,
                ]);

                $storeMap[$store->id] = $penyediaId;
                $byInstAndName[$key] = $penyediaId;
            }
        }

        if (Schema::hasTable('suppliers')) {
            foreach (DB::table('suppliers')->orderBy('id')->get() as $sup) {
                $key = $sup->institution_id.'|'.mb_strtolower(trim((string) $sup->name));
                if (isset($byInstAndName[$key])) {
                    $supplierMap[$sup->id] = $byInstAndName[$key];

                    continue;
                }

                $penyediaId = DB::table('penyedia')->insertGetId([
                    'institution_id' => $sup->institution_id,
                    'tipe' => 'toko',
                    'nama' => $sup->name,
                    'deskripsi' => $sup->business_type,
                    'owner' => null,
                    'nip_nuptk' => null,
                    'hp' => $sup->phone,
                    'address' => $sup->address,
                    'npwp' => $sup->npwp,
                    'rekening_bank' => null,
                    'kop' => null,
                    'stempel' => null,
                    'created_at' => $sup->created_at ?? $now,
                    'updated_at' => $sup->updated_at ?? $now,
                ]);

                $supplierMap[$sup->id] = $penyediaId;
                $byInstAndName[$key] = $penyediaId;
            }
        }

        foreach (DB::table('transactions')->select('id', 'receipt_number', 'store_id', 'supplier_id')->orderBy('id')->get() as $tx) {
            $parsed = Transaction::parseReceiptNumber($tx->receipt_number);
            $penyediaId = null;

            if ($tx->store_id !== null && isset($storeMap[$tx->store_id])) {
                $penyediaId = $storeMap[$tx->store_id];
            } elseif ($tx->supplier_id !== null && isset($supplierMap[$tx->supplier_id])) {
                $penyediaId = $supplierMap[$tx->supplier_id];
            }

            DB::table('transactions')
                ->where('id', $tx->id)
                ->update([
                    'penyedia_id' => $penyediaId,
                    'receipt_prefix' => $parsed['prefix'],
                    'receipt_num' => $parsed['number'],
                ]);
        }

        // Pastikan seluruh lembaga memiliki template default 'honor' (Tanda Terima Honor)
        foreach (DB::table('institutions')->pluck('id') as $instId) {
            $hasHonor = DB::table('document_templates')
                ->where('institution_id', $instId)
                ->where('document_type', 'honor')
                ->exists();

            if (! $hasHonor) {
                DB::table('document_templates')->insert([
                    'institution_id' => $instId,
                    'document_type' => 'honor',
                    'template_name' => 'Template Tanda Terima Honor / Gaji',
                    'configuration' => json_encode(['show_nip' => true, 'show_terbilang' => true]),
                    'is_default' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }
};
