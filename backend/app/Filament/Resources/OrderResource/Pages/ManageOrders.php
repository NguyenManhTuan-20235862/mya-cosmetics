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

    /** Safe projection only; do not expose customer or checkout payload data. */
    public function mappedStoreOrders(): array
    {
        abort_unless(auth()->user()?->isBackoffice() && OrderResource::canViewAny(), 403);
        if (!\App\Services\StoreOwnedWrites::enabled()) return [];
        if (!\Illuminate\Support\Facades\Schema::hasTable('store_order_projections')) return [];
        return DB::table('store_order_projections')
            ->select(['origin_order_id', 'web_status', 'version', 'verified', 'refreshed_at'])
            ->selectRaw("projection->>'bookingCode' as booking_code, projection->>'storeBookingId' as store_booking_id, projection->>'invoiceId' as invoice_id, projection->>'shipmentId' as shipment_id, projection->>'totalVnd' as total_vnd")
            ->orderByDesc('refreshed_at')->orderBy('origin_order_id')->limit(50)->get()
            ->map(function($row){
                $verified=in_array($row->verified,[true,1,'1','t','true'],true);
                return [
                    'id'=>$row->origin_order_id,'verified'=>$verified,'status'=>$verified?$row->web_status:null,
                    'version'=>(string)$row->version,'refreshed_at'=>(string)$row->refreshed_at,
                    'booking_code'=>$row->booking_code,'store_booking_id'=>$row->store_booking_id,
                    'invoice_id'=>$row->invoice_id,'shipment_id'=>$row->shipment_id,
                    'total_vnd'=>$verified && is_string($row->total_vnd) && preg_match('/^(0|[1-9][0-9]{0,17})$/D',$row->total_vnd) ? $row->total_vnd : null,
                ];
            })->all();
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
