<?php
namespace App\Filament\Pages;

use App\Filament\Resources\InventoryBatchResource\Pages\ManageInventoryBatch;
use App\Filament\Resources\InventoryMovementResource\Pages\ManageInventoryMovement;
use App\Filament\Support\HasInventoryNavigation;
use App\Models\Category;
use App\Models\ProductVariant;
use App\Services\InventoryAlerts;
use App\Services\SettingsService;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;

class StockAlerts extends \Filament\Pages\Page
{
    use HasInventoryNavigation;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-archive-box';
    protected static ?string $navigationLabel = 'Kho';
    protected static ?string $title = 'Tổng quan tồn kho';
    protected static ?string $slug = 'stock-alerts';
    protected string $view = 'filament.catalog.alerts';
    public static function canAccess(): bool { return auth()->user()?->isBackoffice() ?? false; }

    public static function getNavigationItemActiveRoutePattern(): array
    {
        return [static::getRouteName(), ExpiryAlerts::getRouteName(), ManageInventoryBatch::getRouteName(), ManageInventoryMovement::getRouteName()];
    }

    #[Url]
    public string $category = '';

    #[Url]
    public string $stockStatus = '';

    #[Url]
    public string $sort = '';

    #[Url(as: 'view')]
    public string $viewMode = '';

    public function updatedSort(): void
    {
        $this->resetPage('stockPage');
    }

    public function updatedCategory(): void
    {
        $this->resetPage('stockPage');
    }

    public function updatedStockStatus(): void
    {
        $this->resetPage('stockPage');
    }

    public function updatedViewMode(): void
    {
        $this->resetPage('stockPage');
    }

    public function alerts(): array
    {
        abort_unless(self::canAccess(), 403);
        $settings = app(SettingsService::class)->read();
        $threshold = (int) $settings['low_stock_threshold'];
        $categories = Category::query()->whereNull('parent_id')->where('is_active', true)
            ->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'slug']);
        $selectedCategory = $categories->firstWhere('slug', $this->category);
        $base = InventoryAlerts::variants();
        $counts = DB::query()->fromSub((clone $base)->toBase(), 'inventory_stock')
            ->join('products', 'products.id', '=', 'inventory_stock.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->selectRaw('COALESCE(categories.parent_id, categories.id) AS root_id,
                COUNT(*) AS total, COUNT(CASE WHEN sellable_stock > ? THEN 1 END) AS available,
                COUNT(CASE WHEN sellable_stock > 0 AND sellable_stock <= ? THEN 1 END) AS low,
                COUNT(CASE WHEN COALESCE(sellable_stock, 0) = 0 THEN 1 END) AS empty', [$threshold, $threshold])
            ->groupByRaw('COALESCE(categories.parent_id, categories.id)')->get()->keyBy('root_id');
        $totals = (object) [
            'total' => $counts->sum('total'),
            'available' => $counts->sum('available'),
            'low' => $counts->sum('low'),
            'empty' => $counts->sum('empty'),
        ];
        if ($selectedCategory) {
            $categoryIds = Category::query()->where('is_active', true)
                ->where(fn ($query) => $query->whereKey($selectedCategory->id)->orWhere('parent_id', $selectedCategory->id))
                ->select('id');
            $base->whereHas('product', fn ($query) => $query->whereIn('category_id', $categoryIds));
        }

        $status = in_array($this->stockStatus, ['available', 'low', 'empty'], true) ? $this->stockStatus : '';
        $summary = $selectedCategory ? ($counts->get($selectedCategory->id) ?? (object) ['total' => 0, 'available' => 0, 'low' => 0, 'empty' => 0]) : $totals;
        $sort = in_array($this->sort, ['stock-desc', 'sku-asc', 'sku-desc'], true) ? $this->sort : '';
        $layout = $this->viewMode === 'grid' ? 'grid' : '';
        $list = ProductVariant::query()->fromSub($base->toBase(), 'product_variants')
            ->with(['product:id,name,category_id', 'product.category:id,name']);
        match ($status) {
            'available' => $list->where('sellable_stock', '>', $threshold),
            'low' => $list->where('sellable_stock', '>', 0)->where('sellable_stock', '<=', $threshold),
            'empty' => $list->whereRaw('COALESCE(sellable_stock, 0) = 0'),
            default => null,
        };
        match ($sort) {
            'stock-desc' => $list->orderByRaw('COALESCE(sellable_stock, 0) DESC')->orderBy('sku'),
            'sku-asc' => $list->orderBy('sku'),
            'sku-desc' => $list->orderByDesc('sku'),
            default => $list->orderByRaw('COALESCE(sellable_stock, 0)')->orderBy('sku'),
        };
        $stock = $list->orderBy('id')->paginate(25, ['*'], 'stockPage');

        return compact('settings', 'categories', 'selectedCategory', 'summary', 'status', 'sort', 'layout', 'stock', 'counts', 'totals');
    }
    use \Livewire\WithPagination;
}
