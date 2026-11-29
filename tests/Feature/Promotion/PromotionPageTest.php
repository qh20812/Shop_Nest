<?php

namespace Tests\Feature\Promotion;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\FlashSaleEvent;
use App\Models\FlashSaleProduct;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\PromotionCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PromotionPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_promotion_index_lists_public_promotions(): void
    {
        $promotion = Promotion::factory()->create([
            'name' => 'Giảm 20% cuối tuần',
            'type' => 1,
            'value' => 20,
        ]);

        $this->get('/promotion')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Home/Promotions/Index')
                ->where('promotions.total', 1)
                ->where('promotions.data.0.id', $promotion->promotion_id)
                ->where('promotions.data.0.type', 'percentage')
                ->where('flashSale', null));
    }

    public function test_promotion_index_hides_unavailable_promotions(): void
    {
        $public = Promotion::factory()->create(['name' => 'Còn dùng được']);

        Promotion::factory()->create(['name' => 'Đã tắt', 'is_active' => false]);
        Promotion::factory()->create(['name' => 'Hết hạn', 'end_date' => now()->subDay()]);
        Promotion::factory()->create(['name' => 'Hết lượt', 'usage_limit' => 5, 'used_count' => 5]);
        Promotion::factory()->create(['name' => 'Hết ngân sách', 'budget_limit' => 100000, 'budget_used' => 100000]);

        $codeOnly = Promotion::factory()->create(['name' => 'Có mã riêng']);
        PromotionCode::factory()->create([
            'promotion_id' => $codeOnly->promotion_id,
            'is_active' => true,
        ]);

        $this->get('/promotion')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Home/Promotions/Index')
                ->where('promotions.total', 1)
                ->where('promotions.data.0.id', $public->promotion_id));
    }

    public function test_promotion_index_filters_by_type_with_real_counts(): void
    {
        Promotion::factory()->create(['type' => 1, 'value' => 15]);
        Promotion::factory()->create(['type' => 2, 'value' => 50000]);

        $this->get('/promotion?type=percentage')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('promotions.total', 1)
                ->where('typeCounts.all', 2)
                ->where('typeCounts.percentage', 1)
                ->where('typeCounts.fixed_amount', 1)
                ->where('filters.type', 'percentage'));
    }

    public function test_active_flash_sale_is_exposed_on_the_promotion_page(): void
    {
        $event = FlashSaleEvent::create([
            'name' => 'Flash sale hôm nay',
            'start_time' => now()->subHour(),
            'end_time' => now()->addHour(),
            'status' => 'active',
        ]);

        $product = Product::factory()->create([
            'status' => ProductStatus::PUBLISHED->value,
            'is_active' => true,
        ]);

        $variant = ProductVariant::factory()->create([
            'product_id' => $product->product_id,
            'price' => 200000,
            'discount_price' => null,
            'stock_quantity' => 10,
        ]);

        FlashSaleProduct::create([
            'flash_sale_event_id' => $event->id,
            'product_variant_id' => $variant->variant_id,
            'flash_sale_price' => 150000,
            'quantity_limit' => 10,
            'sold_count' => 0,
        ]);

        $this->get('/promotion')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('flashSale.event.name', 'Flash sale hôm nay')
                ->has('flashSale.products', 1)
                ->where('flashSale.products.0.price', 150000));
    }

    public function test_promotion_detail_renders_and_links_categories(): void
    {
        $category = Category::factory()->create([
            'name' => ['vi' => 'Đồ gia dụng', 'en' => 'Home appliances'],
        ]);

        $promotion = Promotion::factory()->create([
            'name' => 'Giảm 30% đồ gia dụng',
            'type' => 1,
            'value' => 30,
        ]);

        $promotion->categories()->attach($category->category_id);

        $this->get('/promotion/'.$promotion->promotion_id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Home/Promotions/Show')
                ->where('promotion.id', $promotion->promotion_id)
                ->where('promotion.type', 'percentage')
                ->where('promotion.cta_url', '/danh-muc/'.$category->slug)
                ->has('categories', 1)
                ->where('categories.0.slug', $category->slug));
    }

    public function test_promotion_detail_returns_not_found_for_hidden_promotions(): void
    {
        $hidden = Promotion::factory()->create(['is_active' => false]);

        $this->get('/promotion/'.$hidden->promotion_id)->assertNotFound();
    }

    public function test_promotion_detail_lists_targeted_products(): void
    {
        $promotion = Promotion::factory()->create();

        $product = Product::factory()->create([
            'is_active' => true,
        ]);

        ProductVariant::factory()->create([
            'product_id' => $product->product_id,
            'price' => 120000,
            'discount_price' => null,
        ]);

        $promotion->products()->attach($product->product_id);

        $this->get('/promotion/'.$promotion->promotion_id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('promotion.products_count', 1)
                ->has('products.data', 1)
                ->where('products.data.0.id', $product->product_id));
    }
}
