<?php
namespace App\Filament\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

abstract class ManageAdminRecords extends ManageRecords
{
    protected function getHeaderActions(): array
    {
        return static::getResource()::canCreate()
            ? [CreateAction::make()->label('Thêm '.mb_strtolower(static::getResource()::getModelLabel()))->databaseTransaction()]
            : [];
    }
}

