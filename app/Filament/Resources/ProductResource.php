<?php

namespace App\Filament\Resources;

use App\Models\Category;
use App\Models\Media;
use App\Models\Product;
use App\Services\ProductQuickAddService;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ProductResource extends CommerceResource
{
    protected static bool $isDiscovered = true;

    protected static ?string $model = Product::class;

    public static function fields(): array
    {
        return [
            Section::make('Product identity')->description('Create the product first, then add its sizes, colors and stock in Variants.')->schema([
                TextInput::make('name')->label('Name (English)')->required()->maxLength(255)->live(onBlur: true)->afterStateUpdated(function (Set $set, Get $get, ?string $state, string $operation) {
                    if ($operation === 'create' || blank($get('slug'))) {
                        $set('slug', Str::slug((string) $state));
                    }
                }),
                TextInput::make('name_bn')->label('Name (Bangla)')->maxLength(255),
                TextInput::make('slug')->helperText('Made from the name automatically. It is the product web address.')->required()->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->unique(ignoreRecord: true)->maxLength(255),
                Select::make('category_id')->label('Category')->relationship('category', 'name')->required()->searchable()->preload(),
                Select::make('brand_id')->label('Brand')->relationship('brand', 'name')->searchable()->preload(),
                Select::make('status')->options(['draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived'])->default('draft')->required(),
                Toggle::make('featured')->label('Show in homepage favourites')->default(false),
            ])->columns(2)->columnSpanFull(),
            Section::make('Fabric, origin & badge')->description('Shown on product cards and pages. Bangla fields fall back to English when empty.')->schema([
                TextInput::make('fabric')->label('Fabric (English)')->maxLength(255),
                TextInput::make('fabric_bn')->label('Fabric (Bangla)')->maxLength(255),
                TextInput::make('origin')->label('Made in (English)')->maxLength(255),
                TextInput::make('origin_bn')->label('Made in (Bangla)')->maxLength(255),
                TextInput::make('badge')->label('Badge (English)')->helperText('e.g. Eid Special, Handloom, New')->maxLength(60),
                TextInput::make('badge_bn')->label('Badge (Bangla)')->maxLength(60),
            ])->columns(2)->columnSpanFull(),
            Section::make('Descriptions & fit')->description('Bangla fields fall back to English when empty. Body content is plain text.')->schema([
                Textarea::make('description')->label('Description (English)')->rows(4)->required()->maxLength(10000),
                Textarea::make('description_bn')->label('Description (Bangla)')->rows(4)->maxLength(10000),
                Textarea::make('care')->label('Care (English)')->rows(3)->maxLength(5000),
                Textarea::make('care_bn')->label('Care (Bangla)')->rows(3)->maxLength(5000),
                Textarea::make('size_guide')->label('Size guide (English)')->rows(3)->maxLength(5000),
                Textarea::make('size_guide_bn')->label('Size guide (Bangla)')->rows(3)->maxLength(5000),
            ])->columns(2)->columnSpanFull(),
            Section::make('Photography & discovery')->schema([
                Select::make('media')->relationship('media', 'alt')->multiple()->searchable()->preload()->label('Gallery images')->helperText('Upload images in Media first.')->columnSpanFull(),
                Select::make('collections')->relationship('collections', 'name')->multiple()->searchable()->preload(),
                Select::make('tags')->relationship('tags', 'name')->multiple()->searchable()->preload(),
                TextInput::make('seo_title')->label('SEO title')->maxLength(255),
                Textarea::make('seo_description')->label('SEO description')->maxLength(320),
            ])->columns(2)->columnSpanFull(),
        ];
    }

    /**
     * One-page product creation: details, photos, price, colours, sizes and opening stock together.
     */
    public static function headerActions(): array
    {
        $quickAdd = Action::make('quickAdd')->label('Quick add product')->modalHeading('Add a product')->modalDescription('Fill this one form and the product, its photos, size and colour options and stock are created together.')->modalWidth('4xl')->stickyModalHeader()->stickyModalFooter()->modalSubmitActionLabel('Create product')->successNotificationTitle('Product created')
            ->authorize(fn () => Gate::allows('create', Product::class) && Gate::allows('create', Media::class))
            ->schema([
                Section::make('1. Product')->schema([
                    TextInput::make('name')->label('Name (English)')->placeholder('Cotton Sari, Sky Blue')->required()->maxLength(255),
                    TextInput::make('name_bn')->label('Name (Bangla)')->placeholder('সুতির শাড়ি (আকাশি)')->maxLength(255),
                    Select::make('category_id')->label('Category')->options(fn () => Category::orderBy('name')->pluck('name', 'id')->all())->required()->searchable(),
                    Select::make('status')->options(['published' => 'Published (visible in shop)', 'draft' => 'Draft (hidden)'])->default('published')->required(),
                    Textarea::make('description')->label('Description (English)')->rows(3)->required()->maxLength(10000),
                    Textarea::make('description_bn')->label('Description (Bangla)')->rows(3)->maxLength(10000),
                ])->columns(2)->columnSpanFull(),
                Section::make('2. Photos')->description('The first photo is the main one. You can add more later from Edit.')->schema([
                    FileUpload::make('photos')->label('Product photos')->image()->multiple()->maxFiles(6)->reorderable()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(5120)->helperText('JPEG, PNG or WebP, up to 5 MB each.')->storeFiles(false)->columnSpanFull(),
                ])->columnSpanFull(),
                Section::make('3. Price (taka)')->schema([
                    TextInput::make('price')->label('Regular price (BDT)')->numeric()->minValue(1)->maxValue(1000000)->required()->placeholder('1450'),
                    TextInput::make('sale_price')->label('Sale price (BDT, optional)')->numeric()->minValue(1)->lte('price')->nullable()->placeholder('1290'),
                ])->columns(2)->columnSpanFull(),
                Section::make('4. Colours, sizes and stock')->description('Type a value and press Enter. One option is created for every colour and size combination. Leave blank for a single-option product.')->schema([
                    TagsInput::make('colors')->label('Colours')->splitKeys(['Tab', ','])->helperText('Type one colour and press Enter or comma. Add each colour separately.')->placeholder('Red, Blue, Teal')->suggestions(['Red', 'Maroon', 'Green', 'Teal', 'Blue', 'Navy', 'Sky blue', 'White', 'Off white', 'Black', 'Yellow', 'Pink', 'Purple', 'Brown', 'Orange']),
                    TagsInput::make('sizes')->label('Sizes')->splitKeys(['Tab', ','])->helperText('Type one size and press Enter or comma.')->placeholder('S, M, L, XL')->suggestions(['Free size', 'S', 'M', 'L', 'XL', 'XXL', '38', '40', '42', '44']),
                    TextInput::make('stock')->label('Stock for each option')->integer()->minValue(0)->maxValue(100000)->default(10)->required()->helperText('Units available for every colour and size. You can change them later with Adjust stock.'),
                    Toggle::make('featured')->label('Show in homepage favourites')->default(false),
                ])->columns(2)->columnSpanFull(),
            ])
            ->action(function (array $data) {
                Gate::authorize('create', Product::class);
                $data['price'] = Money::fromTaka($data['price']);
                $data['sale_price'] = Money::fromTaka($data['sale_price'] ?? null);
                app(ProductQuickAddService::class)->create($data, auth()->id());
            });

        return [$quickAdd, ...array_map(fn ($action) => $action->label('Advanced: new product')->color('gray'), parent::headerActions())];
    }

    /**
     * Row action to add more colours and sizes to a product that already exists.
     *
     * @return array<int, Action>
     */
    public static function extraRecordActions(): array
    {
        return [Action::make('addOptions')->label('Add colours / sizes')->modalHeading('Add colours and sizes')->modalDescription('Only combinations that do not exist yet are created. Existing options keep their price and stock.')->successNotificationTitle('Options added')->stickyModalHeader()->stickyModalFooter()->authorize('update')
            ->fillForm(function (Product $record): array {
                $first = $record->variants()->orderBy('id')->first();

                return ['price' => Money::toTaka($first?->price), 'sale_price' => Money::toTaka($first?->sale_price), 'stock' => 10];
            })
            ->schema([
                TagsInput::make('colors')->label('Colours')->splitKeys(['Tab', ','])->placeholder('Red, Blue, Teal')->helperText('Type one colour and press Enter or comma.'),
                TagsInput::make('sizes')->label('Sizes')->splitKeys(['Tab', ','])->placeholder('S, M, L, XL')->helperText('Type one size and press Enter or comma.'),
                TextInput::make('price')->label('Regular price (BDT)')->numeric()->minValue(1)->maxValue(1000000)->required(),
                TextInput::make('sale_price')->label('Sale price (BDT, optional)')->numeric()->minValue(1)->lte('price')->nullable(),
                TextInput::make('stock')->label('Stock for each new option')->integer()->minValue(0)->maxValue(100000)->default(10)->required(),
            ])
            ->action(function (Product $record, array $data) {
                Gate::authorize('update', $record);
                app(ProductQuickAddService::class)->addOptions($record, (array) ($data['colors'] ?? []), (array) ($data['sizes'] ?? []), (int) Money::fromTaka($data['price']), Money::fromTaka($data['sale_price'] ?? null), (int) $data['stock'], auth()->id());
            })];
    }

    public static function columns(): array
    {
        return ['id', 'name', 'category.name', 'status'];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageProductRecords::route('/')];
    }
}
