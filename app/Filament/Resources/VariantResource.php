<?php

namespace App\Filament\Resources;

use App\Models\Variant;
use App\Support\Money;
use App\Support\Sku;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

class VariantResource extends CommerceResource
{
    protected static bool $isDiscovered = true;

    protected static ?string $model = Variant::class;

    public static function fields(): array
    {
        return [
            Section::make('Variant identity')->description('Each product / size / color combination and SKU must be unique.')->schema([
                Select::make('product_id')->label('Product')->relationship('product', 'name')->required()->searchable()->preload()->live()->afterStateUpdated(fn (Get $get, Set $set, string $operation) => static::fillSku($get, $set, $operation)),
                TextInput::make('sku')->label('SKU')->helperText('Filled in automatically from the product, colour and size. You can change it.')->required(fn (string $operation) => $operation === 'edit')->unique(ignoreRecord: true)->maxLength(255),
                TextInput::make('size')->required()->maxLength(30)->live(onBlur: true)->afterStateUpdated(fn (Get $get, Set $set, string $operation) => static::fillSku($get, $set, $operation)),
                TextInput::make('color')->required()->maxLength(50)->live(onBlur: true)->afterStateUpdated(fn (Get $get, Set $set, string $operation) => static::fillSku($get, $set, $operation)),
            ])->columns(2)->columnSpanFull(),
            Section::make('Pricing & inventory')->description('Use Adjust stock from the variant list to receive or remove units. Reserved units are managed by checkout.')->schema([
                TextInput::make('price')->label('Regular price (BDT)')->helperText('In taka, for example 2190. Decimals are rounded to the nearest taka.')->numeric()->minValue(1)->maxValue(1000000)->required()->formatStateUsing(fn ($state) => Money::toTaka($state))->dehydrateStateUsing(fn ($state) => Money::fromTaka($state)),
                TextInput::make('sale_price')->label('Sale price (BDT)')->helperText('In taka. Leave empty for no discount. Must not be higher than the regular price.')->numeric()->minValue(1)->lte('price')->nullable()->formatStateUsing(fn ($state) => Money::toTaka($state))->dehydrateStateUsing(fn ($state) => Money::fromTaka($state)),
                TextInput::make('low_stock_threshold')->label('Low-stock alert (available units)')->integer()->minValue(0)->default(5)->required(),
                Select::make('media_id')->label('Variant image')->relationship('media', 'alt')->searchable()->preload(),
            ])->columns(2)->columnSpanFull(),
        ];
    }

    /**
     * Suggest a SKU while creating a variant, unless the person typed their own.
     */
    protected static function fillSku(Get $get, Set $set, string $operation): void
    {
        $current = (string) $get('sku');
        if ($operation !== 'create' || ($current !== '' && ! str_starts_with($current, 'MB-')) || ! $get('product_id')) {
            return;
        }
        $set('sku', Sku::generate((int) $get('product_id'), $get('color'), $get('size')));
    }

    public static function columns(): array
    {
        return ['id', 'sku', 'product.name', 'size', 'color', 'price', 'stock', 'reserved'];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageVariantRecords::route('/')];
    }
}
