<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('institution_id')
                ->nullable()
                ->after('id')
                ->constrained('institutions')
                ->nullOnDelete();
            $table->string('arkas_pengguna_id', 64)->nullable()->after('institution_id')->index();
            $table->string('arkas_password_md5', 64)->nullable()->after('password');
            $table->string('nip', 64)->nullable()->after('email');
            $table->string('phone', 32)->nullable()->after('nip');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('institution_id');
            $table->dropIndex(['arkas_pengguna_id']);
            $table->dropColumn(['arkas_pengguna_id', 'arkas_password_md5', 'nip', 'phone']);
        });
    }
};
