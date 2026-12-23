<?php
namespace App\Filament\Resources\InventoryBatchResource\Pages;

use App\Filament\Pages\ManageAdminRecords;
use App\Filament\Resources\InventoryBatchResource;
use App\Filament\Support\HasInventoryNavigation;

class ManageInventoryBatch extends ManageAdminRecords
{
    use HasInventoryNavigation;

    protected static string $resource = InventoryBatchResource::class;

    protected function getHeaderActions(): array
    {
        if (\App\Services\StoreOwnedWrites::enabled()) return [];
        return [\Filament\Actions\CreateAction::make()->label('Nhập lô mới')->databaseTransaction()
            ->using(function (array $data): \Illuminate\Database\Eloquent\Model {
                $quantity = (int) $data['initial_quantity'];
                $key = $data['operation_key'];
                unset($data['initial_quantity'], $data['quantity'], $data['operation_key']);
                return app(\App\Services\InventoryService::class)->receive($data, $quantity, auth()->id(), $key);
            })];
    }

}

