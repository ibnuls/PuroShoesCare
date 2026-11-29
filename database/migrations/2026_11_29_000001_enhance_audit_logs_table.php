<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('audit_logs', 'branch_id')) {
                $table->foreignId('branch_id')->nullable()->after('actor_id')->constrained('branches')->nullOnDelete();
            }
            if (! Schema::hasColumn('audit_logs', 'actor_role')) {
                $table->string('actor_role', 32)->nullable()->after('branch_id');
            }
            $table->index(['branch_id', 'created_at'], 'audit_logs_branch_created_idx');
            $table->index(['entity_type', 'action'], 'audit_logs_entity_action_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION prevent_audit_log_mutation()
                RETURNS trigger AS $$
                BEGIN
                    RAISE EXCEPTION 'audit_logs is immutable and cannot be modified or deleted';
                END;
                $$ LANGUAGE plpgsql;

                DROP TRIGGER IF EXISTS audit_logs_immutable ON audit_logs;
                CREATE TRIGGER audit_logs_immutable
                BEFORE UPDATE OR DELETE ON audit_logs
                FOR EACH ROW
                EXECUTE FUNCTION prevent_audit_log_mutation();
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                DROP TRIGGER IF EXISTS audit_logs_immutable ON audit_logs;
                DROP FUNCTION IF EXISTS prevent_audit_log_mutation();
            SQL);
        }

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex('audit_logs_branch_created_idx');
            $table->dropIndex('audit_logs_entity_action_idx');
            if (Schema::hasColumn('audit_logs', 'actor_role')) {
                $table->dropColumn('actor_role');
            }
            if (Schema::hasColumn('audit_logs', 'branch_id')) {
                $table->dropConstrainedForeignId('branch_id');
            }
        });
    }
};
