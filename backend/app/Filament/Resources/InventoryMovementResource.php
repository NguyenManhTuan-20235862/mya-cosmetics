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
            F\Placeholder::make('batch_context')->label('Mã hàng (SKU) / lô hàng')
                ->content(fn (?InventoryMovement $record) => ($record?->batch?->variant?->sku ?? '—') . ' · ' . ($record?->batch?->batch_code ?? '—')),
            F\Placeholder::make('movement_time')->label('Thời gian')
                ->content(fn (?InventoryMovement $record) => $record?->created_at?->copy()->setTimezone(\Filament\Support\Facades\FilamentTimezone::get())->format('d/m/Y H:i') ?? '—'),
            F\Placeholder::make('movement_creator')->label('Người thao tác')
                ->content(fn (?InventoryMovement $record) => $record?->creator?->name ?? '—'),
            F\TextInput::make('change_qty')->label('Số lượng thay đổi'),
            F\Select::make('reason')->label('Loại')->options(\App\Services\InventoryService::REASONS),
            F\Textarea::make('note')->label('Ghi chú')->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->stackedOnMobile()->recordAction(null)->recordUrl(null)->columns([
            T\TextColumn::make('created_at')->label('Thời gian')->dateTime('d/m/Y H:i')->sortable(),
            T\TextColumn::make('batch.variant.sku')->label('Mã hàng (SKU)')->searchable(),
            T\TextColumn::make('batch.batch_code')->label('Mã lô')->searchable(),
            T\TextColumn::make('reason')->label('Loại')->wrap()->formatStateUsing(fn (string $state) => \App\Services\InventoryService::REASONS[$state] ?? $state),
            T\TextColumn::make('change_qty')->label('Thay đổi')->sortable(),
            T\TextColumn::make('order.order_code')->label('Đơn hàng')->toggleable(isToggledHiddenByDefault: true)
                ->url(fn (InventoryMovement $record) => $record->order_id ? OrderResource::getUrl('view', ['record' => $record->order_id]) : null),
            T\TextColumn::make('creator.name')->label('Người thao tác')->toggleable(isToggledHiddenByDefault: true),
        ])->filters([\Filament\Tables\Filters\SelectFilter::make('reason')->label('Loại')->options(\App\Services\InventoryService::REASONS)])->recordActions([\Filament\Actions\ViewAction::make()->label('Xem')->button()->extraAttributes(['style' => 'min-height:44px'])])->toolbarActions([])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => InventoryMovementResource\Pages\ManageInventoryMovement::route('/')];
    }

    public static function canCreate(): bool { return false; }
    public static function canEdit(Model $record): bool { return false; }
}

