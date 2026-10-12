<?php
namespace App\Filament\Resources;

use App\Filament\Support\Fields;
use App\Models\Category;
use Filament\Forms\Components as F;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns as T;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CategoryResource extends AdminResource
{
    protected static ?string $model = Category::class;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-folder';
    protected static \UnitEnum|string|null $navigationGroup = 'Danh mục';
    protected static ?string $modelLabel = 'Danh mục sản phẩm';
    protected static ?string $pluralModelLabel = 'Danh mục sản phẩm';
    protected static ?int $navigationSort = 2;

    public static function form(Schema $form): Schema
    {
        return $form->components([
            Fields::name(), Fields::slug(),
            F\Select::make('parent_id')->label('Danh mục cha')->relationship('parent', 'name',
                modifyQueryUsing: fn (Builder $query, ?Model $record) => $query->when($record, fn (Builder $q) => $q->whereKeyNot($record->getKey())))
                ->searchable()->preload()->rules(fn (?Model $record) => [
                    function (string $attribute, $value, \Closure $fail) use ($record) {
                        $seen = $record ? [(string) $record->getKey()] : [];
                        while ($value !== null) {
                            if (in_array((string) $value, $seen, true)) { $fail('Danh mục cha tạo thành vòng lặp.'); return; }
                            $seen[] = (string) $value;
                            $value = Category::query()->whereKey($value)->value('parent_id');
                        }
                    },
                ]),
            F\TextInput::make('sort_order')->label('Thứ tự')->integer()->minValue(0)->maxValue(2147483647)->default(0)->required(),
            F\Toggle::make('is_active')->label('Đang hoạt động')->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            T\TextColumn::make('name')->label('Tên')->searchable()->sortable(),
            T\TextColumn::make('parent.name')->label('Danh mục cha'),
            T\TextColumn::make('path_label')->label('Đường dẫn cây')->getStateUsing(fn ($record) => $record->pathLabel()),
            T\TextColumn::make('products_count')->counts('products')->label('Sản phẩm'),
            T\TextColumn::make('sort_order')->label('Thứ tự')->sortable(),
            T\IconColumn::make('is_active')->label('Hoạt động')->boolean(),
        ])->filters([\Filament\Tables\Filters\TernaryFilter::make('is_active')->label('Hoạt động')])->recordActions([\Filament\Actions\ViewAction::make()->label('Xem'), \Filament\Actions\EditAction::make()->label('Sửa')->databaseTransaction()])->toolbarActions([])
            ->defaultSort('sort_order', 'asc');
    }

    public static function getPages(): array
    {
        return ['index' => CategoryResource\Pages\ManageCategory::route('/')];
    }

}

