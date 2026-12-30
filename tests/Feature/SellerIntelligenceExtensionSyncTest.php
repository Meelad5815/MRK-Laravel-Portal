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
        ]);
        $this->assertDatabaseHas('seller_competitor_listings', [
            'user_id' => $owner->id,
            'seller_name' => 'Test Store',
            'listing_title' => 'Daraz Test Product',
        ]);
        $this->assertDatabaseMissing('seller_products', ['user_id' => $other->id]);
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
