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
            ->assertSee('Profit & ROI Calculator')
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

    public function test_non_admin_cannot_access_seller_intelligence_workspace(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        $this->actingAs($user)->get('/dashboard/seller-intelligence')->assertForbidden();
    }
}
