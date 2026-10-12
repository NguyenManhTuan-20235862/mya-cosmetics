<?php
namespace App\Filament\Pages;
class StockAlerts extends \Filament\Pages\Page
{
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-exclamation-triangle';
    protected static \UnitEnum|string|null $navigationGroup = 'Kho';
    protected static ?string $title = 'Cảnh báo kho'; protected static ?string $slug = 'stock-alerts';
    protected string $view = 'filament.catalog.alerts';
    public static function canAccess(): bool { return auth()->user()?->isBackoffice() ?? false; }
    public function alerts(): array {
        abort_unless(self::canAccess(), 403); $settings = app(\App\Services\SettingsService::class)->read();
        $stock = \App\Services\InventoryAlerts::variants()->orderByRaw('COALESCE((select sum(quantity) from inventory_batches where variant_id=product_variants.id and expiry_date >= ?),0)', [\App\Services\InventoryAlerts::today()])
            ->whereRaw('COALESCE((select sum(quantity) from inventory_batches where variant_id=product_variants.id and expiry_date >= ?),0) <= ?', [\App\Services\InventoryAlerts::today(), $settings['low_stock_threshold']])->paginate(25, ['*'], 'stockPage');
        $expiry = \App\Services\InventoryAlerts::batches()->orderBy('expiry_date')->paginate(25, ['*'], 'expiryPage');
        return compact('settings', 'stock', 'expiry');
    }
    use \Livewire\WithPagination;
}
