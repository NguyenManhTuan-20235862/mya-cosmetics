<?php
namespace App\Filament\Resources\InventoryBatchResource\Pages;

use App\Filament\Pages\ManageAdminRecords;
use App\Filament\Resources\InventoryBatchResource;

class ManageInventoryBatch extends ManageAdminRecords
{
    protected static string $resource = InventoryBatchResource::class;

    protected function getHeaderActions(): array
    {
        return [\Filament\Actions\CreateAction::make()->label('Nhập lô mới')->databaseTransaction()
            ->using(function (array $data): \Illuminate\Database\Eloquent\Model {
                $quantity = (int) $data['initial_quantity'];
                $key = $data['operation_key'];
                unset($data['initial_quantity'], $data['quantity'], $data['operation_key']);
                return app(\App\Services\InventoryService::class)->receive($data, $quantity, auth()->id(), $key);
            })];
    }

}

