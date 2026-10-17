<?php

namespace App\Filament\Resources;

use App\Models\User;
use App\Services\AccountService;
use Filament\Actions\EditAction;
use Filament\Forms\Components as F;
use Filament\Schemas\Schema;
use Filament\Tables\Columns as T;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EmployeeResource extends AdminResource
{
    protected static ?string $model = User::class;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-users';
    protected static \UnitEnum|string|null $navigationGroup = 'Hệ thống';
    protected static ?string $modelLabel = 'Nhân viên';
    protected static ?string $pluralModelLabel = 'Tài khoản quản trị';
    protected static ?string $recordTitleAttribute = 'name';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereIn('role', ['admin', 'staff']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            F\TextInput::make('name')->label('Tên')->required()->maxLength(255),
            F\TextInput::make('email')->label('Email')->email()->required()->maxLength(255)->unique(ignoreRecord: true),
            F\Select::make('role')->label('Vai trò')->options(['staff' => 'Nhân viên', 'admin' => 'Chủ shop'])
                ->required()->default('staff'),
            F\Toggle::make('is_active')->label('Cho phép hoạt động')->default(true)->required(),
            F\TextInput::make('password')->label('Mật khẩu mới')->password()->minLength(12)->maxLength(72)
                ->required(fn (string $operation) => $operation === 'create')->confirmed()
                ->afterStateHydrated(fn (F\TextInput $component) => $component->state(null))
                ->helperText('Để trống khi sửa nếu muốn giữ mật khẩu hiện tại.'),
            F\TextInput::make('password_confirmation')->label('Nhập lại mật khẩu mới')->password()->maxLength(72),
            F\TextInput::make('current_password')->label('Mật khẩu hiện tại của bạn')->password()->required()
                ->autocomplete('current-password')->helperText('Xác nhận quyền quản lý tài khoản.'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->stackedOnMobile()->recordAction(null)->recordUrl(null)->columns([
            T\TextColumn::make('name')->label('Tên')->searchable()->wrap(),
            T\TextColumn::make('email')->label('Email')->searchable()->wrap(),
            T\TextColumn::make('role')->label('Vai trò')->badge()
                ->formatStateUsing(fn ($state) => $state === 'admin' ? 'Chủ shop' : 'Nhân viên'),
            T\IconColumn::make('is_active')->label('Hoạt động')->boolean(),
            T\TextColumn::make('last_login_at')->label('Đăng nhập gần nhất')->dateTime('d/m/Y H:i')
                ->placeholder('Chưa đăng nhập')->toggleable(isToggledHiddenByDefault: true),
        ])->recordActions([
            EditAction::make()->label('Sửa')->databaseTransaction()
                ->button()->extraAttributes(['style' => 'min-height:44px'])
                ->using(fn (User $record, array $data, $livewire) => \App\Filament\Support\ActionValidation::run($livewire,
                    fn () => app(AccountService::class)->saveEmployee(auth()->user(), $data, $record))),
        ])->toolbarActions([])->defaultSort('id');
    }

    public static function getPages(): array
    {
        return ['index' => EmployeeResource\Pages\ManageEmployees::route('/')];
    }
}
