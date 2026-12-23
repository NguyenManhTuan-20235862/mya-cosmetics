<?php
namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use App\Services\OrderService;
use App\Models\InventoryBatch;
use App\Services\InventoryAlerts;
use Filament\Actions\CreateAction;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Support\Facades\DB;

class ManageOrders extends \App\Filament\Pages\ManageAdminRecords
{
    protected static string $resource = OrderResource::class;
    protected string $view = 'filament.orders.index';
    public ?int $lastNewCount = null;

    public function mount(): void
    {
        parent::mount();
        $this->lastNewCount = \App\Models\Order::where('status', 'new')->count();
    }

    protected function getHeaderActions(): array
    {
        if (\App\Services\StoreOwnedWrites::enabled()) return [];
        return [CreateAction::make()->label('Tạo đơn nội bộ')->using(fn (array $data, $livewire) =>
            \App\Filament\Support\ActionValidation::run($livewire, fn () => app(OrderService::class)->create(auth()->user(), $data)))
            ->successNotificationTitle('Đã tạo đơn mới — chưa giữ hàng')];
    }

    public function getTabs(): array
    {
        $tabs = ['all' => Tab::make('Tất cả')];
        foreach (OrderService::STATUSES as $status => $label) {
            $tabs[$status] = Tab::make($label)->badge(\App\Models\Order::where('status', $status)->count())
                ->modifyQueryUsing(fn (\Illuminate\Database\Eloquent\Builder $query) => $query->where('status', $status));
        }
        return $tabs;
    }

    public function checkNewOrders(): void
    {
        abort_unless(auth()->user()?->isBackoffice(), 403);
        $count = \App\Models\Order::where('status', 'new')->count();
        if ($this->lastNewCount !== null && $count > $this->lastNewCount) {
            \Filament\Notifications\Notification::make()->title('Có đơn hàng mới')->body('Mở tab Mới để xử lý.')->info()->send();
        }
        $this->lastNewCount = $count;
    }

    public function pendingStockShortages(): int
    {
        abort_unless(auth()->user()?->isBackoffice(), 403);

        $demand = DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.status', 'new')->groupBy('order_items.variant_id')
            ->selectRaw('order_items.variant_id, SUM(order_items.quantity) AS requested');
        $stock = InventoryAlerts::available(InventoryBatch::query())->groupBy('variant_id')
            ->selectRaw('variant_id, SUM(quantity) AS available');

        return DB::query()->fromSub($demand, 'demand')
            ->leftJoinSub($stock, 'stock', 'stock.variant_id', '=', 'demand.variant_id')
            ->whereRaw('demand.requested > COALESCE(stock.available, 0)')->count();
    }
}
