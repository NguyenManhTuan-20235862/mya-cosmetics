<?php
namespace App\Filament\Resources\ProductResource\RelationManagers;

use App\Filament\Support\VariantFields;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns as T;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class VariantsRelationManager extends RelationManager
{
    protected static string $relationship = 'variants';
    protected static ?string $title = 'Phiên bản / SKU';
    protected static ?string $modelLabel = 'phiên bản';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool { return auth()->user()?->isAdmin() ?? false; }
    protected function can(string $action, ?Model $record = null): bool
    {
        return (auth()->user()?->isAdmin() ?? false) && in_array($action, ['viewAny', 'view', 'create', 'update'], true);
    }

    public function form(Form $form): Form { return $form->schema(VariantFields::schema())->columns(2); }
    public function table(Table $table): Table
    {
        return $table->recordTitleAttribute('sku')->columns([
            T\TextColumn::make('sku')->label('SKU')->searchable(),
            T\TextColumn::make('name')->label('Phiên bản'),
            T\TextColumn::make('price')->label('Giá bán')->money('VND'),
            T\TextColumn::make('batches_sum_quantity')->sum('batches', 'quantity')->label('Tồn kho'),
            T\IconColumn::make('is_active')->label('Hoạt động')->boolean(),
        ])->headerActions([\Filament\Tables\Actions\CreateAction::make()->label('Thêm phiên bản')->databaseTransaction()])
            ->actions([\Filament\Tables\Actions\EditAction::make()->label('Sửa')->databaseTransaction()])->bulkActions([]);
    }
}

