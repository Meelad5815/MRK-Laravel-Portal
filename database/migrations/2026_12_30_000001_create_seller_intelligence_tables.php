<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_research_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->text('description')->nullable();
            $table->string('marketplace_code', 40)->default('daraz_pk');
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });

        Schema::create('seller_data_sources', function (Blueprint $table) {
            $table->id();
            $table->string('source_key', 80)->unique();
            $table->string('display_name', 120);
            $table->string('source_type', 40)->default('manual');
            $table->string('access_status', 30)->default('unverified');
            $table->text('terms_url')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('seller_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('seller_research_projects')->nullOnDelete();
            $table->string('marketplace_code', 40)->default('daraz_pk');
            $table->string('external_product_id', 100)->nullable();
            $table->string('title', 180);
            $table->text('product_url')->nullable();
            $table->string('category', 120)->nullable();
            $table->string('brand', 120)->nullable();
            $table->string('currency_code', 3)->default('PKR');
            $table->text('image_url')->nullable();
            $table->string('source_status', 24)->default('user_input');
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
            $table->index(['user_id', 'marketplace_code']);
        });

        Schema::create('seller_product_observations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('seller_products')->cascadeOnDelete();
            $table->foreignId('source_id')->nullable()->constrained('seller_data_sources')->nullOnDelete();
            $table->timestamp('observed_at')->useCurrent();
            $table->decimal('price', 14, 2)->nullable();
            $table->decimal('original_price', 14, 2)->nullable();
            $table->decimal('rating', 3, 2)->nullable();
            $table->unsignedInteger('review_count')->nullable();
            $table->decimal('sales_estimate', 14, 2)->nullable();
            $table->decimal('search_volume_estimate', 14, 2)->nullable();
            $table->decimal('competition_score', 5, 2)->nullable();
            $table->string('currency_code', 3)->default('PKR');
            $table->string('metric_status', 24)->default('user_input');
            $table->text('methodology')->nullable();
            $table->text('raw_reference')->nullable();
            $table->timestamps();
            $table->index(['product_id', 'observed_at']);
        });

        Schema::create('seller_watchlist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('seller_products')->cascadeOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'product_id']);
        });

        Schema::create('seller_competitor_listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('seller_products')->nullOnDelete();
            $table->string('marketplace_code', 40)->default('daraz_pk');
            $table->string('seller_name', 120)->nullable();
            $table->string('listing_title', 180);
            $table->text('listing_url')->nullable();
            $table->decimal('price', 14, 2)->nullable();
            $table->string('currency_code', 3)->default('PKR');
            $table->string('metric_status', 24)->default('user_input');
            $table->timestamp('observed_at')->useCurrent();
            $table->timestamps();
            $table->index(['user_id', 'observed_at']);
        });

        Schema::create('seller_keyword_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('marketplace_code', 40)->default('daraz_pk');
            $table->string('keyword', 180);
            $table->decimal('search_volume', 14, 2)->nullable();
            $table->decimal('competition_score', 5, 2)->nullable();
            $table->string('currency_code', 3)->default('PKR');
            $table->string('metric_status', 24)->default('unavailable');
            $table->text('methodology')->nullable();
            $table->timestamp('observed_at')->useCurrent();
            $table->timestamps();
            $table->index(['user_id', 'marketplace_code', 'keyword']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_keyword_metrics');
        Schema::dropIfExists('seller_competitor_listings');
        Schema::dropIfExists('seller_watchlist_items');
        Schema::dropIfExists('seller_product_observations');
        Schema::dropIfExists('seller_products');
        Schema::dropIfExists('seller_data_sources');
        Schema::dropIfExists('seller_research_projects');
    }
};
