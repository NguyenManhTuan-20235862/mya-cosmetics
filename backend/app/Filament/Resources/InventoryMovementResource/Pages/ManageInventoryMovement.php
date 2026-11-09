<?php
namespace App\Filament\Resources\InventoryMovementResource\Pages;

use App\Filament\Pages\ManageAdminRecords;
use App\Filament\Resources\InventoryMovementResource;
use App\Filament\Support\HasInventoryNavigation;

class ManageInventoryMovement extends ManageAdminRecords
{
    use HasInventoryNavigation;

    protected static string $resource = InventoryMovementResource::class;

}

