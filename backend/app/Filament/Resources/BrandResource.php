<?php
namespace App\Filament\Resources;

use App\Filament\Support\Fields;
use App\Models\Brand;
use Filament\Forms\Components as F;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns as T;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class BrandResource extends AdminResource
{
    protected static ?string $model = Brand::class;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-building-storefront';
    protected static \UnitEnum|string|null $navigationGroup = 'Danh mục';
    protected static ?string $modelLabel = 'Thương hiệu';
    protected static ?string $pluralModelLabel = 'Thương hiệu';
    protected static ?int $navigationSort = 1;

    public static function form(Schema $form): Schema
    {
        return $form->components([
            Fields::name()->disabled(fn()=>\App\Services\StoreOwnedWrites::enabled()), Fields::slug(),
            Fields::image('logo_path', 'Logo', 'brands'),
            F\TextInput::make('country')->disabled(fn()=>\App\Services\StoreOwnedWrites::enabled())->label('Quốc gia')->maxLength(80),
            F\Textarea::make('description')->label('Mô tả')->columnSpanFull(),
            F\Toggle::make('is_active')->disabled(fn()=>\App\Services\StoreOwnedWrites::enabled())->label('Đang hoạt động')->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->stackedOnMobile()->columns([
            T\ImageColumn::make('logo_path')->label('Logo')->getStateUsing(fn ($record) => $record->logo_path ? route('admin.media', ['path' => $record->logo_path]) : null),
            T\TextColumn::make('name')->label('Tên')->wrap()->searchable()->sortable(),
            T\TextColumn::make('country')->label('Quốc gia')->searchable(),
            T\TextColumn::make('products_count')->counts('products')->label('Sản phẩm'),
            T\IconColumn::make('is_active')->label('Hoạt động')->boolean(),
        ])->recordAction(null)->recordUrl(null)->filters([\Filament\Tables\Filters\TernaryFilter::make('is_active')->label('Hoạt động')])->recordActions([\Filament\Actions\ViewAction::make()->label('Xem')->button()->extraAttributes(['style' => 'min-height:44px']), \Filament\Actions\EditAction::make()->label('Sửa')->button()->extraAttributes(['style' => 'min-height:44px'])->databaseTransaction()])->toolbarActions([])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => BrandResource\Pages\ManageBrand::route('/')];
    }

}

