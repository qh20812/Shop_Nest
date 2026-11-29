<?php

namespace Tests\Feature\Category;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CategoryPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_directory_lists_active_root_categories_with_their_children(): void
    {
        $root = Category::factory()->create([
            'name' => ['vi' => 'Đồ gia dụng', 'en' => 'Home appliances'],
            'is_active' => true,
        ]);
        $child = Category::factory()->create([
            'name' => ['vi' => 'Nồi và chảo', 'en' => 'Cookware'],
            'parent_category_id' => $root->category_id,
            'is_active' => true,
        ]);
        Category::factory()->create([
            'name' => ['vi' => 'Danh mục ẩn', 'en' => 'Hidden category'],
            'parent_category_id' => $root->category_id,
            'is_active' => false,
        ]);

        $this->get('/danh-muc')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Home/Categories/Index')
                ->has('categories', 1)
                ->where('categories.0.slug', $root->slug)
                ->has('categories.0.children', 1)
                ->where('categories.0.children.0.slug', $child->slug));
    }

    public function test_category_page_includes_products_from_descendant_categories(): void
    {
        $root = Category::factory()->create([
            'name' => ['vi' => 'Điện tử', 'en' => 'Electronics'],
            'is_active' => true,
        ]);
        $child = Category::factory()->create([
            'name' => ['vi' => 'Tai nghe', 'en' => 'Headphones'],
            'parent_category_id' => $root->category_id,
            'is_active' => true,
        ]);

        $this->productIn($child);

        $this->get('/danh-muc/'.$root->slug)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Home/Categories/Show')
                ->where('category.slug', $root->slug)
                ->where('products.total', 1)
                ->has('children', 1));

        $this->get('/danh-muc/'.$child->slug)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Home/Categories/Show')
                ->where('category.slug', $child->slug)
                ->where('products.total', 1));
    }

    public function test_category_page_scopes_products_to_the_selected_brand(): void
    {
        $category = Category::factory()->create([
            'name' => ['vi' => 'Thời trang', 'en' => 'Fashion'],
            'is_active' => true,
        ]);
        $brandA = Brand::factory()->create();
        $brandB = Brand::factory()->create();

        $this->productIn($category, $brandA);
        $this->productIn($category, $brandB);

        $this->get('/danh-muc/'.$category->slug.'?brand_ids[]='.$brandA->brand_id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('products.total', 1)
                ->where('activeFilters.brand_ids.0', (string) $brandA->brand_id));
    }

    public function test_inactive_and_unknown_categories_return_not_found(): void
    {
        $inactive = Category::factory()->create([
            'name' => ['vi' => 'Đã ẩn', 'en' => 'Inactive'],
            'is_active' => false,
        ]);

        $this->get('/danh-muc/'.$inactive->slug)->assertNotFound();
        $this->get('/danh-muc/khong-ton-tai')->assertNotFound();
    }

    public function test_slug_is_generated_once_and_stays_stable_when_the_name_changes(): void
    {
        $category = Category::factory()->create([
            'name' => ['vi' => 'Đồ gia dụng', 'en' => 'Home appliances'],
        ]);

        $this->assertSame('do-gia-dung', $category->slug);

        $category->update([
            'name' => ['vi' => 'Thiết bị gia đình', 'en' => 'Household devices'],
        ]);

        $this->assertSame('do-gia-dung', $category->fresh()->slug);
    }

    public function test_duplicate_slug_sources_receive_a_unique_suffix(): void
    {
        $first = Category::factory()->create([
            'name' => ['vi' => 'Đồ gia dụng', 'en' => 'Home appliances'],
        ]);
        $second = Category::factory()->create([
            'name' => ['vi' => 'Đồ gia dụng', 'en' => 'Home appliances duplicate'],
        ]);

        $this->assertSame('do-gia-dung', $first->slug);
        $this->assertSame('do-gia-dung-2', $second->slug);
    }

    public function test_directory_uses_search_fallback_when_slug_is_missing(): void
    {
        $category = Category::factory()->create([
            'name' => ['vi' => 'Chưa có slug', 'en' => 'Missing slug'],
            'is_active' => true,
        ]);

        $category->forceFill(['slug' => null])->saveQuietly();

        $this->get('/danh-muc')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Home/Categories/Index')
                ->where('categories.0.url', '/search?category_ids[]='.$category->category_id));
    }

    public function test_search_page_still_uses_the_shared_catalog_query(): void
    {
        $category = Category::factory()->create([
            'name' => ['vi' => 'Sách', 'en' => 'Books'],
            'is_active' => true,
        ]);

        $this->productIn($category);

        $this->get('/search')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Home/Search')
                ->where('products.total', 1));
    }

    private function productIn(Category $category, ?Brand $brand = null): Product
    {
        $product = Product::factory()->create([
            'category_id' => $category->category_id,
            'brand_id' => $brand?->brand_id,
            'is_active' => true,
        ]);

        ProductVariant::factory()->create([
            'product_id' => $product->product_id,
            'price' => 250000,
            'discount_price' => null,
            'stock_quantity' => 10,
        ]);

        return $product;
    }
}
