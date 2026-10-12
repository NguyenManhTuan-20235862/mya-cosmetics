<?php
namespace App\Filament\Pages;
use Filament\Schemas\Schema;
use Filament\Forms\Components\TextInput;
class ShopSettings extends \Filament\Pages\Page
{
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-cog-6-tooth';
    protected static \UnitEnum|string|null $navigationGroup = 'Hệ thống';
    protected static ?string $title = 'Cài đặt'; protected static ?string $slug = 'shop-settings';
    protected string $view = 'filament.catalog.settings'; public array $data = [];
    public static function canAccess(): bool { return auth()->user()?->isAdmin() ?? false; }
    public function mount(): void { abort_unless(self::canAccess(), 403); $this->form->fill(app(\App\Services\SettingsService::class)->read()); }
    public function form(Schema $schema): Schema { return $schema->statePath('data')->components([
        TextInput::make('low_stock_threshold')->label('Cảnh báo tồn bằng hoặc dưới')->integer()->minValue(0)->maxValue(100000)->required(),
        TextInput::make('expiry_warning_days')->label('Cảnh báo hạn dùng trong số ngày')->integer()->minValue(1)->maxValue(365)->required(),
    ]); }
    public function save(): void {
        abort_unless(self::canAccess(), 403);
        app(\App\Services\SettingsService::class)->save(auth()->user(), $this->form->getState());
        \Filament\Notifications\Notification::make()->title('Đã lưu ngưỡng cảnh báo')->success()->send();
    }
    public function lastSaved(): string {
        return \App\Models\ShopSetting::whereIn('key', array_keys(\App\Services\SettingsService::DEFAULTS))->latest('updated_at')->first()?->updated_at
            ?->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') ?? 'Chưa lưu — đang dùng giá trị mặc định';
    }
}
