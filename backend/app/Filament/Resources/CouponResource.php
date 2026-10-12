<?php
namespace App\Filament\Resources;
use App\Models\Coupon;
use Filament\Forms\Components as F;
use Filament\Tables\Columns as T;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
class CouponResource extends AdminResource
{
    protected static ?string $model = Coupon::class;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-ticket';
    protected static \UnitEnum|string|null $navigationGroup = 'Bán hàng';
    protected static ?string $modelLabel = 'Coupon'; protected static ?string $pluralModelLabel = 'Coupon';
    public static function form(Schema $schema): Schema { return $schema->components([
        F\TextInput::make('code')->label('Mã')->required()->maxLength(50),
        F\Select::make('type')->label('Loại')->options(['percent' => 'Phần trăm', 'fixed' => 'VND cố định'])->required(),
        F\TextInput::make('value')->label('Mức giảm')->numeric()->required()->minValue(0.01)->helperText('Phần trăm tối đa 100, 2 số lẻ; VND cố định phải nguyên.'),
        F\TextInput::make('max_discount')->label('Trần giảm VND')->integer()->minValue(0),
        F\TextInput::make('min_order')->label('Đơn tối thiểu VND')->integer()->minValue(0)->default(0)->required(),
        F\TextInput::make('usage_limit')->label('Hạn mức tổng (trống = không giới hạn)')->integer()->minValue(1),
        F\TextInput::make('per_user_limit')->label('Hạn mức từng tài khoản')->integer()->minValue(1)->default(1)->required(),
        F\DateTimePicker::make('starts_at')->label('Bắt đầu'), F\DateTimePicker::make('ends_at')->label('Kết thúc'),
        F\Toggle::make('is_active')->label('Hoạt động')->default(true)->required(),
        F\Placeholder::make('warning')->label('Lưu ý')->content('Đơn mới chưa tiêu lượt. Mã đã dùng khóa điều kiện giá; chỉ ngừng/tăng hạn mức. Đổi mã chưa dùng có thể làm đơn Mới không xác nhận được.'),
    ])->columns(2); }
    public static function table(Table $table): Table { return $table->columns([
        T\TextColumn::make('code')->label('Mã')->searchable(), T\TextColumn::make('type')->label('Loại')->formatStateUsing(fn ($state) => $state === 'percent' ? '%' : 'VND'),
        T\TextColumn::make('value')->label('Mức giảm'), T\TextColumn::make('used_count')->label('Đã dùng'),
        T\TextColumn::make('usage_limit')->label('Hạn mức')->placeholder('Không giới hạn'), T\TextColumn::make('per_user_limit')->label('Mỗi khách'),
        T\TextColumn::make('ends_at')->label('Kết thúc')->dateTime('d/m/Y H:i'), T\IconColumn::make('is_active')->label('Hoạt động')->boolean(),
    ])->filters([\Filament\Tables\Filters\TernaryFilter::make('is_active')->label('Hoạt động'),
        \Filament\Tables\Filters\SelectFilter::make('type')->label('Loại')->options(['percent'=>'Phần trăm','fixed'=>'VND']),
        \Filament\Tables\Filters\Filter::make('expired')->label('Hết hạn')->query(fn ($query) => $query->where('ends_at','<',now())),
        \Filament\Tables\Filters\Filter::make('used_up')->label('Hết lượt')->query(fn ($query) => $query->whereNotNull('usage_limit')->whereColumn('used_count','>=','usage_limit'))])
        ->recordActions([\Filament\Actions\EditAction::make()->label('Sửa')->using(fn (Coupon $record, array $data, $livewire) =>
            \App\Filament\Support\ActionValidation::run($livewire, fn () => app(\App\Services\CouponService::class)->save(auth()->user(), $data, $record)))])->toolbarActions([]); }
    public static function getPages(): array { return ['index' => CouponResource\Pages\ManageCoupons::route('/')]; }
}
