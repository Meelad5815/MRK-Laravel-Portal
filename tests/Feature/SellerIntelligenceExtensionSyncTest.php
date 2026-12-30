<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SellerIntelligenceExtensionSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_extension_token_is_hashed_and_sync_is_scoped_to_its_owner(): void
    {
        $owner = User::factory()->create(['is_admin' => true]);
        $other = User::factory()->create();

        $this->actingAs($owner)->post(route('admin.seller-intelligence.extension-token.create'))->assertRedirect();
        $plainToken = session('seller_extension_token_once');
        $this->assertIsString($plainToken);
        $this->assertSame(64, strlen($plainToken));
        $this->assertDatabaseHas('seller_extension_tokens', [
            'user_id' => $owner->id,
            'token_hash' => hash('sha256', $plainToken),
            'revoked_at' => null,
        ]);
        $this->assertDatabaseMissing('seller_extension_tokens', [
            'user_id' => $owner->id,
            'token_hash' => $plainToken,
        ]);

        $this->postJson('/api/seller-intelligence/extension-sync', [
            'products' => [[
                'title' => 'Daraz Test Product',
                'price' => 1299,
                'rating' => 4.5,
                'reviewCount' => 12,
                'soldCount' => 125,
                'sellersSeen' => 2,
                'searchKeyword' => 'cricket bat',
                'resultPosition' => 3,
                'seller' => 'Test Store',
                'url' => 'https://www.daraz.pk/products/test-i123456.html',
                'sourcePage' => 'https://www.daraz.pk/catalog/?q=test',
                'capturedAt' => now()->toIso8601String(),
            ]],
        ], ['Authorization' => 'Bearer '.$plainToken])
            ->assertOk()
            ->assertJsonPath('received', 1);

        $product = DB::table('seller_products')->where('user_id', $owner->id)->first();
        $this->assertNotNull($product);
        $this->assertDatabaseHas('seller_product_observations', [
            'product_id' => $product->id,
            'metric_status' => 'user_input',
            'price' => 1299,
            'sold_count' => 125,
            'sellers_seen' => 2,
            'search_keyword' => 'cricket bat',
            'result_position' => 3,
        ]);
        $this->assertDatabaseHas('seller_competitor_listings', [
            'user_id' => $owner->id,
            'seller_name' => 'Test Store',
            'listing_title' => 'Daraz Test Product',
        ]);
        $this->assertDatabaseMissing('seller_products', ['user_id' => $other->id]);
    }


    public function test_repeat_scans_derive_weekly_sales_and_demand_from_cumulative_sold_count(): void
    {
        $owner = User::factory()->create(['is_admin' => true]);
        $plainToken = bin2hex(random_bytes(32));
        DB::table('seller_extension_tokens')->insert([
            'user_id' => $owner->id,
            'token_hash' => hash('sha256', $plainToken),
            'label' => 'Test extension',
            'expires_at' => now()->addYear(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $productId = DB::table('seller_products')->insertGetId([
            'user_id' => $owner->id,
            'marketplace_code' => 'daraz_pk',
            'title' => 'Tracked cricket bat',
            'product_url' => 'https://www.daraz.pk/products/tracked-i777777.html',
            'currency_code' => 'PKR',
            'source_status' => 'user_input',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('seller_product_observations')->insert([
            'product_id' => $productId,
            'observed_at' => now()->subDays(7)->subMinutes(2),
            'sold_count' => 100,
            'currency_code' => 'PKR',
            'metric_status' => 'user_input',
            'created_at' => now()->subDays(7)->subMinutes(2),
            'updated_at' => now()->subDays(7)->subMinutes(2),
        ]);

        $this->postJson('/api/seller-intelligence/extension-sync', [
            'products' => [[
                'title' => 'Tracked cricket bat',
                'price' => 2200,
                'soldCount' => 121,
                'sellersSeen' => 4,
                'seller' => 'Sports Store',
                'url' => 'https://www.daraz.pk/products/tracked-i777777.html',
                'sourcePage' => 'https://www.daraz.pk/catalog/?q=cricket+bat',
            ]],
        ], ['Authorization' => 'Bearer '.$plainToken])->assertOk();

        $latest = DB::table('seller_product_observations')->where('product_id', $productId)->orderByDesc('id')->first();
        $this->assertSame(121, (int) $latest->sold_count);
        $this->assertSame(4, (int) $latest->sellers_seen);
        $this->assertSame(21, (int) $latest->sales_7d_estimate);
        $this->assertSame(4.0, (float) $latest->demand_score);
        $this->assertSame('High', $latest->demand_band);
        $this->assertSame('estimated', $latest->metric_status);
    }


    public function test_extension_can_save_observed_keyword_results_without_fabricating_search_volume(): void
    {
        $owner = User::factory()->create();
        $plainToken = bin2hex(random_bytes(32));
        DB::table('seller_extension_tokens')->insert([
            'user_id' => $owner->id,
            'token_hash' => hash('sha256', $plainToken),
            'label' => 'Test extension',
            'expires_at' => now()->addYear(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/seller-intelligence/keyword-sync', [
            'keyword' => 'kitchen gadgets',
            'resultsCount' => 42,
            'sellersSeen' => 18,
            'sourcePage' => 'https://www.daraz.pk/catalog/?q=kitchen+gadgets',
            'capturedAt' => now()->toIso8601String(),
        ], ['Authorization' => 'Bearer '.$plainToken])->assertOk()
            ->assertJsonPath('keyword', 'kitchen gadgets');

        $this->assertDatabaseHas('seller_keyword_metrics', [
            'user_id' => $owner->id,
            'keyword' => 'kitchen gadgets',
            'search_volume' => null,
            'results_count' => 42,
            'sellers_seen' => 18,
            'metric_status' => 'observed',
        ]);
    }

    public function test_extension_sync_rejects_missing_revoked_and_non_daraz_tokens_or_urls(): void
    {
        $this->postJson('/api/seller-intelligence/extension-sync', ['products' => []])
            ->assertUnauthorized();

        $user = User::factory()->create();
        $token = bin2hex(random_bytes(32));
        $id = DB::table('seller_extension_tokens')->insertGetId([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'label' => 'Test extension',
            'expires_at' => now()->addYear(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/seller-intelligence/extension-sync', ['products' => [[
            'title' => 'Invalid domain',
            'url' => 'https://example.com/product',
        ]]], ['Authorization' => 'Bearer '.$token])->assertStatus(422);

        DB::table('seller_extension_tokens')->where('id', $id)->update(['revoked_at' => now()]);
        $this->postJson('/api/seller-intelligence/extension-sync', ['products' => [[
            'title' => 'Revoked token test',
        ]]], ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
    }
}
