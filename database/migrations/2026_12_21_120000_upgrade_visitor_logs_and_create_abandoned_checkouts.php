<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visitor_logs', function (Blueprint $table) {
            if (!Schema::hasColumn('visitor_logs', 'session_id')) {
                $table->string('session_id', 100)->nullable()->index()->after('ip_address');
            }
            if (!Schema::hasColumn('visitor_logs', 'page_type')) {
                $table->string('page_type', 30)->nullable()->index()->after('url');
            }
            if (!Schema::hasColumn('visitor_logs', 'product_id')) {
                $table->unsignedBigInteger('product_id')->nullable()->index()->after('page_type');
            }
            if (!Schema::hasColumn('visitor_logs', 'traffic_source')) {
                $table->string('traffic_source', 40)->nullable()->index()->after('referer');
            }
            if (!Schema::hasColumn('visitor_logs', 'utm_source')) {
                $table->string('utm_source', 80)->nullable()->after('traffic_source');
            }
            if (!Schema::hasColumn('visitor_logs', 'utm_campaign')) {
                $table->string('utm_campaign', 120)->nullable()->after('utm_source');
            }
            if (!Schema::hasColumn('visitor_logs', 'funnel_stage')) {
                $table->string('funnel_stage', 30)->default('browse')->index()->after('utm_campaign');
            }
            if (!Schema::hasColumn('visitor_logs', 'max_scroll_depth')) {
                $table->unsignedTinyInteger('max_scroll_depth')->default(0)->after('duration_seconds');
            }
        });

        if (!Schema::hasTable('abandoned_checkouts')) {
            Schema::create('abandoned_checkouts', function (Blueprint $table) {
                $table->id();
                $table->string('session_id', 100)->nullable()->index();
                $table->string('ip_address', 45)->nullable()->index();
                $table->string('name')->nullable();
                $table->string('phone', 30)->nullable()->index();
                $table->text('address')->nullable();
                $table->json('cart_items')->nullable();
                $table->decimal('cart_total', 10, 2)->default(0);
                $table->unsignedInteger('item_count')->default(0);
                $table->string('traffic_source', 40)->nullable();
                $table->string('last_product_url', 255)->nullable();
                $table->string('status', 20)->default('pending')->index();
                $table->unsignedBigInteger('recovered_order_id')->nullable()->index();
                $table->timestamp('last_activity_at')->nullable()->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('abandoned_checkouts');

        Schema::table('visitor_logs', function (Blueprint $table) {
            $cols = array_filter(
                ['session_id', 'page_type', 'product_id', 'traffic_source', 'utm_source', 'utm_campaign', 'funnel_stage', 'max_scroll_depth'],
                fn (string $col) => Schema::hasColumn('visitor_logs', $col)
            );
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
