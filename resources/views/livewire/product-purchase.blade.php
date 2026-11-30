@php
$colors = $product->variants->pluck('color')->unique()->values();
$sizes = $product->variants->pluck('size')->unique()->values();
$inStock = fn ($c, $s) => $product->variants->contains(fn ($v) => ($c === '' || $v->color === $c) && ($s === '' || $v->size === $s) && $v->available() > 0);
$minPrice = (int) $product->variants->min(fn ($v) => $v->price());
$saving = $variant && $variant->sale_price ? $variant->price - $variant->sale_price : 0;
@endphp
<div class="purchase">
<div class="price-block"><div class="price large-price">{{ \App\Support\Money::format($variant?->price() ?? $minPrice) }} @if($variant?->sale_price)<del>{{ \App\Support\Money::format($variant->price) }}</del>@endif</div>@if($saving>0)<span class="save-pill">{{ __('You save') }} {{ \App\Support\Money::format($saving) }}</span>@endif</div>
<form wire:submit="add">
<fieldset class="opt-group"><legend>{{ __('Color') }}@if($color)<strong>: {{ $color }}</strong>@endif</legend><div class="opt-list" role="radiogroup" aria-label="{{ __('Color') }}">@foreach($colors as $c)@php $hex = \App\Support\Swatch::hex($c); @endphp<label class="opt opt-color {{ $color === $c ? 'selected' : '' }} {{ $inStock($c, $size) ? '' : 'unavailable' }}"><input type="radio" class="sr-only" name="color" value="{{ $c }}" wire:model.live="color" aria-label="{{ $c }}"><i class="dot" @if($hex)style="background:{{ $hex }}"@endif></i><span>{{ $c }}</span></label>@endforeach</div></fieldset>
<fieldset class="opt-group"><legend>{{ __('Size') }}@if($size)<strong>: {{ $size }}</strong>@endif</legend><div class="opt-list" role="radiogroup" aria-label="{{ __('Size') }}">@foreach($sizes as $s)<label class="opt opt-size {{ $size === $s ? 'selected' : '' }} {{ $inStock($color, $s) ? '' : 'unavailable' }}"><input type="radio" class="sr-only" name="size" value="{{ $s }}" wire:model.live="size" aria-label="{{ $s }}"><span>{{ $s }}</span></label>@endforeach</div></fieldset>
@if($product->localized('size_guide'))<a class="text-link size-guide-link" href="#size-guide" onclick="document.getElementById('size-guide')?.setAttribute('open','')">{{ __('Size guide') }}</a>@endif
<div class="qty-row"><span class="qty-label">{{ __('Quantity') }}</span><div class="qty-stepper"><button type="button" wire:click="decrement" aria-label="{{ __('Decrease quantity') }}" @disabled($quantity<=1)>−</button><input type="number" min="1" max="99" wire:model="quantity" aria-label="{{ __('Quantity') }}"><button type="button" wire:click="increment" aria-label="{{ __('Increase quantity') }}">+</button></div></div>
<p class="availability {{ $variant && $variant->available()>0 ? 'in-stock' : '' }}" aria-live="polite">@if($variant){{ $variant->available()>0 ? ($variant->available()<=5 ? __('Only :count left', ['count'=>(app()->getLocale()==='bn' ? \App\Support\Money::digits($variant->available()) : $variant->available())]) : __('Available').': '.$variant->available()) : __('Sold out') }}@else{{ __('Choose your size and color to check availability.') }}@endif</p>
@foreach($errors->all() as $error)<p class="error" role="alert">{{ $error }}</p>@endforeach
<button class="button full" wire:loading.attr="disabled" @disabled($variant && $variant->available()===0)><span wire:loading.remove wire:target="add">{{ __('Add to bag') }}</span><span wire:loading wire:target="add">{{ __('Adding…') }}</span></button></form>
@if(session('added'))<p class="notice" role="status">{{ session('added') }} <a href="{{ route('bag') }}">{{ __('View bag') }}</a></p>@endif
<ul class="purchase-trust"><li>{{ __('Cash on delivery') }}</li><li>{{ __('Easy returns') }}</li><li>{{ __('Delivery all over Bangladesh') }}</li></ul></div>
