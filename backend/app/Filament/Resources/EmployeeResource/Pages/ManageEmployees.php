<?php

namespace App\Filament\Resources\EmployeeResource\Pages;

use App\Filament\Pages\ManageAdminRecords;
use App\Filament\Resources\EmployeeResource;
use App\Services\AccountService;
use Filament\Actions\CreateAction;

class ManageEmployees extends ManageAdminRecords
{
    protected static string $resource = EmployeeResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Thêm nhân viên')->databaseTransaction()
            ->using(fn (array $data, $livewire) => \App\Filament\Support\ActionValidation::run($livewire,
                fn () => app(AccountService::class)->saveEmployee(auth()->user(), $data)))];
    }
}
