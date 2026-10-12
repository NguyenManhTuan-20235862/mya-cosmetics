<?php
namespace App\Filament\Resources;

use App\Filament\Support\Fields;
use App\Models\Banner;
use Filament\Forms\Components as F;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns as T;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class BannerResource extends AdminResource
{
    protected static ?string $model = Banner::class;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-photo';
    protected static \UnitEnum|string|null $navigationGroup = 'Nội dung';
    protected static ?string $modelLabel = 'Banner';
    protected static ?string $pluralModelLabel = 'Banner';
    protected static ?int $navigationSort = 1;

    public static function form(Schema $form): Schema
    {
        return $form->components([
            F\TextInput::make('title')->label('Tiêu đề')->maxLength(200),
            Fields::image('image_path', 'Ảnh banner', 'banners')->required(),
            F\TextInput::make('link_url')->label('Link đích')->url()->maxLength(2000),
            F\TextInput::make('position')->label('Vị trí')->default('home_hero')->maxLength(40)->required(),
            F\TextInput::make('sort_order')->label('Thứ tự')->integer()->minValue(0)->maxValue(2147483647)->default(0)->required(),
            F\DateTimePicker::make('starts_at')->label('Bắt đầu'),
            F\DateTimePicker::make('ends_at')->label('Kết thúc')
                ->rules(fn (Get $get) => filled($get('starts_at')) ? ['after_or_equal:' . $get('starts_at')] : []),
            F\Toggle::make('is_active')->label('Đang hoạt động')->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            T\TextColumn::make('title')->label('Tiêu đề')->searchable(),
            T\TextColumn::make('position')->label('Vị trí')->searchable(),
            T\TextColumn::make('sort_order')->label('Thứ tự')->sortable(),
            T\IconColumn::make('is_active')->label('Hoạt động')->boolean(),
        ])->filters([\Filament\Tables\Filters\TernaryFilter::make('is_active')->label('Hoạt động')])
            ->recordActions([\Filament\Actions\ViewAction::make()->label('Xem banner'), \Filament\Actions\EditAction::make()->label('Sửa')->databaseTransaction()])->toolbarActions([])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => BannerResource\Pages\ManageBanner::route('/')];
    }

}

