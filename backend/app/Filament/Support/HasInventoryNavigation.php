<?php

namespace App\Filament\Support;

use App\Filament\Pages\ExpiryAlerts;
use App\Filament\Pages\StockAlerts;
use App\Filament\Resources\InventoryBatchResource\Pages\ManageInventoryBatch;
use App\Filament\Resources\InventoryMovementResource\Pages\ManageInventoryMovement;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Enums\SubNavigationPosition;

use function Filament\Support\original_request;

trait HasInventoryNavigation
{
    public static function getSubNavigationPosition(): SubNavigationPosition
    {
        return SubNavigationPosition::Top;
    }

    /** @return array<NavigationItem> */
    public function getSubNavigation(): array
    {
        $items = [];
        foreach ([
            'Tổng quan tồn kho' => StockAlerts::class,
            'Hạn dùng' => ExpiryAlerts::class,
            'Lô hàng' => ManageInventoryBatch::class,
            'Lịch sử kho' => ManageInventoryMovement::class,
        ] as $label => $page) {
            if ($page::canAccess()) {
                $items[] = NavigationItem::make($label)
                    ->url($page::getUrl())
                    ->isActiveWhen(fn (): bool => original_request()->routeIs($page::getRouteName()));
            }
        }

        return $items;
    }
}
