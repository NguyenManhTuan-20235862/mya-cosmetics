<?php
namespace App\Filament\Resources;

use App\Filament\Support\Fields;
use App\Models\AuditLog;
use Filament\Forms\Components as F;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns as T;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AuditLogResource extends AdminResource
{
    protected static ?string $model = AuditLog::class;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-shield-check';
    protected static \UnitEnum|string|null $navigationGroup = 'Hệ thống';
    protected static ?string $modelLabel = 'Nhật ký quản trị';
    protected static ?string $pluralModelLabel = 'Nhật ký quản trị';
    protected static ?int $navigationSort = 1;

    public static function actionLabel(string $action): string
    {
        return [
            'created' => 'Tạo', 'updated' => 'Cập nhật', 'deleted' => 'Gỡ',
            'account.created' => 'Tạo tài khoản', 'account.updated' => 'Sửa tài khoản',
            'account.login' => 'Đăng nhập', 'account.password_changed' => 'Đổi mật khẩu',
            'account.password_reset' => 'Đặt lại mật khẩu', 'account.mfa_enabled' => 'Bật xác thực hai bước', 'account.mfa_disabled' => 'Tắt xác thực hai bước',
            'contact.contact_viewed' => 'Xem thông tin liên hệ',
            'order.created' => 'Tạo đơn', 'order.website_created' => 'Tạo đơn trên website', 'order.contact_viewed' => 'Xem liên hệ đơn',
            'category-image.seed.created' => 'Thêm ảnh danh mục minh họa',
            'order.shipping_settled' => 'Chốt phí giao hàng',
            'order.contact_updated' => 'Sửa liên hệ đơn', 'order.adjusted' => 'Điều chỉnh đơn mới',
            'order.status_changed' => 'Chuyển trạng thái đơn', 'order.note_updated' => 'Ghi chú đơn',
            'order.printed' => 'In phiếu giao',
            'settings.updated' => 'Đổi ngưỡng cảnh báo', 'catalog.csv_imported' => 'Nhập nhóm sản phẩm CSV',
            'catalog.csv_completed' => 'Kết quả phiên nhập CSV',
            'coupon.saved' => 'Lưu coupon', 'review.moderated' => 'Duyệt / phản hồi đánh giá',
            'contact.claimed' => 'Nhận tư vấn', 'contact.processed' => 'Xử lý / phân công tư vấn',
            'report.requested' => 'Yêu cầu xuất CSV', 'report.ready' => 'Hoàn tất xuất CSV',
            'report.downloaded' => 'Tải CSV',
        ][$action] ?? $action;
    }

    public static function form(Schema $form): Schema
    {
        return $form->components([
            F\Placeholder::make('event_time')->label('Thời gian')
                ->content(fn (?AuditLog $record) => $record?->created_at?->copy()
                    ->setTimezone(\Filament\Support\Facades\FilamentTimezone::get())->format('d/m/Y H:i') ?? '—'),
            F\Placeholder::make('event_actor')->label('Người thao tác')
                ->content(fn (?AuditLog $record) => $record?->user?->name ?? 'Hệ thống / tài khoản không còn tồn tại'),
            F\Placeholder::make('event_action')->label('Thao tác')
                ->content(fn (?AuditLog $record) => $record ? self::actionLabel($record->action) : '—'),
            F\TextInput::make('action')->label('Mã thao tác'),
            F\TextInput::make('entity')->label('Bảng'),
            F\TextInput::make('entity_id')->label('ID bản ghi'),
            F\Textarea::make('changes')->label('Thay đổi')->rows(10)->columnSpanFull()
                ->formatStateUsing(fn ($state) => json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->stackedOnMobile()->recordAction(null)->recordUrl(null)->columns([
            T\TextColumn::make('created_at')->label('Thời gian')->dateTime('d/m/Y H:i')->sortable(),
            T\TextColumn::make('user.name')->label('Người thao tác')->wrap()->placeholder('Hệ thống / tài khoản không còn tồn tại'),
            T\TextColumn::make('action')->label('Thao tác')->searchable()->wrap()->formatStateUsing(fn ($state) => self::actionLabel($state)),
            T\TextColumn::make('entity')->label('Bảng')->searchable(),
            T\TextColumn::make('entity_id')->label('ID bản ghi')->searchable()->wrap()->toggleable(isToggledHiddenByDefault: true),
        ])->filters([
            \Filament\Tables\Filters\SelectFilter::make('user')->label('Người thao tác')->relationship('user', 'name')->searchable(),
            \Filament\Tables\Filters\SelectFilter::make('action_group')->label('Nhóm thao tác')
                ->options(['account' => 'Tài khoản', 'order' => 'Đơn hàng', 'contact' => 'Tư vấn', 'catalog' => 'Nhập CSV', 'settings' => 'Cài đặt', 'coupon' => 'Mã giảm giá', 'review' => 'Đánh giá', 'report' => 'Báo cáo'])
                ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, function (Builder $query, string $group) {
                    $prefixes = ['account' => 'account.', 'order' => 'order.', 'contact' => 'contact.', 'catalog' => 'catalog.', 'settings' => 'settings.', 'coupon' => 'coupon.', 'review' => 'review.', 'report' => 'report.'];
                    if (isset($prefixes[$group])) {
                        $query->where('action', 'like', $prefixes[$group] . '%');
                    }
                })),
            \Filament\Tables\Filters\Filter::make('dates')->label('Khoảng thời gian')
                ->indicateUsing(fn (array $data) => array_filter([
                    filled($data['from'] ?? null) ? 'Từ ngày: ' . \Illuminate\Support\Carbon::parse($data['from'])->format('d/m/Y') : null,
                    filled($data['to'] ?? null) ? 'Đến ngày: ' . \Illuminate\Support\Carbon::parse($data['to'])->format('d/m/Y') : null,
                ]))
                ->schema([F\DatePicker::make('from')->label('Từ ngày'), F\DatePicker::make('to')->label('Đến ngày')->afterOrEqual('from')])
                ->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn (Builder $query, $day) => $query->where('created_at', '>=', \Illuminate\Support\Carbon::parse($day, \Filament\Support\Facades\FilamentTimezone::get())->startOfDay()->utc()))
                    ->when($data['to'] ?? null, fn (Builder $query, $day) => $query->where('created_at', '<', \Illuminate\Support\Carbon::parse($day, \Filament\Support\Facades\FilamentTimezone::get())->addDay()->startOfDay()->utc()))),
        ])->recordActions([\Filament\Actions\ViewAction::make()->label('Xem')->button()->extraAttributes(['style' => 'min-height:44px'])])->toolbarActions([])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => AuditLogResource\Pages\ManageAuditLog::route('/')];
    }

    public static function canCreate(): bool { return false; }
    public static function canEdit(Model $record): bool { return false; }
}

