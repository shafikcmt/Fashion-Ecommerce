<?php

namespace Tests\Feature;

use App\Filament\Resources\Pages\ManageProductRecords;
use App\Filament\Resources\Pages\ManageVariantRecords;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Product;
use App\Models\ShippingZone;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Variant;
use App\Services\CheckoutService;
use App\Services\ProductQuickAddService;
use App\Support\Sku;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class QuickAddProductTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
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

    public function test_an_unordered_product_can_be_deleted_with_its_options_and_stock_history(): void
    {
        $category = Category::factory()->create();
        $product = app(ProductQuickAddService::class)->create(['name' => 'Delete me', 'category_id' => $category->id, 'description' => 'x', 'status' => 'published', 'price' => 100000, 'stock' => 4, 'sizes' => ['S', 'M']]);

        Livewire::test(ManageProductRecords::class)->callTableAction('deleteProduct', $product)->assertNotified('Product deleted');

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertSame(0, Variant::where('product_id', $product->id)->count());
        $this->assertSame(0, StockMovement::count());
    }

    public function test_a_product_that_has_been_ordered_cannot_be_deleted(): void
    {
        $category = Category::factory()->create();
        $product = app(ProductQuickAddService::class)->create(['name' => 'Ordered', 'category_id' => $category->id, 'description' => 'x', 'status' => 'published', 'price' => 100000, 'stock' => 4]);
        $variant = $product->variants->first();
        $cart = Cart::create(['token' => (string) Str::uuid()]);
        $cart->items()->create(['variant_id' => $variant->id, 'quantity' => 1]);
        $zone = ShippingZone::create(['name' => 'Dhaka', 'districts' => ['Dhaka'], 'charge' => 8000]);
        app(CheckoutService::class)->place($cart, ['name' => 'Buyer', 'email' => 'buyer@example.test', 'phone' => '01712345678', 'address' => '12 Test Road', 'district' => 'Dhaka', 'shipping_zone_id' => $zone->id, 'payment_method' => 'cod'], (string) Str::uuid());

        Livewire::test(ManageProductRecords::class)->callTableAction('deleteProduct', $product);

        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    public function test_comma_separated_colours_become_separate_options(): void
    {
        $category = Category::factory()->create();
        $product = app(ProductQuickAddService::class)->create(['name' => 'Comma test', 'category_id' => $category->id, 'description' => 'x', 'status' => 'published', 'price' => 100000, 'stock' => 1, 'colors' => ['Red,Purple, Sky blue'], 'sizes' => ['S, M']]);

        $this->assertEqualsCanonicalizing(['Red', 'Purple', 'Sky blue'], $product->variants->pluck('color')->unique()->values()->all());
        $this->assertCount(6, $product->variants);
    }

    public function test_options_can_be_added_to_an_existing_product_without_duplicates(): void
    {
        $category = Category::factory()->create();
        $product = app(ProductQuickAddService::class)->create(['name' => 'Grow', 'category_id' => $category->id, 'description' => 'x', 'status' => 'published', 'price' => 100000, 'stock' => 2, 'colors' => ['Red'], 'sizes' => ['M']]);

        Livewire::test(ManageProductRecords::class)->callTableAction('addOptions', $product, data: ['colors' => ['Red', 'Blue'], 'sizes' => ['M', 'L'], 'price' => '1000', 'stock' => 5])->assertHasNoTableActionErrors()->assertNotified('Options added');

        $this->assertCount(4, $product->fresh()->variants);
        $this->assertSame(2, $product->variants()->where('color', 'Red')->where('size', 'M')->value('stock'));
        $this->assertSame(5, $product->variants()->where('color', 'Blue')->where('size', 'L')->value('stock'));
    }

    public function test_skus_are_generated_readably_and_stay_unique(): void
    {
        $category = Category::factory()->create();
        $product = app(ProductQuickAddService::class)->create(['name' => 'Sku test', 'category_id' => $category->id, 'description' => 'x', 'status' => 'published', 'price' => 100000, 'stock' => 1, 'colors' => ['Sky blue'], 'sizes' => ['M']]);

        $this->assertSame('MB-'.$product->id.'-SKY-BLUE-M', $product->variants->first()->sku);
        $this->assertSame('MB-'.$product->id.'-SKY-BLUE-M-2', Sku::generate($product->id, 'Sky blue', 'M'));
    }

    public function test_a_variant_created_without_a_sku_gets_one_automatically(): void
    {
        $product = Product::factory()->create();
        Livewire::test(ManageVariantRecords::class)->callAction('create', data: ['product_id' => $product->id, 'size' => 'L', 'color' => 'Red', 'price' => '900', 'low_stock_threshold' => 5])->assertHasNoActionErrors();

        $this->assertSame('MB-'.$product->id.'-RED-L', Variant::where('product_id', $product->id)->value('sku'));
    }
}
