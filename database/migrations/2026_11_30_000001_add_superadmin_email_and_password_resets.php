<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff_users', function (Blueprint $table) {
            if (! Schema::hasColumn('staff_users', 'email')) {
                $table->string('email', 150)->nullable()->after('username');
            }
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS uq_staff_users_lower_email ON staff_users (lower(email)) WHERE email IS NOT NULL');
        }

        if (! Schema::hasTable('superadmin_password_resets')) {
            Schema::create('superadmin_password_resets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('staff_user_id')->constrained('staff_users')->cascadeOnDelete();
                $table->string('email', 150);
                $table->string('otp_hash', 255);
                $table->string('token_hash', 64)->unique();
                $table->unsignedSmallInteger('attempts')->default(0);
                $table->timestampTz('expires_at');
                $table->timestampTz('verified_at')->nullable();
                $table->timestampTz('used_at')->nullable();
                $table->timestampTz('created_at')->nullable();

                $table->index(['staff_user_id', 'used_at'], 'ix_superadmin_resets_user_active');
                $table->index('expires_at', 'ix_superadmin_resets_expires');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('superadmin_password_resets');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS uq_staff_users_lower_email');
        }

        if (Schema::hasColumn('staff_users', 'email')) {
            Schema::table('staff_users', fn (Blueprint $table) => $table->dropColumn('email'));
        }
    }
};
