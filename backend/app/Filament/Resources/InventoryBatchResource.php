<?php
namespace App\Filament\Resources;

use App\Filament\Support\Fields;
use App\Models\InventoryBatch;
use Filament\Forms\Components as F;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns as T;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class InventoryBatchResource extends AdminResource
{
    protected static ?string $model = InventoryBatch::class;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-archive-box';
    protected static \UnitEnum|string|null $navigationGroup = 'Kho';
    protected static ?string $modelLabel = 'Lô hàng';
    protected static ?string $pluralModelLabel = 'Lô hàng';
    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        if (!(auth()->user()?->isAdmin() ?? false)) {
            $query->select(['inventory_batches.id', 'variant_id', 'batch_code', 'quantity',
                'mfg_date', 'expiry_date', 'received_at', 'inventory_batches.created_at', 'inventory_batches.updated_at']);
        }
        return $query;
    }

    public static function form(Schema $form): Schema
    {
        return $form->components([
            F\Hidden::make('operation_key')->default(fn () => 'stock:' . \Illuminate\Support\Str::uuid()),
            F\Select::make('variant_id')->label('SKU')->relationship('variant', 'sku')->searchable()->preload()
                ->required()->disabledOn('edit'),
            F\TextInput::make('batch_code')->label('Mã lô')->maxLength(80)->required()
                ->disabled(fn (?InventoryBatch $record) => $record?->movements()->exists() ?? false)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule, Get $get) => $rule->where('variant_id', $get('variant_id'))),
            F\TextInput::make('quantity')->label('Tồn hiện tại')->disabled()->dehydrated(false)->visibleOn('edit'),
            F\TextInput::make('initial_quantity')->label('Số lượng nhập ban đầu')->integer()->minValue(1)
                ->maxValue(2147483647)->default(1)->required()->visibleOn('create'),
            F\DatePicker::make('mfg_date')->label('Ngày sản xuất')->disabled(fn (?InventoryBatch $record) => $record?->movements()->exists() ?? false),
            F\DatePicker::make('expiry_date')->label('Hạn sử dụng')->required()
                ->disabled(fn (?InventoryBatch $record) => $record?->movements()->exists() ?? false)
                ->rules(fn (Get $get) => filled($get('mfg_date')) ? ['after_or_equal:' . $get('mfg_date')] : []),
            Fields::money('import_price', 'Giá nhập')->visible(fn () => auth()->user()?->isAdmin() ?? false)
                ->dehydrated(fn () => auth()->user()?->isAdmin() ?? false),
            F\DateTimePicker::make('received_at')->label('Ngày nhận')->default(now())->required()
                ->disabled(fn (?InventoryBatch $record) => $record?->movements()->exists() ?? false),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        $days = app(\App\Services\SettingsService::class)->read()['expiry_warning_days'];
        return $table->columns([
            T\TextColumn::make('variant.sku')->label('SKU')->searchable(),
            T\TextColumn::make('variant.product.name')->label('Sản phẩm')->searchable(),
            T\TextColumn::make('batch_code')->label('Mã lô')->searchable(),
            T\TextColumn::make('quantity')->label('Tồn')->sortable(),
            T\TextColumn::make('expiry_date')->label('Hạn dùng')->date('d/m/Y')->sortable(),
            T\TextColumn::make('expiry_alert')->label('Cảnh báo')->badge()->getStateUsing(fn (InventoryBatch $record) =>
                $record->expiry_date->toDateString() < \App\Services\InventoryAlerts::today() ? 'Đã hết hạn' :
                ($record->expiry_date->toDateString() <= now('Asia/Ho_Chi_Minh')->addDays($days)->toDateString() ? 'Sắp hết hạn' : 'Còn hạn')),
        ])->filters([
            \Filament\Tables\Filters\Filter::make('expired')->label('Đã hết hạn')->query(fn ($query) => $query->where('expiry_date', '<', \App\Services\InventoryAlerts::today())),
            \Filament\Tables\Filters\Filter::make('expiring')->label('Sắp hết hạn')->query(fn ($query) => $query->whereBetween('expiry_date', [\App\Services\InventoryAlerts::today(), now('Asia/Ho_Chi_Minh')->addDays($days)->toDateString()])),
            \Filament\Tables\Filters\Filter::make('positive')->label('Còn tồn')->query(fn ($query) => $query->where('quantity', '>', 0)),
        ])->recordActions([\Filament\Actions\EditAction::make()->label('Sửa')->databaseTransaction()
            ->using(fn (InventoryBatch $record, array $data, $livewire) => \App\Filament\Support\ActionValidation::run($livewire,
                fn () => app(\App\Services\InventoryService::class)->updateMetadata($record, $data, auth()->id()))), self::movementAction()])->toolbarActions([])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => InventoryBatchResource\Pages\ManageInventoryBatch::route('/')];
    }

    public static function movementAction(): \Filament\Actions\Action
    {
        return \Filament\Actions\Action::make('move')->label('Nhập / xuất')->icon('heroicon-o-arrows-right-left')
            ->authorize(fn () => auth()->user()?->isBackoffice() ?? false)->schema([
                F\Hidden::make('operation_key')->default(fn () => 'stock:' . \Illuminate\Support\Str::uuid()),
                F\Select::make('reason')->label('Loại thao tác')->options(fn () => array_intersect_key(\App\Services\InventoryService::REASONS,
                    array_flip(auth()->user()?->isAdmin() ? ['import', 'export', 'damaged', 'adjust'] : ['import', 'export', 'damaged'])))->required(),
                F\TextInput::make('change_qty')->label('Số lượng thay đổi')->integer()->required()
                    ->minValue(-2147483647)->maxValue(2147483647)
                    ->helperText('Nhập: số dương. Xuất/hỏng: số âm. Hoàn hàng gắn đơn được thực hiện ở trang đơn.'),
                F\Textarea::make('note')->label('Ghi chú')->required()->maxLength(2000),
            ])->action(function (\App\Models\InventoryBatch $record, array $data, $livewire) {
                try {
                    app(\App\Services\InventoryService::class)->move($record, (int) $data['change_qty'], $data['reason'], $data['note'], auth()->id(), $data['operation_key']);
                } catch (\Illuminate\Validation\ValidationException $exception) {
                    $path = 'mountedActions.' . array_key_last($livewire->mountedActions) . '.data';
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        $path . '.change_qty' => \Illuminate\Support\Arr::flatten($exception->errors()),
                    ]);
                }
                \Filament\Notifications\Notification::make()->title('Đã cập nhật kho')->success()->send();
            })->databaseTransaction();
    }
}

