<?php
namespace App\Filament\Resources;
use Filament\Tables\Columns as T;
class CouponUsageResource extends AdminResource {
    protected static ?string $model = \App\Models\CouponUsage::class;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-clock';
    protected static \UnitEnum|string|null $navigationGroup = 'Bán hàng';
    protected static ?string $modelLabel = 'Lịch sử sử dụng mã'; protected static ?string $pluralModelLabel = 'Lịch sử sử dụng mã';
    public static function table(\Filament\Tables\Table $table): \Filament\Tables\Table { return $table->stackedOnMobile()->columns([
        T\TextColumn::make('coupon.code')->label('Mã')->searchable(), T\TextColumn::make('order.order_code')->label('Đơn')->wrap()->extraAttributes(['style' => 'overflow-wrap:anywhere;max-width:14rem'])->searchable()
            ->url(fn ($record) => OrderResource::getUrl('view', ['record' => $record->order_id])),
        T\TextColumn::make('user_id')->label('Tài khoản #')->toggleable(isToggledHiddenByDefault: true), T\TextColumn::make('order.status')->label('Trạng thái đơn')
            ->formatStateUsing(fn ($state) => \App\Services\OrderService::STATUSES[$state] ?? $state),
        T\TextColumn::make('used_at')->label('Tiêu lượt')->dateTime('d/m/Y H:i'),
    ])->filters([\Filament\Tables\Filters\SelectFilter::make('coupon_id')->label('Mã')->relationship('coupon', 'code')])
        ->recordActions([])->toolbarActions([])->defaultSort('used_at', 'desc'); }
    public static function getPages(): array { return ['index' => CouponUsageResource\Pages\ListCouponUsages::route('/')]; }
}
