<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'payment_method')) {
                $table->string('payment_method', 12)->default('QRIS');
            }
            if (! Schema::hasColumn('orders', 'booking_channel')) {
                $table->string('booking_channel', 12)->default('ONLINE');
            }
            if (! Schema::hasColumn('orders', 'created_by')) {
                $table->foreignId('created_by')->nullable()->constrained('staff_users')->restrictOnDelete();
            }
        });

        Schema::table('payment_submissions', function (Blueprint $table) {
            if (! Schema::hasColumn('payment_submissions', 'payment_method')) {
                $table->string('payment_method', 12)->default('QRIS');
            }
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE payment_submissions ALTER COLUMN proof_media_id DROP NOT NULL');
            DB::statement("ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_payment_method_check");
            DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_payment_method_check CHECK (payment_method IN ('QRIS','CASH'))");
            DB::statement("ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_booking_channel_check");
            DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_booking_channel_check CHECK (booking_channel IN ('ONLINE','OFFLINE'))");
            DB::statement("ALTER TABLE payment_submissions DROP CONSTRAINT IF EXISTS payment_submissions_method_check");
            DB::statement("ALTER TABLE payment_submissions ADD CONSTRAINT payment_submissions_method_check CHECK ((payment_method = 'QRIS' AND proof_media_id IS NOT NULL) OR (payment_method = 'CASH' AND proof_media_id IS NULL))");

            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION puro_submission_owner() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    IF (SELECT order_id FROM price_quotes WHERE id=NEW.quote_id) IS DISTINCT FROM (SELECT order_id FROM payment_references WHERE id=NEW.reference_id) THEN
                        RAISE EXCEPTION 'Payment reference belongs to another order';
                    END IF;
                    IF TG_OP='UPDATE' AND (
                        OLD.decision<>'PENDING'
                        OR NEW.quote_id<>OLD.quote_id
                        OR NEW.reference_id<>OLD.reference_id
                        OR NEW.proof_media_id IS DISTINCT FROM OLD.proof_media_id
                        OR NEW.claimed_amount<>OLD.claimed_amount
                        OR NEW.attempt_no<>OLD.attempt_no
                        OR NEW.request_key<>OLD.request_key
                        OR NEW.payment_method<>OLD.payment_method
                    ) THEN
                        RAISE EXCEPTION 'Payment evidence and final decisions cannot be overwritten';
                    END IF;
                    RETURN NEW;
                END $$;
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE payment_submissions DROP CONSTRAINT IF EXISTS payment_submissions_method_check');
            DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_booking_channel_check');
            DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_payment_method_check');
        }

        Schema::table('payment_submissions', function (Blueprint $table) {
            if (Schema::hasColumn('payment_submissions', 'payment_method')) {
                $table->dropColumn('payment_method');
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'created_by')) {
                $table->dropConstrainedForeignId('created_by');
            }
            foreach (['booking_channel', 'payment_method'] as $col) {
                if (Schema::hasColumn('orders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
