<?php
namespace App\Filament\Resources;

use App\Filament\Support\Fields;
use App\Models\Brand;
use Filament\Forms\Components as F;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Tables\Columns as T;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class BrandResource extends AdminResource
{
    protected static ?string $model = Brand::class;
    protected static ?string $navigationIcon = 'heroicon-o-building-storefront';
    protected static ?string $navigationGroup = 'Danh mục';
    protected static ?string $modelLabel = 'Thương hiệu';
    protected static ?string $pluralModelLabel = 'Thương hiệu';
    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Fields::name(), Fields::slug(),
            Fields::image('logo_path', 'Logo', 'brands'),
            F\TextInput::make('country')->label('Quốc gia')->maxLength(80),
            F\Textarea::make('description')->label('Mô tả')->columnSpanFull(),
            F\Toggle::make('is_active')->label('Đang hoạt động')->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            T\TextColumn::make('name')->label('Tên')->searchable()->sortable(),
            T\TextColumn::make('country')->label('Quốc gia')->searchable(),
            T\TextColumn::make('products_count')->counts('products')->label('Sản phẩm'),
            T\IconColumn::make('is_active')->label('Hoạt động')->boolean(),
        ])->filters([\Filament\Tables\Filters\TernaryFilter::make('is_active')->label('Hoạt động')])->actions([\Filament\Tables\Actions\EditAction::make()->label('Sửa')->databaseTransaction()])->bulkActions([])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => BrandResource\Pages\ManageBrand::route('/')];
    }

}

