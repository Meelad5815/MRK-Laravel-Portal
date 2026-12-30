<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seller_product_observations', function (Blueprint $table) {
            $table->string('search_keyword', 180)->nullable()->after('demand_band');
            $table->unsignedSmallInteger('result_position')->nullable()->after('search_keyword');
            $table->index(['product_id', 'search_keyword', 'observed_at'], 'seller_obs_keyword_position_idx');
        });

        Schema::table('seller_keyword_metrics', function (Blueprint $table) {
            $table->unsignedInteger('results_count')->nullable()->after('search_volume');
            $table->unsignedSmallInteger('sellers_seen')->nullable()->after('results_count');
        });
    }

    public function down(): void
    {
        Schema::table('seller_keyword_metrics', function (Blueprint $table) {
            $table->dropColumn(['results_count', 'sellers_seen']);
        });

        Schema::table('seller_product_observations', function (Blueprint $table) {
            $table->dropIndex('seller_obs_keyword_position_idx');
            $table->dropColumn(['search_keyword', 'result_position']);
        });
    }
};
