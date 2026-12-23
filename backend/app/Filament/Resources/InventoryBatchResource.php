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
    protected static bool $shouldRegisterNavigation = false;
    protected static ?string $modelLabel = 'Lô hàng';
    protected static ?string $pluralModelLabel = 'Lô hàng';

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
            F\Select::make('variant_id')->label('Sản phẩm / màu / mã hàng')->relationship('variant', 'sku')->searchable()->allowHtml()
                ->getSearchResultsUsing(fn(string $search)=>\App\Filament\Support\CatalogChoices::search($search,false,request()->query('product')))
                ->getOptionLabelUsing(fn($value)=>\App\Filament\Support\CatalogChoices::selected($value))
                ->default(function(){
                    $variant=request()->query('variant');if(is_string($variant) && \Illuminate\Support\Str::isUuid($variant))return $variant;
                    $product=request()->query('product');return is_string($product) && \Illuminate\Support\Str::isUuid($product) ? \App\Models\ProductVariant::where('product_id',$product)->orderBy('sku')->value('id'):null;
                })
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
        return $table->stackedOnMobile()->recordAction(null)->recordUrl(null)->columns([
            T\TextColumn::make('variant.sku')->label('Mã hàng (SKU)')->searchable(),
            T\TextColumn::make('variant.product.name')->label('Sản phẩm')->searchable()->wrap(),
            T\TextColumn::make('batch_code')->label('Mã lô')->searchable(),
            T\TextColumn::make('quantity')->label(fn()=>\App\Services\StoreOwnedWrites::enabled()?'Tồn lịch sử Origin':'Tồn')->sortable(),
            T\TextColumn::make('expiry_date')->label('Hạn dùng')->date('d/m/Y')->sortable(),
            T\TextColumn::make('expiry_alert')->label('Cảnh báo')->badge()->getStateUsing(fn (InventoryBatch $record) =>
                $record->expiry_date->toDateString() < \App\Services\InventoryAlerts::today() ? 'Đã hết hạn' :
                ($record->expiry_date->toDateString() <= now('Asia/Ho_Chi_Minh')->addDays($days)->toDateString() ? 'Sắp hết hạn' : 'Còn hạn'))
                ->color(fn (string $state) => match ($state) {
                    'Đã hết hạn' => 'danger',
                    'Sắp hết hạn' => 'warning',
                    default => 'success',
                }),
        ])->filters([
            \Filament\Tables\Filters\Filter::make('expired')->label('Đã hết hạn')->query(fn ($query) => $query->where('expiry_date', '<', \App\Services\InventoryAlerts::today())),
            \Filament\Tables\Filters\Filter::make('expiring')->label('Sắp hết hạn')->query(fn ($query) => $query->whereBetween('expiry_date', [\App\Services\InventoryAlerts::today(), now('Asia/Ho_Chi_Minh')->addDays($days)->toDateString()])),
            \Filament\Tables\Filters\Filter::make('positive')->label('Còn tồn')->query(fn ($query) => $query->where('quantity', '>', 0)),
        ])->recordActions([\Filament\Actions\EditAction::make()->label('Sửa')->button()->extraAttributes(['style' => 'min-height:44px'])->databaseTransaction()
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
        return \Filament\Actions\Action::make('move')->visible(fn()=>!\App\Services\StoreOwnedWrites::enabled())->label('Nhập / xuất')->icon('heroicon-o-arrows-right-left')
            ->button()->extraAttributes(['style' => 'min-height:44px'])
            ->authorize(fn () => auth()->user()?->isBackoffice() ?? false)->schema([
                F\Hidden::make('operation_key')->default(fn () => 'stock:' . \Illuminate\Support\Str::uuid()),
                F\Placeholder::make('batch_context')->label('Lô đang thao tác')->content(fn(InventoryBatch $record)=>($record->variant->product->name??'').' — '.$record->variant->name.' · '.$record->batch_code.' · HSD '.$record->expiry_date->format('d/m/Y')),
                F\Select::make('reason')->label('Loại thao tác')->options(fn () => array_intersect_key(['import'=>'Nhập thêm hàng','export'=>'Xuất ngoài đơn','damaged'=>'Hàng hỏng','adjust'=>'Điều chỉnh tăng / giảm'],
                    array_flip(auth()->user()?->isAdmin() ? ['import', 'export', 'damaged', 'adjust'] : ['import', 'export', 'damaged'])))->required()->live(),
                F\Select::make('direction')->label('Điều chỉnh')->options(['increase'=>'Tăng tồn','decrease'=>'Giảm tồn'])->default('increase')
                    ->visible(fn(Get $get)=>$get('reason')==='adjust')->required(fn(Get $get)=>$get('reason')==='adjust')->live(),
                F\TextInput::make('quantity')->label('Số lượng')->integer()->required()->minValue(1)->maxValue(2147483647)->live(onBlur:true)
                    ->helperText('Luôn nhập số dương. Bán hàng theo đơn đã tự trừ kho; không xuất tay lần nữa.'),
                F\Placeholder::make('stock_preview')->label('Tồn trước / sau dự kiến')->content(function(Get $get,InventoryBatch $record){
                    if(!$get('reason') || !$get('quantity'))return 'Chọn loại thao tác và nhập số lượng để xem tồn dự kiến.';
                    $before=(int)$record->fresh()->quantity;$amount=max(0,(int)$get('quantity'));
                    $negative=in_array($get('reason'),['export','damaged']) || ($get('reason')==='adjust' && $get('direction')==='decrease');
                    return $before.' → '.($before+($negative?-$amount:$amount)).' (hệ thống kiểm tra lại khi lưu)';
                }),
                F\Textarea::make('note')->label('Ghi chú')->required()->maxLength(2000),
            ])->action(function (\App\Models\InventoryBatch $record, array $data, $livewire) {
                try {
                    $movement=app(\App\Services\InventoryService::class)->moveUnits($record,$data,auth()->id());
                } catch (\Illuminate\Validation\ValidationException $exception) {
                    $path = 'mountedActions.' . array_key_last($livewire->mountedActions) . '.data';
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        $path . '.quantity' => \Illuminate\Support\Arr::flatten($exception->errors()),
                    ]);
                }
                \Filament\Notifications\Notification::make()->title('Đã cập nhật kho — tồn lô hiện tại: '.(int)$movement->batch->fresh()->quantity)->success()->send();
            })->databaseTransaction();
    }
}

