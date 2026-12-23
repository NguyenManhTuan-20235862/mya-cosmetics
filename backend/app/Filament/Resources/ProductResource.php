<?php
namespace App\Filament\Resources;

use App\Filament\Support\{Fields, ProductHighlightFields};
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
        return parent::getEloquentQuery()->with(['brand','category.parent','images'=>fn($q)=>$q->orderBy('sort_order')->orderBy('id')->limit(1)])
            ->withMin(['variants' => fn ($query) => $query->where('is_active', true)], 'price')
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
            \Filament\Schemas\Components\Section::make('Hoàn tất sản phẩm')->description('1. Thông tin → 2. Giá/màu → 3. Ảnh → 4. Nhập hàng → 5. Xem website')
                ->schema([F\Placeholder::make('completion')->hiddenLabel()->content(fn(?Product $record)=>$record ? view('filament.catalog.product-completion',['product'=>self::getEloquentQuery()->findOrFail($record->id)]) : 'Lưu thông tin và phiên bản đầu tiên. Sau đó bạn có thể thêm ảnh, màu khác và nhập hàng.')])->columnSpanFull(),
            \Filament\Schemas\Components\Section::make('Thông tin sản phẩm')->schema([
                Fields::name(length: 255)->disabled(fn()=>\App\Services\StoreOwnedWrites::enabled()), Fields::slug(280),
                F\Select::make('brand_id')->disabled(fn()=>\App\Services\StoreOwnedWrites::enabled())->label('Thương hiệu')->relationship('brand', 'name')->searchable()->preload(),
                F\Select::make('category_id')->disabled(fn()=>\App\Services\StoreOwnedWrites::enabled())->label('Danh mục')->relationship('category', 'name',modifyQueryUsing:fn(\Illuminate\Database\Eloquent\Builder $query)=>$query->with('parent'))
                    ->getOptionLabelFromRecordUsing(fn($record)=>$record->pathLabel())->searchable()->preload(),
                F\Textarea::make('short_desc')->label('Mô tả ngắn')->maxLength(500)->columnSpanFull(),
                F\Textarea::make('description')->label('Mô tả')->rows(6)->columnSpanFull(),
                F\Toggle::make('is_active')->disabled(fn()=>\App\Services\StoreOwnedWrites::enabled())->label('Bật hiển thị sản phẩm')->helperText('Website còn kiểm tra thương hiệu, danh mục và phiên bản. Hết hàng không đồng nghĩa đã tắt hiển thị.')->default(true),
                F\Toggle::make('is_featured')->label('Nổi bật')->default(false),
            ])->columns(2),
            ProductHighlightFields::section(),
            \Filament\Schemas\Components\Section::make('Thông tin bổ sung')->collapsible()->collapsed()->schema([
                F\Textarea::make('how_to_use')->label('Cách sử dụng')->columnSpanFull(),
                F\Textarea::make('ingredients_raw')->label('Thành phần')->columnSpanFull(),
                ProductHighlightFields::additionalAttributes()->columnSpanFull(),
                F\TagsInput::make('skin_types')->label('Loại da phù hợp')->default([])
                    ->nestedRecursiveRules(['string', 'max:80'])->columnSpanFull(),
                F\TextInput::make('origin_country')->label('Xuất xứ')->maxLength(80),
                F\TextInput::make('cosmetic_reg_no')->label('Số công bố')->maxLength(100),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->stackedOnMobile()->columns([
            T\ImageColumn::make('cover')->label('Ảnh')->getStateUsing(fn(Product $record)=>$record->images->first()?->storage_path ? route('admin.media',['path'=>$record->images->first()->storage_path]):null)->imageSize(48),
            T\TextColumn::make('name')->label('Tên')->wrap()->searchable(query: fn ($query, $search) => $query->where(fn ($q) =>
                $q->where('name', 'ilike', "%$search%") ->orWhere('slug', 'ilike', "%$search%")
                    ->orWhereHas('variants', fn ($v) => $v->where('sku', 'ilike', "%$search%"))))->sortable(),
            T\TextColumn::make('brand.name')->label('Thương hiệu')->searchable()->toggleable(isToggledHiddenByDefault: true),
            T\TextColumn::make('category.name')->label('Danh mục')->toggleable(isToggledHiddenByDefault: true),
            T\TextColumn::make('variants_count')->counts('variants')->label('Phiên bản')->toggleable(isToggledHiddenByDefault: true),
            T\TextColumn::make('variants_min_price')->visible(fn()=>!\App\Services\StoreOwnedWrites::enabled())->label('Giá từ')->money('VND'),
            T\TextColumn::make('variants_max_price')->visible(fn()=>!\App\Services\StoreOwnedWrites::enabled())->label('Giá đến')->money('VND')->toggleable(isToggledHiddenByDefault: true),
            T\TextColumn::make('sellable_stock')->visible(fn()=>!\App\Services\StoreOwnedWrites::enabled())->label('Tồn còn hạn')->sortable(),
            T\TextColumn::make('reviewStats.rating_avg')->label('Sao đã duyệt')->placeholder('Chưa có')->toggleable(isToggledHiddenByDefault:true),
            T\TextColumn::make('reviewStats.rating_count')->label('Số đánh giá')->placeholder('0')->toggleable(isToggledHiddenByDefault:true),
            T\TextColumn::make('storefront_status')->visible(fn()=>!\App\Services\StoreOwnedWrites::enabled())->label('Trên website')->wrap()->getStateUsing(fn(Product $record)=>self::storefrontStatus($record)),
            T\IconColumn::make('is_active')->visible(fn()=>!\App\Services\StoreOwnedWrites::enabled())->label('Hoạt động')->boolean()->toggleable(isToggledHiddenByDefault: true),
            T\IconColumn::make('is_featured')->label('Nổi bật')->boolean()->toggleable(isToggledHiddenByDefault: true),
        ])->filters([
            \Filament\Tables\Filters\SelectFilter::make('brand')->label('Thương hiệu')->relationship('brand', 'name')->searchable()->preload(),
            \Filament\Tables\Filters\SelectFilter::make('category')->label('Danh mục')->relationship('category', 'name')->searchable()->preload(),
            \Filament\Tables\Filters\TernaryFilter::make('is_active')->visible(fn()=>!\App\Services\StoreOwnedWrites::enabled())->label('Hoạt động'),
            \Filament\Tables\Filters\TernaryFilter::make('is_featured')->label('Nổi bật'),
            \Filament\Tables\Filters\SelectFilter::make('skin_type')->label('Loại da')->options(fn () =>
                Product::selectRaw('DISTINCT unnest(skin_types) AS skin_type')->orderBy('skin_type')->limit(100)->pluck('skin_type', 'skin_type')
                    ->map(fn ($value) => ['combination' => 'Da hỗn hợp', 'dry' => 'Da khô', 'normal' => 'Da thường', 'oily' => 'Da dầu', 'sensitive' => 'Da nhạy cảm'][$value] ?? $value)->all())
                ->query(fn ($query, array $data) => $query->when($data['value'] ?? null, fn ($q, $value) => $q->whereRaw('? = ANY(skin_types)', [$value]))),
            \Filament\Tables\Filters\Filter::make('in_stock')->label('Còn lô hàng dùng được')->query(fn ($query) => $query->whereHas('variants', fn ($v) => $v->where('is_active', true)->whereHas('batches', fn ($b) => \App\Services\InventoryAlerts::available($b)))),
        ])->recordUrl(null)->recordAction(null)
            ->recordActions([\Filament\Actions\ViewAction::make()->label('Xem')->button()->extraAttributes(['style' => 'min-height:44px'])->url(fn (Product $record) => self::getUrl('view', ['record' => $record])), \Filament\Actions\EditAction::make()->label('Sửa')->button()->extraAttributes(['style' => 'min-height:44px'])])
            ->toolbarActions([])->defaultSort('created_at', 'desc');
    }

    public static function storefrontStatus(Product $product): string
    {
        if(!$product->is_active)return 'Đã tắt hiển thị';
        if($product->brand && !$product->brand->is_active)return 'Thương hiệu đã tắt';
        $category=$product->category;
        if($category && (!$category->is_active || ($category->parent_id && (!$category->parent || !$category->parent->is_active || $category->parent->parent_id))))return 'Danh mục đã tắt/không hợp lệ';
        if($product->variants_min_price===null)return 'Thiếu phiên bản hoạt động';
        return (int)$product->sellable_stock>0 ? 'Hiển thị · còn hàng':'Hiển thị · hết hàng';
    }

    public static function getRelations(): array
    {
        return [ProductResource\RelationManagers\VariantsRelationManager::class, ProductResource\RelationManagers\ImagesRelationManager::class, ProductResource\RelationManagers\UsageImagesRelationManager::class];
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

