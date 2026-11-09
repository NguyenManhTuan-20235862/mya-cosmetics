<?php

namespace App\Http\Controllers;

use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\PublicCheckout;
use App\Services\StorefrontOrderLines;
use App\Services\StorefrontSession;
use Illuminate\Http\Request;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly StorefrontSession $session,
        private readonly PublicCheckout $checkout,
        private readonly StorefrontOrderLines $lines,
    ) {}

    private function orderData(Request $request, Order $order): array
    {
        return (new OrderResource($order, $this->lines))->resolve($request);
    }

    public function quote(Request $r)
    {
        return ['data' => $this->checkout->quote($r)];
    }

    public function checkout(Request $r)
    {
        return response()->json(['data' => $this->orderData($r, $this->checkout->create($r))], 201);
    }

    public function checkoutResult(Request $r, string $key)
    {
        return ['data' => $this->orderData($r, $this->checkout->result($r, $key))];
    }

    public function order(Request $r, string $id)
    {

        return ['data' => $this->orderData($r, $this->checkout->owned($r, $id))];
    }

    public function orders(Request $r)
    {
        $r->validate(['page' => 'nullable|integer|min:1|max:100000']);
        $p = $this->session->customer($r, true)->orders()->with(['items', 'statusHistory'])->orderByDesc('created_at')->orderBy('id')->paginate(10);

        return [
            'data' => $p->getCollection()->map(fn (Order $order) => $this->orderData($r, $order))->all(),
            'meta' => [
                'page' => $p->currentPage(),
                'last_page' => $p->lastPage(),
                'total' => $p->total(),
                'per_page' => 10,
            ],
        ];
    }
}
