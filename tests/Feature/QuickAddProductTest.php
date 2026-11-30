<?php

namespace Tests\Feature;

use App\Filament\Resources\Pages\ManageProductRecords;
use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\ProductQuickAddService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class QuickAddProductTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        Filament::setCurrentPanel('admin');
    }

    public function test_quick_add_creates_the_product_with_a_variant_per_colour_and_size(): void
    {
        $category = Category::factory()->create();
        Livewire::test(ManageProductRecords::class)->callAction('quickAdd', data: [
            'name' => 'Cotton Sari, Sky Blue', 'category_id' => $category->id, 'description' => 'Soft cotton sari.', 'status' => 'published',
            'price' => '1450', 'sale_price' => '1290', 'colors' => ['Sky blue', 'Red'], 'sizes' => ['S', 'M'], 'stock' => 10,
        ])->assertHasNoActionErrors();

        $product = Product::where('slug', 'cotton-sari-sky-blue')->firstOrFail();
        $this->assertSame('published', $product->status);
        $this->assertCount(4, $product->variants);
        $variant = $product->variants->firstWhere(fn ($v) => $v->color === 'Red' && $v->size === 'M');
        $this->assertSame(145000, $variant->price);
        $this->assertSame(129000, $variant->sale_price);
        $this->assertSame(10, $variant->stock);
        $this->assertSame(4, StockMovement::where('reason', 'Opening stock')->count());
        $this->assertSame(1, Product::published()->where('id', $product->id)->count());
    }

    public function test_a_product_without_options_gets_one_default_variant(): void
    {
        $category = Category::factory()->create();
        Livewire::test(ManageProductRecords::class)->callAction('quickAdd', data: [
            'name' => 'Gift card', 'category_id' => $category->id, 'description' => 'Simple.', 'status' => 'draft', 'price' => '500', 'stock' => 3,
        ])->assertHasNoActionErrors();

        $product = Product::where('slug', 'gift-card')->firstOrFail();
        $this->assertCount(1, $product->variants);
        $this->assertSame('Free size', $product->variants->first()->size);
        $this->assertSame('Standard', $product->variants->first()->color);
    }

    public function test_duplicate_names_get_a_unique_slug_and_photos_are_attached(): void
    {
        Storage::fake('public');
        $category = Category::factory()->create();
        $service = app(ProductQuickAddService::class);
        $base = ['name' => 'Panjabi', 'category_id' => $category->id, 'description' => 'x', 'status' => 'published', 'price' => 100000, 'stock' => 0];
        $first = $service->create($base + ['photos' => [UploadedFile::fake()->image('a.jpg', 800, 800), UploadedFile::fake()->image('b.jpg', 800, 800)]]);
        $second = $service->create($base);

        $this->assertSame('panjabi', $first->slug);
        $this->assertSame('panjabi-2', $second->slug);
        $this->assertCount(2, $first->media);
        $this->assertSame('Panjabi', $first->media->first()->alt);
    }

    public function test_too_many_combinations_are_rejected(): void
    {
        $category = Category::factory()->create();
        Livewire::test(ManageProductRecords::class)->callAction('quickAdd', data: [
            'name' => 'Big matrix', 'category_id' => $category->id, 'description' => 'x', 'status' => 'draft', 'price' => '100', 'stock' => 1,
            'colors' => ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j'], 'sizes' => ['1', '2', '3', '4', '5', '6', '7'],
        ]);
        $this->assertSame(0, Product::where('name', 'Big matrix')->count());
    }
}
