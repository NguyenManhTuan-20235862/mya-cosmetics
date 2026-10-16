<?php
namespace App\Filament\Resources;

use App\Filament\Support\Fields;
use App\Models\InventoryMovement;
use Filament\Forms\Components as F;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns as T;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class InventoryMovementResource extends AdminResource
{
    protected static ?string $model = InventoryMovement::class;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-clock';
    protected static \UnitEnum|string|null $navigationGroup = 'Kho';
    protected static ?string $modelLabel = 'Lịch sử kho';
    protected static ?string $pluralModelLabel = 'Lịch sử kho';
    protected static ?int $navigationSort = 2;

    public static function form(Schema $form): Schema
    {
        return $form->components([
            F\TextInput::make('batch_id')->label('ID lô'),
            F\TextInput::make('change_qty')->label('Số lượng thay đổi'),
            F\Select::make('reason')->label('Loại')->options(\App\Services\InventoryService::REASONS),
            F\Textarea::make('note')->label('Ghi chú')->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            T\TextColumn::make('created_at')->label('Thời gian')->dateTime('d/m/Y H:i')->sortable(),
            T\TextColumn::make('batch.variant.sku')->label('Mã hàng (SKU)')->searchable(),
            T\TextColumn::make('batch.batch_code')->label('Mã lô')->searchable(),
            T\TextColumn::make('reason')->label('Loại')->formatStateUsing(fn (string $state) => \App\Services\InventoryService::REASONS[$state] ?? $state),
            T\TextColumn::make('change_qty')->label('Thay đổi')->sortable(),
            T\TextColumn::make('order.order_code')->label('Đơn hàng')
                ->url(fn (InventoryMovement $record) => $record->order_id ? OrderResource::getUrl('view', ['record' => $record->order_id]) : null),
            T\TextColumn::make('creator.name')->label('Người thao tác'),
        ])->filters([\Filament\Tables\Filters\SelectFilter::make('reason')->label('Loại')->options(\App\Services\InventoryService::REASONS)])->recordActions([\Filament\Actions\ViewAction::make()->label('Xem')])->toolbarActions([])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => InventoryMovementResource\Pages\ManageInventoryMovement::route('/')];
    }

    public static function canCreate(): bool { return false; }
    public static function canEdit(Model $record): bool { return false; }
}

