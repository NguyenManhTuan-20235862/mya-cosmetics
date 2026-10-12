<?php
namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\{AuditService, OrderService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class OrderPrintController
{
    public function __invoke(Request $request, Order $order)
    {
        Gate::authorize('view', $order);
        app(AuditService::class)->record($request->user(), 'order.printed', $order);
        return response()->view('filament.orders.print', ['order' => $order, 'items' => app(OrderService::class)->groupedItems($order)],
            200, ['Cache-Control' => 'private, no-store']);
    }
}
