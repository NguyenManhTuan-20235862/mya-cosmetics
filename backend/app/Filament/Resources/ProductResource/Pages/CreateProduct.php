<?php
namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Resources\ProductResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;
    protected array $initialVariant = [];

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->initialVariant = $data['initial_variant'];
        unset($data['initial_variant']);
        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        return app(\App\Services\CatalogService::class)->create(auth()->user(), $data, [$this->initialVariant]);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}

