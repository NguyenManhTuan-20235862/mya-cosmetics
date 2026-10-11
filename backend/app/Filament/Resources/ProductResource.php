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
            T\TextColumn::make('name')->label('Tên')->searchable()->sortable(),
            T\TextColumn::make('brand.name')->label('Thương hiệu')->searchable(),
            T\TextColumn::make('category.name')->label('Danh mục'),
            T\TextColumn::make('variants_count')->counts('variants')->label('Phiên bản'),
            T\IconColumn::make('is_active')->label('Hoạt động')->boolean(),
            T\IconColumn::make('is_featured')->label('Nổi bật')->boolean(),
        ])->filters([
            \Filament\Tables\Filters\SelectFilter::make('brand')->label('Thương hiệu')->relationship('brand', 'name')->searchable()->preload(),
            \Filament\Tables\Filters\SelectFilter::make('category')->label('Danh mục')->relationship('category', 'name')->searchable()->preload(),
            \Filament\Tables\Filters\TernaryFilter::make('is_active')->label('Hoạt động'),
        ])->recordActions([\Filament\Actions\EditAction::make()->label('Sửa')])->toolbarActions([])->defaultSort('created_at', 'desc');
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
        ];
    }
}

