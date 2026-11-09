<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateCartItemRequest;
use App\Services\StorefrontCartService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class CartController extends Controller
{
    public function __construct(
        private readonly StorefrontCartService $cart,
    ) {}

    public function cart(Request $r)
    {
        return ['data' => $this->cart->cart($r)];
    }

    public function putCart(UpdateCartItemRequest $r, string $variant)
    {
        Validator::make(['variant' => $variant], ['variant' => 'uuid'])->validate();

        return ['data' => $this->cart->putCart($r, (int) $r->validated('quantity'), $variant)];
    }

    public function deleteCart(Request $r, string $variant)
    {
        return ['data' => $this->cart->deleteCart($r, $variant)];
    }
}
