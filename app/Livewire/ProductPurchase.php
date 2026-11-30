<?php

namespace App\Livewire;

use App\Models\Product;
use App\Services\CartService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ProductPurchase extends Component
{
    #[Locked]
    public int $productId;

    public string $size = '';

    public string $color = '';

    public int $quantity = 1;

    public function mount(int $productId): void
    {
        $this->productId = $productId;
        $variants = Product::published()->with('variants')->findOrFail($productId)->variants;
        if ($variants->pluck('color')->unique()->count() === 1) {
            $this->color = (string) $variants->first()->color;
        }
        if ($variants->pluck('size')->unique()->count() === 1) {
            $this->size = (string) $variants->first()->size;
        }
    }

    public function increment(): void
    {
        $this->quantity = min(99, $this->quantity + 1);
    }

    public function decrement(): void
    {
        $this->quantity = max(1, $this->quantity - 1);
    }

    public function add(): void
    {
        if ($this->addToCart()) {
            session()->flash('added', __('Added to your bag.'));
        }
    }

    public function buyNow(): void
    {
        if ($this->addToCart()) {
            $this->redirectRoute('checkout');
        }
    }

    private function addToCart(): bool
    {
        $this->validate(['size' => 'required|string', 'color' => 'required|string', 'quantity' => 'required|integer|min:1|max:99']);
        $product = Product::published()->findOrFail($this->productId);
        $v = $product->variants()->where('size', $this->size)->where('color', $this->color)->first();
        if (! $v) {
            $this->addError('size', __('This combination is unavailable.'));

            return false;
        }
        $service = app(CartService::class);
        $cart = $service->current();
        $service->add($cart, $v->id, $this->quantity);
        session()->forget('checkout_key');

        return true;
    }

    public function render(): View
    {
        $product = Product::published()->with('variants.media')->findOrFail($this->productId);
        $variant = $product->variants->first(fn ($v) => $v->size === $this->size && $v->color === $this->color);

        return view('livewire.product-purchase', compact('product', 'variant'));
    }
}
