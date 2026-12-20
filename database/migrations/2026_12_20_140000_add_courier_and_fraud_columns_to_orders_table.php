<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'courier_provider')) {
                $table->string('courier_provider', 30)->nullable()->index()->after('external_id');
            }
            if (!Schema::hasColumn('orders', 'courier_consignment_id')) {
                $table->string('courier_consignment_id', 100)->nullable()->index()->after('courier_provider');
            }
            if (!Schema::hasColumn('orders', 'courier_tracking_code')) {
                $table->string('courier_tracking_code', 100)->nullable()->index()->after('courier_consignment_id');
            }
            if (!Schema::hasColumn('orders', 'courier_status')) {
                $table->string('courier_status', 80)->nullable()->after('courier_tracking_code');
            }
            if (!Schema::hasColumn('orders', 'courier_booked_at')) {
                $table->timestamp('courier_booked_at')->nullable()->after('courier_status');
            }
            if (!Schema::hasColumn('orders', 'courier_status_updated_at')) {
                $table->timestamp('courier_status_updated_at')->nullable()->after('courier_booked_at');
            }
            if (!Schema::hasColumn('orders', 'courier_response')) {
                $table->json('courier_response')->nullable()->after('courier_status_updated_at');
            }
            if (!Schema::hasColumn('orders', 'fraud_risk_score')) {
                $table->decimal('fraud_risk_score', 5, 2)->nullable()->after('courier_response');
            }
            if (!Schema::hasColumn('orders', 'fraud_risk_level')) {
                $table->string('fraud_risk_level', 20)->nullable()->index()->after('fraud_risk_score');
            }
            if (!Schema::hasColumn('orders', 'fraud_check_data')) {
                $table->json('fraud_check_data')->nullable()->after('fraud_risk_level');
            }
            if (!Schema::hasColumn('orders', 'fraud_checked_at')) {
                $table->timestamp('fraud_checked_at')->nullable()->after('fraud_check_data');
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $cols = [
                'courier_provider', 'courier_consignment_id', 'courier_tracking_code',
                'courier_status', 'courier_booked_at', 'courier_status_updated_at',
                'courier_response', 'fraud_risk_score', 'fraud_risk_level',
                'fraud_check_data', 'fraud_checked_at',
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('orders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
