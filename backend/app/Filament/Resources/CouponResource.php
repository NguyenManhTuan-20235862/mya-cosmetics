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
    protected static ?string $modelLabel = 'Mã giảm giá'; protected static ?string $pluralModelLabel = 'Mã giảm giá';
    public static function form(Schema $schema): Schema { return $schema->components([
        F\TextInput::make('code')->label('Mã')->required()->maxLength(50),
        F\Select::make('type')->label('Cách giảm')->options(['percent' => 'Giảm theo phần trăm (%)', 'fixed' => 'Giảm số tiền (₫)'])->required()->live(),
        F\TextInput::make('value')->label(fn(\Filament\Schemas\Components\Utilities\Get $get)=>$get('type')==='percent'?'Phần trăm giảm (%)':'Số tiền giảm (₫)')->numeric()->required()->minValue(0.01)->live(onBlur:true)->helperText('Ví dụ: 10 nghĩa là 10% khi chọn phần trăm; 30000 nghĩa là 30.000 ₫ khi chọn số tiền.'),
        F\TextInput::make('max_discount')->label('Giảm tối đa (₫)')->integer()->minValue(0)->live(onBlur:true)->helperText('Ví dụ: giảm 10%, nhưng không quá 30.000 ₫.'),
        F\Placeholder::make('discount_example')->label('Ví dụ với đơn 200.000 ₫')->content(function(\Filament\Schemas\Components\Utilities\Get $get){
            $value=max(0,min(999999999999,(float)$get('value')));$discount=$get('type')==='percent'?floor(200000*min(100,$value)/100):$value;
            if($get('max_discount')!==null && $get('max_discount')!=='')$discount=min($discount,max(0,(float)$get('max_discount')));
            return 'Giảm minh họa '.number_format(min(200000,$discount), 0, ',', '.').' ₫. Thực tế còn kiểm tra đơn tối thiểu, thời hạn và lượt dùng.';
        }),
        F\TextInput::make('min_order')->label('Đơn tối thiểu VND')->integer()->minValue(0)->default(0)->required(),
        F\TextInput::make('usage_limit')->label('Hạn mức tổng (trống = không giới hạn)')->integer()->minValue(1),
        F\TextInput::make('per_user_limit')->label('Hạn mức từng tài khoản')->integer()->minValue(1)->default(1)->required(),
        F\DateTimePicker::make('starts_at')->label('Bắt đầu'), F\DateTimePicker::make('ends_at')->label('Kết thúc'),
        F\Toggle::make('is_active')->label('Được bật')->helperText('Mã còn phải thỏa thời hạn, hạn mức và điều kiện đơn hàng để sử dụng.')->default(true)->required(),
        F\Toggle::make('is_public')->label('Hiện trên trang Ưu đãi')->helperText('Chỉ hiện khi mã đang bật, trong thời hạn và còn lượt.')->default(false),
        F\Placeholder::make('warning')->label('Lưu ý')->content('Đơn mới chưa tiêu lượt. Mã đã dùng khóa điều kiện giá, vẫn đổi được trạng thái, hiển thị hoặc tăng hạn mức. Đổi mã chưa dùng có thể làm đơn Mới không xác nhận được.'),
    ])->columns(2); }
    public static function table(Table $table): Table { return $table->stackedOnMobile()->columns([
        T\TextColumn::make('code')->label('Mã')->wrap()->searchable(), T\TextColumn::make('type')->label('Loại')->toggleable(isToggledHiddenByDefault: true)->formatStateUsing(fn ($state) => $state === 'percent' ? '%' : 'VND'),
        T\TextColumn::make('value')->label('Mức giảm')->formatStateUsing(fn ($state, Coupon $record) =>
            $record->type === 'percent'
                ? rtrim(rtrim(number_format((float) $state, 2, ',', '.'), '0'), ',') . '%'
                : number_format((float) $state, 0, ',', '.') . ' ₫'),
        T\TextColumn::make('used_count')->label('Đã dùng'),
        T\IconColumn::make('is_public')->label('Công khai')->boolean(),
        T\TextColumn::make('starts_at')->label('Bắt đầu')->dateTime('d/m/Y H:i')->toggleable(isToggledHiddenByDefault: true),
        T\TextColumn::make('usage_limit')->label('Hạn mức')->placeholder('Không giới hạn'), T\TextColumn::make('per_user_limit')->label('Mỗi khách')->toggleable(isToggledHiddenByDefault: true),
        T\TextColumn::make('ends_at')->label('Kết thúc')->wrap()->dateTime('d/m/Y H:i'), T\IconColumn::make('is_active')->label('Được bật')->boolean(),
    ])->recordAction(null)->recordUrl(null)->filters([\Filament\Tables\Filters\TernaryFilter::make('is_active')->label('Được bật'),
        \Filament\Tables\Filters\SelectFilter::make('type')->label('Loại')->options(['percent'=>'Phần trăm','fixed'=>'VND']),
        \Filament\Tables\Filters\Filter::make('expired')->label('Hết hạn')->query(fn ($query) => $query->where('ends_at','<',now())),
        \Filament\Tables\Filters\Filter::make('used_up')->label('Hết lượt')->query(fn ($query) => $query->whereNotNull('usage_limit')->whereColumn('used_count','>=','usage_limit'))])
        ->recordActions([\Filament\Actions\EditAction::make()->label('Sửa')->button()->extraAttributes(['style' => 'min-height:44px'])->using(fn (Coupon $record, array $data, $livewire) =>
            \App\Filament\Support\ActionValidation::run($livewire, fn () => app(\App\Services\CouponService::class)->save(auth()->user(), $data, $record)))])->toolbarActions([]); }
    public static function getPages(): array { return ['index' => CouponResource\Pages\ManageCoupons::route('/')]; }
}
