<?php
namespace App\Filament\Resources;

use App\Models\{Order, ProductVariant, User};
use App\Services\{OrderService, OrderStatusService};
use Filament\Actions\{Action, BulkAction, ViewAction};
use Filament\Forms\Components as F;
use Filament\Schemas\Schema;
use Filament\Tables\Columns as T;
use Filament\Tables\Table;
use Filament\Tables\Filters as Filters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class OrderResource extends AdminResource
{
    protected static ?string $model = Order::class;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-shopping-bag';
    protected static \UnitEnum|string|null $navigationGroup = 'Bán hàng';
    protected static ?string $modelLabel = 'Đơn hàng';
    protected static ?string $pluralModelLabel = 'Đơn hàng';
    protected static ?string $recordTitleAttribute = 'order_code';
    protected static ?int $navigationSort = 1;

    public static function getNavigationBadge(): ?string { return (string) Order::where('status', 'new')->count(); }
    public static function getEloquentQuery(): Builder { return parent::getEloquentQuery()->withSum('items', 'quantity'); }

    public static function contactFields(): array
    {
        return [F\TextInput::make('receiver_name')->label('Người nhận')->required()->maxLength(150),
            F\TextInput::make('receiver_phone')->label('Số điện thoại')->required()->maxLength(20),
            F\TextInput::make('receiver_email')->label('Email')->email()->maxLength(255),
            F\TextInput::make('province')->label('Tỉnh / thành')->required()->maxLength(100),
            F\TextInput::make('district')->label('Quận / huyện (nếu có)')->maxLength(100),
            F\TextInput::make('ward')->label('Phường / xã')->required()->maxLength(100),
            F\TextInput::make('street')->label('Số nhà / đường')->required()->maxLength(255),
            F\Textarea::make('customer_note')->label('Ghi chú khách')->maxLength(2000)];
    }

    public static function itemFields(): array
    {
        return [F\TextInput::make('coupon_code')->label('Mã giảm giá (khách có tài khoản)')->maxLength(50)
            ->visible(fn () => config('shop.coupons_enabled'))->dehydrated(fn () => config('shop.coupons_enabled')),
            F\Repeater::make('items')->label('Hàng mua')->schema([
            F\Select::make('variant_id')->label('Sản phẩm / màu / mã hàng')->searchable()->allowHtml()->required()
                ->getSearchResultsUsing(fn (string $search) => self::skuOptions($search))
                ->getOptionLabelUsing(fn ($value) => \App\Filament\Support\CatalogChoices::selected($value)),
            F\TextInput::make('quantity')->label('Số lượng')->integer()->minValue(1)->maxValue(2147483647)->default(1)->required(),
        ])->columns(2)->minItems(1)->maxItems(100)->defaultItems(1)->columnSpanFull(),
            F\TextInput::make('shipping_fee')->label('Phí giao hàng (VND)')->integer()->minValue(0)->maxValue(OrderService::MAX_MONEY)->default(0)->required(),
            F\TextInput::make('discount_amount')->label('Giảm giá tay (VND)')->integer()->minValue(0)->maxValue(OrderService::MAX_MONEY)->default(0)
                ->visible(fn () => auth()->user()?->isAdmin())->dehydrated(fn () => auth()->user()?->isAdmin())];
    }

    public static function skuOptions(string $search): array
    {
        return \App\Filament\Support\CatalogChoices::search($search,true);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            F\Hidden::make('idempotency_key')->default(fn () => (string) \Illuminate\Support\Str::uuid()),
            F\Select::make('user_id')->label('Tài khoản khách (bỏ trống nếu khách vãng lai)')->searchable()
                ->getSearchResultsUsing(fn (string $search) => mb_strlen(trim($search)) < 2 ? [] : User::where('role', 'customer')->where('is_active', true)
                    ->where(fn ($q) => $q->where('name', 'ilike', '%' . $search . '%')->orWhere('email', 'ilike', '%' . $search . '%')->orWhere('phone', 'ilike', '%' . $search . '%'))
                    ->limit(20)->get(['id', 'name', 'phone'])->mapWithKeys(fn ($u) => [$u->id => "$u->name (#$u->id) " . \App\Support\ContactMask::phone($u->phone)])->all())
                ->getOptionLabelUsing(fn ($value) => User::where('role', 'customer')->find($value)?->name),
            ...self::contactFields(), ...self::itemFields(),
            F\Placeholder::make('stock_warning')->label('Lưu ý')->content('Đơn mới chưa giữ hàng. Coupon chỉ tiêu lượt lúc xác nhận; không dùng cho guest hoặc cộng giảm tay. Điểm thưởng chưa bật.'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->stackedOnMobile()->columns([
            T\TextColumn::make('order_code')->label('Mã đơn')->wrap()->extraAttributes(['style' => 'overflow-wrap:anywhere;max-width:14rem'])->searchable(),
            T\TextColumn::make('created_at')->label('Ngày tạo')->dateTime('d/m/Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            T\TextColumn::make('status')->label('Trạng thái')->badge()->formatStateUsing(fn ($state) => OrderService::STATUSES[$state] ?? $state),
            T\TextColumn::make('receiver_name')->label('Người nhận')->wrap(),
            T\TextColumn::make('receiver_phone')->label('Điện thoại')->formatStateUsing(fn ($state) => \App\Support\ContactMask::phone($state))->toggleable(isToggledHiddenByDefault: true),
            T\TextColumn::make('shipping_address.province')->label('Tỉnh / thành')->toggleable(isToggledHiddenByDefault: true),
            T\TextColumn::make('shipping_address.ward')->label('Phường / xã')->toggleable(isToggledHiddenByDefault: true),
            T\TextColumn::make('items_sum_quantity')->label('Số món')->toggleable(isToggledHiddenByDefault: true),
            T\TextColumn::make('total')->label('Tổng tiền')->money('VND')->sortable(),
            T\TextColumn::make('shipping_fee_status')->label('Phí giao')->wrap()->formatStateUsing(fn($state)=>$state==='pending' ? 'Chưa chốt (tổng dự kiến)' : 'Đã chốt'),
            T\TextColumn::make('tracking_code')->label('Vận đơn')->searchable()->toggleable(isToggledHiddenByDefault: true),
        ])->filters([
            Filters\Filter::make('pending_shipping')->label('Đơn mới cần chốt phí giao')->query(fn(Builder $query)=>$query->where('status','new')->where('shipping_fee_status','pending')),
            Filters\SelectFilter::make('status')->label('Trạng thái')->options(OrderService::STATUSES),
            Filters\TernaryFilter::make('guest')->label('Khách vãng lai')->queries(
                true: fn (Builder $query) => $query->whereNull('user_id'), false: fn (Builder $query) => $query->whereNotNull('user_id'), blank: fn (Builder $query) => $query),
            Filters\Filter::make('dates')->schema([F\DatePicker::make('from')->label('Từ ngày'), F\DatePicker::make('to')->label('Đến ngày')])
                ->query(fn (Builder $query, array $data) => $query->when($data['from'] ?? null, fn ($q, $day) => $q->whereDate('created_at', '>=', $day))
                    ->when($data['to'] ?? null, fn ($q, $day) => $q->whereDate('created_at', '<=', $day))),
            Filters\Filter::make('sku')->schema([F\TextInput::make('sku')->label('Mã hàng (SKU)')])
                ->query(fn (Builder $query, array $data) => $query->when($data['sku'] ?? null, fn ($q, $sku) => $q->whereHas('items', fn ($i) => $i->where('sku', 'ilike', '%' . $sku . '%')))),
        ])->recordUrl(null)->recordAction(null)
            ->recordActions([ViewAction::make()->label('Chi tiết')->button()->extraAttributes(['style' => 'min-height:44px'])->url(fn (Order $record) => self::getUrl('view', ['record' => $record]))])
            ->toolbarActions([self::bulkTransition('confirmed', 'new', 'Xác nhận các đơn đã chọn'), self::bulkTransition('packing', 'confirmed', 'Đóng gói các đơn đã chọn')])
            ->defaultSort('created_at', 'desc')->poll('20s');
    }

    private static function bulkTransition(string $next, string $expected, string $label): BulkAction
    {
        return BulkAction::make('bulk_' . $next)->label($label)->requiresConfirmation()->authorize(fn () => auth()->user()?->isBackoffice())
            ->action(function (Collection $records) use ($next, $expected) {
                $ok = 0; $errors = [];
                foreach ($records as $record) {
                    try { app(OrderStatusService::class)->transition(auth()->user(), $record->id, $expected, $next); $ok++; }
                    catch (\Illuminate\Validation\ValidationException $e) { $errors[] = $record->order_code . ': ' . implode(' ', \Illuminate\Support\Arr::flatten($e->errors())); }
                }
                \Filament\Notifications\Notification::make()->title("Đã xử lý $ok đơn; lỗi " . count($errors))->body(e(implode("\n", $errors)))
                    ->status($errors ? 'warning' : 'success')->send();
            })->deselectRecordsAfterCompletion();
    }

    public static function getPages(): array
    {
        return ['index' => OrderResource\Pages\ManageOrders::route('/'), 'view' => OrderResource\Pages\ViewOrder::route('/{record}')];
    }
}
