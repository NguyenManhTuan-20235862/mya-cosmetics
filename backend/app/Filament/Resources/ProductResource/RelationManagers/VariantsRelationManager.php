<?php
namespace App\Filament\Resources\ProductResource\RelationManagers;

use App\Filament\Support\VariantFields;
use Filament\Schemas\Schema;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns as T;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class VariantsRelationManager extends RelationManager
{
    protected static string $relationship = 'variants';
    protected static ?string $title = 'Phiên bản / SKU';
    protected static ?string $modelLabel = 'phiên bản';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool { return auth()->user()?->isBackoffice() ?? false; }
    protected function can(string $action, ?Model $record = null): bool
    {
        return (auth()->user()?->isAdmin() ?? false) && !(\App\Services\StoreOwnedWrites::enabled() && $action === 'create') && in_array($action, ['viewAny', 'view', 'create', 'update'], true);
    }

    public function form(Schema $form): Schema { return $form->components(VariantFields::schema())->columns(2); }
    public function table(Table $table): Table
    {
        return $table->recordTitleAttribute('sku')->columns([
            T\TextColumn::make('sku')->label('Mã hàng (SKU)')->searchable(),
            T\TextColumn::make('name')->label('Phiên bản'),
            T\TextColumn::make('price')->visible(fn()=>!\App\Services\StoreOwnedWrites::enabled())->label('Giá bán')->money('VND'),
            T\TextColumn::make('batches_sum_quantity')->visible(fn()=>!\App\Services\StoreOwnedWrites::enabled())->sum(['batches' => fn ($query) => \App\Services\InventoryAlerts::available($query)], 'quantity')->label('Tồn còn hạn'),
            T\IconColumn::make('is_active')->visible(fn()=>!\App\Services\StoreOwnedWrites::enabled())->label('Hoạt động')->boolean(),
        ])->headerActions([\Filament\Actions\CreateAction::make()->label('Thêm phiên bản')->databaseTransaction()
            ->using(fn (array $data, $livewire) => \App\Filament\Support\ActionValidation::run($livewire,
                fn () => app(\App\Services\CatalogService::class)->saveVariant(auth()->user(), $this->getOwnerRecord(), $data)))])
            ->recordActions([\Filament\Actions\EditAction::make()->label('Sửa')->databaseTransaction()
                ->using(fn (Model $record, array $data, $livewire) => \App\Filament\Support\ActionValidation::run($livewire,
                    fn () => app(\App\Services\CatalogService::class)->saveVariant(auth()->user(), $this->getOwnerRecord(), $data, $record)))])->toolbarActions([]);
    }
}

