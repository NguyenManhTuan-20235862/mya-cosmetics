<?php
namespace App\Filament\Resources\ProductResource\Pages;
class ViewProduct extends \Filament\Resources\Pages\ViewRecord
{
    protected static string $resource = \App\Filament\Resources\ProductResource::class;
    protected function getHeaderActions(): array { return [\Filament\Actions\EditAction::make()->label('Hoàn thiện sản phẩm')]; }
}
