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
                unset($data['initial_quantity'], $data['quantity']);
                return app(\App\Services\InventoryService::class)->receive($data, $quantity, auth()->id());
            })];
    }

}

