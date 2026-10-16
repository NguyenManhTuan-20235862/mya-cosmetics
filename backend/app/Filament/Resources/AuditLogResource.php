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

    public static function form(Schema $form): Schema
    {
        return $form->components([
            F\TextInput::make('action')->label('Thao tác'),
            F\TextInput::make('entity')->label('Bảng'),
            F\TextInput::make('entity_id')->label('ID bản ghi'),
            F\Textarea::make('changes')->label('Thay đổi')->rows(10)->columnSpanFull()
                ->formatStateUsing(fn ($state) => json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            T\TextColumn::make('created_at')->label('Thời gian')->dateTime('d/m/Y H:i')->sortable(),
            T\TextColumn::make('user.name')->label('Người thao tác'),
            T\TextColumn::make('action')->label('Thao tác')->searchable()->formatStateUsing(fn ($state) => [
                'created' => 'Tạo', 'updated' => 'Cập nhật', 'deleted' => 'Gỡ',
                'account.created' => 'Tạo tài khoản', 'account.updated' => 'Sửa tài khoản',
                'account.login' => 'Đăng nhập', 'account.password_changed' => 'Đổi mật khẩu',
                'account.password_reset' => 'Đặt lại mật khẩu', 'account.mfa_enabled' => 'Bật xác thực hai bước', 'account.mfa_disabled' => 'Tắt xác thực hai bước',
                'contact.contact_viewed' => 'Xem thông tin liên hệ',
                'order.created' => 'Tạo đơn', 'order.contact_viewed' => 'Xem liên hệ đơn',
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
            ][$state] ?? $state),
            T\TextColumn::make('entity')->label('Bảng')->searchable(),
            T\TextColumn::make('entity_id')->label('ID bản ghi')->searchable(),
        ])->filters([])->recordActions([\Filament\Actions\ViewAction::make()->label('Xem')])->toolbarActions([])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => AuditLogResource\Pages\ManageAuditLog::route('/')];
    }

    public static function canCreate(): bool { return false; }
    public static function canEdit(Model $record): bool { return false; }
}

