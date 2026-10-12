<?php
namespace App\Filament\Resources;

use App\Filament\Support\Fields;
use App\Filament\Support\VariantFields;
use App\Models\Product;
use Filament\Forms\Components as F;
use Filament\Schemas\Schema;
use Filament\Tables\Columns as T;
use Filament\Tables\Table;

class ProductResource extends AdminResource
{
    protected static ?string $model = Product::class;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-sparkles';
    protected static \UnitEnum|string|null $navigationGroup = 'Danh mục';
    protected static ?string $modelLabel = 'Sản phẩm';
    protected static ?string $pluralModelLabel = 'Sản phẩm';
    protected static ?string $recordTitleAttribute = 'name';
    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder {
        return parent::getEloquentQuery()->withMin(['variants' => fn ($query) => $query->where('is_active', true)], 'price')
            ->withMax(['variants' => fn ($query) => $query->where('is_active', true)], 'price')
            ->selectSub(function ($query) {
                $query->from('inventory_batches')->join('product_variants', 'product_variants.id', '=', 'inventory_batches.variant_id')
                    ->whereColumn('product_variants.product_id', 'products.id')->where('product_variants.is_active', true)
                    ->where('expiry_date', '>=', \App\Services\InventoryAlerts::today())->selectRaw('COALESCE(SUM(quantity),0)');
            }, 'sellable_stock');
    }

    public static function form(Schema $form): Schema
    {
        return $form->components([
            \Filament\Schemas\Components\Section::make('Thông tin sản phẩm')->schema([
                Fields::name(length: 255), Fields::slug(280),
                F\Select::make('brand_id')->label('Thương hiệu')->relationship('brand', 'name')->searchable()->preload(),
                F\Select::make('category_id')->label('Danh mục')->relationship('category', 'name')->searchable()->preload(),
                F\Textarea::make('short_desc')->label('Mô tả ngắn')->maxLength(500)->columnSpanFull(),
                F\Textarea::make('description')->label('Mô tả')->rows(6)->columnSpanFull(),
                F\Textarea::make('how_to_use')->label('Cách sử dụng')->columnSpanFull(),
                F\Textarea::make('ingredients_raw')->label('Thành phần')->columnSpanFull(),
                F\KeyValue::make('attributes')->label('Thông số bổ sung')->default([])->columnSpanFull(),
                F\TagsInput::make('skin_types')->label('Loại da phù hợp')->default([])
                    ->nestedRecursiveRules(['string', 'max:80'])->columnSpanFull(),
                F\TextInput::make('origin_country')->label('Xuất xứ')->maxLength(80),
                F\TextInput::make('cosmetic_reg_no')->label('Số công bố')->maxLength(100),
                F\Toggle::make('is_active')->label('Đang hoạt động')->default(true),
                F\Toggle::make('is_featured')->label('Nổi bật')->default(false),
            ])->columns(2),
            \Filament\Schemas\Components\Section::make('Phiên bản đầu tiên')->description('Mỗi sản phẩm có ít nhất một SKU. Có thể thêm phiên bản và ảnh sau khi lưu.')
                ->statePath('initial_variant')->schema(VariantFields::schema())->columns(2)->visibleOn('create'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            T\TextColumn::make('name')->label('Tên')->searchable(query: fn ($query, $search) => $query->where(fn ($q) =>
                $q->where('name', 'ilike', "%$search%") ->orWhere('slug', 'ilike', "%$search%")
                    ->orWhereHas('variants', fn ($v) => $v->where('sku', 'ilike', "%$search%"))))->sortable(),
            T\TextColumn::make('brand.name')->label('Thương hiệu')->searchable(),
            T\TextColumn::make('category.name')->label('Danh mục'),
            T\TextColumn::make('variants_count')->counts('variants')->label('Phiên bản'),
            T\TextColumn::make('variants_min_price')->label('Giá từ')->money('VND'),
            T\TextColumn::make('variants_max_price')->label('Giá đến')->money('VND'),
            T\TextColumn::make('sellable_stock')->label('Tồn còn hạn')->sortable(),
            T\TextColumn::make('reviewStats.rating_avg')->label('Sao đã duyệt')->placeholder('Chưa có'),
            T\TextColumn::make('reviewStats.rating_count')->label('Số đánh giá')->placeholder('0'),
            T\IconColumn::make('is_active')->label('Hoạt động')->boolean(),
            T\IconColumn::make('is_featured')->label('Nổi bật')->boolean(),
        ])->filters([
            \Filament\Tables\Filters\SelectFilter::make('brand')->label('Thương hiệu')->relationship('brand', 'name')->searchable()->preload(),
            \Filament\Tables\Filters\SelectFilter::make('category')->label('Danh mục')->relationship('category', 'name')->searchable()->preload(),
            \Filament\Tables\Filters\TernaryFilter::make('is_active')->label('Hoạt động'),
            \Filament\Tables\Filters\TernaryFilter::make('is_featured')->label('Nổi bật'),
            \Filament\Tables\Filters\SelectFilter::make('skin_type')->label('Loại da')->options(fn () =>
                Product::selectRaw('DISTINCT unnest(skin_types) AS skin_type')->orderBy('skin_type')->limit(100)->pluck('skin_type', 'skin_type')->all())
                ->query(fn ($query, array $data) => $query->when($data['value'] ?? null, fn ($q, $value) => $q->whereRaw('? = ANY(skin_types)', [$value]))),
            \Filament\Tables\Filters\Filter::make('in_stock')->label('Còn lô hàng dùng được')->query(fn ($query) => $query->whereHas('variants', fn ($v) => $v->where('is_active', true)->whereHas('batches', fn ($b) => \App\Services\InventoryAlerts::available($b)))),
        ])->recordUrl(fn (Product $record) => self::getUrl('view', ['record' => $record]))
            ->recordActions([\Filament\Actions\ViewAction::make()->label('Xem')->url(fn (Product $record) => self::getUrl('view', ['record' => $record])), \Filament\Actions\EditAction::make()->label('Sửa')])
            ->toolbarActions([])->defaultSort('created_at', 'desc');
    }

    public static function getRelations(): array
    {
        return [ProductResource\RelationManagers\VariantsRelationManager::class, ProductResource\RelationManagers\ImagesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ProductResource\Pages\ListProducts::route('/'),
            'create' => ProductResource\Pages\CreateProduct::route('/create'),
            'edit' => ProductResource\Pages\EditProduct::route('/{record}/edit'),
            'view' => ProductResource\Pages\ViewProduct::route('/{record}'),
        ];
    }
}

