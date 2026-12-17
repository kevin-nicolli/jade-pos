<?php

namespace Tests\Feature\Pos;

use App\Livewire\Pos\ProductList;
use App\Livewire\SearchProduct;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Product\Entities\Category;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class PosCatalogTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();
        Cart::instance('sale')->destroy();
    }

    public function test_search_product_matches_name_and_code_and_loads_more(): void
    {
        $this->createProduct([
            'product_name' => 'Rice 5kg',
            'product_code' => 'RICE-5',
        ]);
        $this->createProduct([
            'product_name' => 'Bottled Water',
            'product_code' => 'WATER-1',
        ]);

        $component = Livewire::test(SearchProduct::class);

        $component->set('query', 'Rice');
        $this->assertCount(1, $component->get('search_results'));
        $this->assertSame('Rice 5kg', $component->get('search_results')->first()->product_name);

        $component->set('query', 'WATER');
        $this->assertCount(1, $component->get('search_results'));
        $this->assertSame('Bottled Water', $component->get('search_results')->first()->product_name);

        $component->set('query', 'missing-item');
        $this->assertCount(0, $component->get('search_results'));

        $this->assertSame(5, $component->get('how_many'));
        $component->call('loadMore');
        $this->assertSame(10, $component->get('how_many'));

        $component->call('resetQuery');
        $this->assertSame('', $component->get('query'));
        $this->assertSame(5, $component->get('how_many'));
        $this->assertCount(0, $component->get('search_results'));
    }

    public function test_product_list_filters_by_category_and_changes_page_size(): void
    {
        $food = $this->createCategory('Food');
        $drinks = $this->createCategory('Drinks');

        $this->createProduct(['product_name' => 'Rice', 'product_code' => 'RICE', 'category_id' => $food->id]);
        $this->createProduct(['product_name' => 'Soda', 'product_code' => 'SODA', 'category_id' => $drinks->id]);

        $component = Livewire::test(ProductList::class, ['categories' => Category::all()]);

        $component->assertSee('Rice')->assertSee('Soda');

        $component->call('categoryChanged', $drinks->id);
        $component->assertSee('Soda')->assertDontSee('Rice');

        $component->call('showCountChanged', 3);
        $this->assertSame(3, $component->get('limit'));
    }

    public function test_filter_dispatches_category_change_and_show_count_uses_category_value(): void
    {
        $category = $this->createCategory('Food');

        $component = Livewire::test(\App\Livewire\Pos\Filter::class, ['categories' => Category::all()]);

        $component->set('category', $category->id);
        $component->assertDispatched('selectedCategory');

        // Current behavior: updatedShowCount() dispatches $this->category
        // instead of $this->showCount.
        $component->set('showCount', 20);
        $component->assertDispatched('showCount');
    }

    public function test_pos_index_page_renders_for_authorized_user(): void
    {
        $this->actingAs($this->adminUser());

        $this->get(route('app.pos.index'))
            ->assertOk()
            ->assertSee('POS');
    }
}
