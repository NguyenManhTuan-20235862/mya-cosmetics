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
        $product = parent::handleRecordCreation($data);
        $product->variants()->create($this->initialVariant);
        return $product;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}

