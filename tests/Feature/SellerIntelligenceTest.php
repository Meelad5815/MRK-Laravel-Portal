<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SellerIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_open_native_seller_intelligence_workspace(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->get('/dashboard/seller-intelligence')
            ->assertOk()
            ->assertSee('MRK Seller Intelligence')
            ->assertSee('Product Hunter')
            ->assertSee('Profit')
            ->assertDontSee('mrk-seller-intelligence.vercel.app');
    }

    public function test_admin_can_save_a_private_product_and_add_it_to_watchlist(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->post('/dashboard/seller-intelligence/products', [
            'title' => 'Test Kitchen Organizer',
            'category' => 'Home & Living',
            'price' => 1499,
            'rating' => 4.5,
            'review_count' => 12,
        ])->assertRedirect();

        $this->assertDatabaseHas('seller_products', [
            'user_id' => $admin->id,
            'title' => 'Test Kitchen Organizer',
            'source_status' => 'user_input',
        ]);

        $productId = (int) \DB::table('seller_products')->where('user_id', $admin->id)->value('id');

        $this->actingAs($admin)->post('/dashboard/seller-intelligence/watchlist', [
            'product_id' => $productId,
            'note' => 'Review price next week',
        ])->assertRedirect();

        $this->assertDatabaseHas('seller_watchlist_items', [
            'user_id' => $admin->id,
            'product_id' => $productId,
        ]);
    }


    public function test_admin_can_create_a_research_project_and_get_rule_based_assistant_summary(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->post('/dashboard/seller-intelligence/projects', [
            'name' => 'Home and Kitchen Research',
            'description' => 'Compare product opportunities.',
        ])->assertRedirect();

        $this->assertDatabaseHas('seller_research_projects', [
            'user_id' => $admin->id,
            'name' => 'Home and Kitchen Research',
            'status' => 'active',
        ]);

        $this->actingAs($admin)->post('/dashboard/seller-intelligence/assistant', [
            'question' => 'Summarize my workspace',
        ])->assertRedirect()
          ->assertSessionHas('assistant_answer');
    }

    public function test_admin_can_import_visible_daraz_extension_scan_json(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $scan = [
            'source' => 'daraz.pk',
            'capturedAt' => '2026-12-30T01:00:00.000Z',
            'products' => [[
                'title' => 'MRK Test Water Bottle',
                'price' => 1299,
                'rating' => 4.6,
                'reviewCount' => 18,
                'seller' => 'Test Store',
                'url' => 'https://www.daraz.pk/products/test-water-bottle-i123456.html',
                'imageUrl' => 'https://static-01.daraz.pk/p/test.jpg',
                'capturedAt' => '2026-12-30T01:00:00.000Z',
                'sourcePage' => 'https://www.daraz.pk/catalog/?q=water+bottle',
            ]],
        ];

        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('mrk-scan.json', json_encode($scan));

        $this->actingAs($admin)
            ->post('/dashboard/seller-intelligence/import-scan', ['scan_file' => $file])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('seller_products', [
            'user_id' => $admin->id,
            'title' => 'MRK Test Water Bottle',
            'source_status' => 'user_input',
        ]);
        $this->assertDatabaseHas('seller_product_observations', [
            'price' => 1299,
            'rating' => 4.6,
            'review_count' => 18,
            'metric_status' => 'user_input',
        ]);
        $this->assertDatabaseHas('seller_competitor_listings', [
            'user_id' => $admin->id,
            'seller_name' => 'Test Store',
            'listing_title' => 'MRK Test Water Bottle',
        ]);
    }

    public function test_admin_can_calculate_and_save_a_transparent_product_opportunity_score(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->post('/dashboard/seller-intelligence/products', [
            'title' => 'Opportunity Test Product',
            'price' => 2500,
            'rating' => 4.5,
            'review_count' => 120,
        ])->assertRedirect();

        $productId = (int) \DB::table('seller_products')
            ->where('user_id', $admin->id)
            ->value('id');

        $this->actingAs($admin)->post('/dashboard/seller-intelligence/opportunity-score', [
            'product_id' => $productId,
            'purchase_cost' => 1000,
            'shipping_cost' => 150,
            'marketplace_fees' => 250,
            'other_costs' => 50,
            'competition_score' => 40,
        ])->assertRedirect()
          ->assertSessionHas('opportunity_result');

        $this->assertDatabaseHas('seller_product_observations', [
            'product_id' => $productId,
            'price' => 2500,
            'competition_score' => 40,
            'metric_status' => 'user_input',
        ]);
        $this->assertStringContainsString(
            'rule-based screening score',
            (string) \DB::table('seller_product_observations')
                ->where('product_id', $productId)
                ->orderByDesc('id')
                ->value('methodology')
        );
    }

    public function test_admin_sees_private_market_snapshot_and_seller_aggregates(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $now = now();

        $productId = \\DB::table('seller_products')->insertGetId([
            'user_id' => $admin->id,
            'marketplace_code' => 'daraz_pk',
            'title' => 'Snapshot Test Product',
            'currency_code' => 'PKR',
            'source_status' => 'user_input',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        \\DB::table('seller_product_observations')->insert([
            'product_id' => $productId,
            'observed_at' => $now,
            'price' => 1500,
            'rating' => 4.5,
            'review_count' => 20,
            'currency_code' => 'PKR',
            'metric_status' => 'user_input',
            'methodology' => 'Test visible listing observation.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        \\DB::table('seller_competitor_listings')->insert([
            'user_id' => $admin->id,
            'product_id' => $productId,
            'marketplace_code' => 'daraz_pk',
            'seller_name' => 'Snapshot Store',
            'listing_title' => 'Snapshot Test Product',
            'price' => 1500,
            'currency_code' => 'PKR',
            'metric_status' => 'user_input',
            'observed_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->actingAs($admin)
            ->get('/dashboard/seller-intelligence')
            ->assertOk()
            ->assertSee('Market Snapshot')
            ->assertSee('Snapshot Store')
            ->assertSee('Saved observations');
    }

    public function test_non_admin_cannot_access_seller_intelligence_workspace(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        $this->actingAs($user)->get('/dashboard/seller-intelligence')->assertForbidden();
    }
}
