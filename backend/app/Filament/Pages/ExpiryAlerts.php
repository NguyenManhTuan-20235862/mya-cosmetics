<?php

namespace App\Filament\Pages;

use App\Filament\Support\HasInventoryNavigation;
use App\Services\InventoryAlerts;
use Filament\Pages\Page;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\WithPagination;

class ExpiryAlerts extends Page
{
    use HasInventoryNavigation;
    use WithPagination;

    protected static bool $shouldRegisterNavigation = false;
    protected static ?string $title = 'Cảnh báo hạn dùng';
    protected static ?string $slug = 'expiry-alerts';
    protected string $view = 'filament.catalog.expiry-alerts';

    public static function canAccess(): bool
    {
        return StockAlerts::canAccess();
    }

    public function expiryBatches(): LengthAwarePaginator
    {
        abort_unless(static::canAccess(), 403);

        return InventoryAlerts::batches()->orderBy('expiry_date')->orderBy('id')
            ->paginate(25, ['*'], 'expiryPage');
    }
}
