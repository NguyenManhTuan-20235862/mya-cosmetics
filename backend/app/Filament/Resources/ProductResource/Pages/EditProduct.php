<?php
namespace App\Filament\Resources\ProductResource\Pages;
use App\Filament\Resources\ProductResource;
use App\Filament\Support\ProductHighlightFields;
use Filament\Resources\Pages\EditRecord;
class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;
    protected function getHeaderActions(): array { return [
        \Filament\Actions\Action::make('variants')->label('Quản lý phiên bản')->color('gray')->action(function(){ $this->activeRelationManager='0'; }),
        \Filament\Actions\Action::make('images')->label('Thêm ảnh')->color('gray')->action(function(){ $this->activeRelationManager='1'; }),
        \Filament\Actions\Action::make('receive')->visible(fn()=>!\App\Services\StoreOwnedWrites::enabled())->label('Nhập hàng')->url(fn()=>\App\Filament\Resources\InventoryBatchResource::getUrl('index',['action'=>'create','product'=>$this->getRecord()->id])),
        \Filament\Actions\Action::make('website')->label('Xem trên website')->url(fn()=>rtrim(config('app.frontend_url'),'/').'/products/'.rawurlencode($this->getRecord()->slug))->openUrlInNewTab(),
    ]; }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return ProductHighlightFields::fill($data);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return ProductHighlightFields::merge($data, $this->getRecord()->attributes);
    }

    protected function handleRecordUpdate(\Illuminate\Database\Eloquent\Model $record, array $data): \Illuminate\Database\Eloquent\Model {
        return app(\App\Services\CatalogService::class)->update(auth()->user(), $record, $data);
    }
}

