<?php
namespace App\Filament\Resources\CategoryResource\Pages;

use App\Filament\Pages\ManageAdminRecords;
use App\Filament\Resources\CategoryResource;

class ManageCategory extends ManageAdminRecords
{
    protected static string $resource = CategoryResource::class;
    public function getTabs(): array {
        return [
            'parents'=>\Filament\Schemas\Components\Tabs\Tab::make('Danh mục cha')->modifyQueryUsing(fn($query)=>$query->whereNull('parent_id')),
            'children'=>\Filament\Schemas\Components\Tabs\Tab::make('Danh mục con')->modifyQueryUsing(fn($query)=>$query->whereNotNull('parent_id')),
        ];
    }
    protected function getHeaderActions(): array {
        return static::getResource()::canCreate() ? [\Filament\Actions\CreateAction::make()
            ->label(fn()=> $this->activeTab==='children' ? 'Thêm danh mục con' : 'Thêm danh mục cha')->databaseTransaction()] : [];
    }
    public function updatedActiveTab(): void {
        $this->resetTableFiltersForm();
        $this->tableSearch='';
        parent::updatedActiveTab();
    }
    public function showChildren(int $parent): void {
        abort_unless(\App\Models\Category::whereKey($parent)->whereNull('parent_id')->exists(),404);
        $this->activeTab='children';$this->updatedActiveTab();
        $this->tableFilters['parent_id']=['value'=>(string)$parent];
        $this->getTableFiltersForm()->fill($this->tableFilters);
        if($this->getTable()->hasDeferredFilters())$this->applyTableFilters();
        else $this->updatedTableFilters();
    }
}

