<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seller_product_observations', function (Blueprint $table) {
            $table->unsignedInteger('sold_count')->nullable()->after('review_count');
            $table->unsignedSmallInteger('sellers_seen')->nullable()->after('sold_count');
            $table->unsignedInteger('sales_7d_estimate')->nullable()->after('sales_estimate');
            $table->unsignedInteger('sales_30d_estimate')->nullable()->after('sales_7d_estimate');
            $table->decimal('demand_score', 3, 2)->nullable()->after('sales_30d_estimate');
            $table->string('demand_band', 24)->nullable()->after('demand_score');
            $table->index(['product_id', 'sold_count', 'observed_at'], 'seller_obs_sales_history_idx');
        });
    }

    public function down(): void
    {
        Schema::table('seller_product_observations', function (Blueprint $table) {
            $table->dropIndex('seller_obs_sales_history_idx');
            $table->dropColumn([
                'sold_count',
                'sellers_seen',
                'sales_7d_estimate',
                'sales_30d_estimate',
                'demand_score',
                'demand_band',
            ]);
        });
    }
};
